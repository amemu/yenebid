<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuctionResult;
use App\Models\Bid;
use App\Models\PaymentTransaction;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BidService;
use App\Services\MediaCleanup;
use App\Services\WalletService;
use App\Services\WinnerCalculator;
use App\Support\AdminListFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class OversightController extends Controller
{
    public function __construct(
        private readonly WinnerCalculator $calculator,
        private readonly BidService $bids,
        private readonly AuditLogger $audit,
        private readonly WalletService $wallets,
        private readonly MediaCleanup $media,
    ) {}

    public function participants(Request $request)
    {
        return $this->usersIndex($request, 'participant');
    }

    public function admins(Request $request)
    {
        return $this->usersIndex($request, 'admin');
    }

    public function users(Request $request)
    {
        $type = $request->string('type')->toString();

        if ($type === 'admin') {
            return redirect()->route('admin.admins.index', $request->query());
        }

        return redirect()->route('admin.participants.index', $request->except('type'));
    }

    private function usersIndex(Request $request, string $type)
    {
        $filters = AdminListFilters::validated($request, [
            'status' => ['nullable', 'in:active,pending,suspended'],
        ]);

        $users = User::query()->with(['roles', 'wallet', 'profile'])
            ->when($type === 'admin', fn (Builder $query) => $query->whereHas('roles', fn (Builder $roles) => $roles->whereIn('slug', ['admin', 'finance', 'support'])))
            ->when($type === 'participant', function (Builder $query): void {
                $query->whereHas('roles', fn (Builder $roles) => $roles->where('slug', 'participant'))
                    ->whereDoesntHave('roles', fn (Builder $roles) => $roles->whereIn('slug', ['admin', 'finance', 'support']));
            })
            ->when(AdminListFilters::term($filters), function (Builder $query) use ($filters): void {
                $term = AdminListFilters::term($filters);
                $query->where(function (Builder $inner) use ($term): void {
                    $inner->where('name', 'like', $term)
                        ->orWhere('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('phone', 'like', $term);
                });
            })
            ->when(filled($filters['status'] ?? null), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(filled($filters['from'] ?? null), fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'type' => $type,
            'filters' => AdminListFilters::bag($filters, ['q', 'from', 'to', 'status']),
        ]);
    }

    public function showUser(User $user)
    {
        $wallet = $this->wallets->provision($user);
        $user->load([
            'profile',
            'roles',
            'participations' => fn ($query) => $query->with('auction')->latest('joined_at')->limit(10),
            'bids' => fn ($query) => $query->with('auction')->latest('submitted_at')->limit(10),
        ]);

        return view('admin.users.show', [
            'user' => $user,
            'wallet' => $wallet,
            'bonusTransactions' => \App\Models\BonusTransaction::query()
                ->with('program')
                ->where('user_id', $user->id)
                ->latest('credited_at')
                ->limit(10)
                ->get(),
            'roles' => Role::query()->orderBy('name')->get(),
            'transactions' => $wallet->transactions()->latest()->limit(15)->get(),
            'deposits' => PaymentTransaction::query()->where('user_id', $user->id)->latest()->limit(10)->get(),
            'walletTotals' => [
                'deposits' => $wallet->transactions()->where('type', 'deposit')->sum('amount'),
                'wins' => $wallet->transactions()->whereIn('type', ['winning_payment', 'bid_fee', 'bid'])->sum('amount'),
            ],
        ]);
    }

    public function updateUser(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'status' => ['required', 'in:active,pending,suspended'],
            'identity_status' => ['required', 'in:unverified,pending,verified,rejected'],
            'identity_rejection_reason' => ['nullable', 'string', 'max:500'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:80'],
            'roles' => ['array'],
            'roles.*' => ['exists:roles,id'],
        ]);

        $before = $user->only(['status', 'identity_status', 'name', 'phone']);
        $user->fill([
            'name' => $data['name'] ?? $user->name,
            'phone' => $data['phone'] ?? $user->phone,
            'status' => $data['status'],
            'suspension_reason' => $data['status'] === 'suspended'
                ? ($user->suspension_reason ?: 'Banned by administrator')
                : null,
            'identity_status' => $data['identity_status'],
        ])->save();

        $user->profile()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'address' => $data['address'] ?? $user->profile?->address,
                'city' => $data['city'] ?? $user->profile?->city,
                'country' => $data['country'] ?? $user->profile?->country ?? 'Ethiopia',
                'identity_reviewed_at' => now(),
                'identity_rejection_reason' => $data['identity_status'] === 'rejected' ? $data['identity_rejection_reason'] : null,
            ],
        );

        if ($request->has('roles') && $request->user()->hasFullAdminAccess()) {
            $wasStaff = $user->isStaff();
            $user->roles()->sync($data['roles']);
            $user->unsetRelation('roles');
            if (! $wasStaff && $user->isStaff()) {
                $user->forceFill(['admin_permissions' => []])->save();
            }
        }

        $this->audit->log('user.updated', $user, $before, $user->only(['status', 'identity_status', 'name', 'phone']), $request->user());

        return back()->with('success', 'User profile saved.');
    }

    public function purgeMedia(Request $request, User $user)
    {
        $this->media->purgeUser($user);
        $this->audit->log('media.deleted', $user, [], [
            'label' => 'User media purged',
            'user' => $user->name,
        ], $request->user());

        return back()->with('success', 'Avatar, identity document, and related support attachments were deleted for this user.');
    }

    public function banUser(Request $request, User $user)
    {
        if ($user->id === $request->user()->id) {
            throw ValidationException::withMessages(['status' => 'You cannot ban your own account.']);
        }

        $before = ['status' => $user->status];
        $user->forceFill([
            'status' => 'suspended',
            'suspension_reason' => 'Banned by administrator',
        ])->save();

        $this->audit->log('user.banned', $user, $before, ['status' => 'suspended'], $request->user());

        return back()->with('success', $user->name.' has been banned.');
    }

    public function unbanUser(Request $request, User $user)
    {
        $before = ['status' => $user->status];
        $user->forceFill([
            'status' => $user->phone_verified_at ? 'active' : 'pending',
            'suspension_reason' => null,
        ])->save();

        $this->audit->log('user.unbanned', $user, $before, ['status' => $user->status], $request->user());

        return back()->with('success', $user->name.' has been unbanned.');
    }

    public function updatePassword(Request $request, User $user)
    {
        $data = $request->validate([
            'password' => ['required', 'confirmed', $user->isStaff() ? Password::min(12)->letters()->numbers() : Password::min(4)],
        ]);

        $user->forceFill(['password' => Hash::make($data['password'])])->save();
        $this->audit->log('user.password_reset', $user, [], ['by' => $request->user()->id], $request->user());

        return back()->with('success', 'Password updated for '.$user->name.'.');
    }

    public function bulkUsers(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:users,id'],
            'bulk_action' => ['required', 'in:ban,unban,verify_identity,mark_pending,verify_account,unverify_account,delete'],
            'scope' => ['required', 'in:participant,admin'],
        ]);

        if (in_array($data['bulk_action'], ['verify_account', 'unverify_account'], true)
            && $data['scope'] !== 'participant') {
            throw ValidationException::withMessages([
                'bulk_action' => 'Account verification actions are only available for participants.',
            ]);
        }

        if ($data['bulk_action'] === 'delete') {
            return $this->anonymizeUsers($request, $data);
        }

        $users = User::query()
            ->whereIn('id', $data['ids'])
            ->when($data['scope'] === 'admin', fn (Builder $query) => $query->whereHas(
                'roles',
                fn (Builder $roles) => $roles->whereIn('slug', ['admin', 'finance', 'support']),
            ))
            ->when($data['scope'] === 'participant', fn (Builder $query) => $query
                ->whereHas('roles', fn (Builder $roles) => $roles->where('slug', 'participant'))
                ->whereDoesntHave('roles', fn (Builder $roles) => $roles->whereIn('slug', ['admin', 'finance', 'support'])))
            ->get();
        $count = 0;

        foreach ($users as $user) {
            if ($user->id === $request->user()->id) {
                continue;
            }

            $before = $user->only(['status', 'identity_status', 'phone_verified_at']);

            match ($data['bulk_action']) {
                'ban' => $user->forceFill([
                    'status' => 'suspended',
                    'suspension_reason' => 'Banned by administrator',
                ])->save(),
                'unban' => $user->forceFill([
                    'status' => $user->phone_verified_at ? 'active' : 'pending',
                    'suspension_reason' => null,
                ])->save(),
                'verify_identity' => $user->forceFill(['identity_status' => 'verified'])->save(),
                'mark_pending' => $user->forceFill(['identity_status' => 'pending'])->save(),
                'verify_account' => $user->forceFill([
                    'phone_verified_at' => $user->phone_verified_at ?: now(),
                    'status' => $user->status === 'suspended' ? 'suspended' : 'active',
                ])->save(),
                'unverify_account' => $user->forceFill([
                    'phone_verified_at' => null,
                    'status' => $user->status === 'suspended' ? 'suspended' : 'pending',
                ])->save(),
            };

            if ($data['bulk_action'] === 'verify_identity') {
                $user->profile()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'identity_reviewed_at' => now(),
                        'identity_rejection_reason' => null,
                    ],
                );
            }

            if ($data['bulk_action'] === 'verify_account') {
                app(\App\Services\BonusService::class)->awardWelcome($user->fresh());
            }

            $this->audit->log(
                'user.bulk_'.$data['bulk_action'],
                $user,
                $before,
                ['bulk' => true, ...$user->only(['status', 'identity_status', 'phone_verified_at'])],
                $request->user(),
            );
            $count++;
        }

        return back()->with('success', "Updated {$count} user account(s).");
    }

    /**
     * Retain financial/audit foreign keys while removing account access and identifying data.
     *
     * @param  array{ids: array<int, int|string>, bulk_action: string, scope: string}  $data
     */
    private function anonymizeUsers(Request $request, array $data)
    {
        $query = User::query()->whereIn('id', $data['ids']);
        if ($data['scope'] === 'admin') {
            $query->whereHas('roles', fn (Builder $roles) => $roles->whereIn('slug', ['admin', 'finance', 'support']));
        } else {
            $query->whereHas('roles', fn (Builder $roles) => $roles->where('slug', 'participant'))
                ->whereDoesntHave('roles', fn (Builder $roles) => $roles->whereIn('slug', ['admin', 'finance', 'support']));
        }

        $users = $query->with('roles')->get();
        $activeAdmins = User::query()
            ->where('status', 'active')
            ->whereHas('roles', fn (Builder $roles) => $roles->where('slug', 'admin'))
            ->count();
        $changed = 0;
        $skipped = [];

        foreach ($users as $user) {
            if ($user->id === $request->user()->id) {
                $skipped[] = '#'.$user->id.' (your signed-in account)';
                continue;
            }

            if ($data['scope'] === 'admin') {
                $roleSlugs = $user->roles->pluck('slug');
                if ($roleSlugs->contains('super_admin') || $roleSlugs->contains('system')) {
                    $skipped[] = '#'.$user->id.' (protected system account)';
                    continue;
                }
                if ($user->status === 'active' && $activeAdmins <= 1) {
                    $skipped[] = '#'.$user->id.' (last active administrator)';
                    continue;
                }
            }

            DB::transaction(function () use ($user, $request, $data): void {
                $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $this->media->purgeUser($locked);
                $releasedBonusIdentityClaims = DB::table('bonus_identity_claims')
                    ->where('user_id', $locked->id)
                    ->delete();
                $releasedWelcomeHashes = DB::table('bonus_transactions')
                    ->where('user_id', $locked->id)
                    ->where('type', 'welcome')
                    ->update(['phone_hash' => null, 'fingerprint_hash' => null]);
                $locked->profile()->update([
                    'address' => null,
                    'city' => null,
                    'country' => 'Removed',
                    'identity_rejection_reason' => null,
                ]);
                $locked->roles()->detach();
                $locked->forceFill([
                    'name' => 'Deleted '.($data['scope'] === 'admin' ? 'admin' : 'participant').' #'.$locked->id,
                    'first_name' => null,
                    'last_name' => null,
                    'username' => 'deleted-'.$locked->id,
                    'email' => null,
                    'phone' => null,
                    'telegram_id' => null,
                    'telegram_username' => null,
                    'password' => Hash::make(\Illuminate\Support\Str::random(64)),
                    'status' => 'suspended',
                    'identity_status' => 'unverified',
                    'suspension_reason' => 'Account deleted and identifying information removed.',
                    'email_verified_at' => null,
                    'phone_verified_at' => null,
                    'two_factor_enabled' => false,
                    'two_factor_secret' => null,
                    'two_factor_code' => null,
                    'two_factor_expires_at' => null,
                    'two_factor_confirmed_at' => null,
                    'remember_token' => null,
                ])->save();

                if (Schema::hasTable(config('session.table', 'sessions'))) {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $locked->id)->delete();
                }

                $this->audit->log(
                    'user.account_anonymized',
                    $locked,
                    ['scope' => $data['scope']],
                    [
                        'account_access_revoked' => true,
                        'financial_history_retained' => true,
                        'bonus_identity_claims_released' => $releasedBonusIdentityClaims,
                        'welcome_identity_hashes_released' => $releasedWelcomeHashes,
                    ],
                    $request->user(),
                );
            });

            if ($data['scope'] === 'admin' && $user->status === 'active') {
                $activeAdmins--;
            }
            $changed++;
        }

        $message = "Anonymized {$changed} account(s); financial and audit records remain intact.";
        if ($skipped !== []) {
            $message .= ' Skipped: '.implode(', ', $skipped).'.';
        }

        return $changed > 0
            ? back()->with('success', $message)
            : back()->with('error', $message);
    }

    public function identity(User $user)
    {
        $path = $user->profile?->identity_document_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path);
    }

    public function bids(Request $request)
    {
        $filters = AdminListFilters::validated($request, [
            'auction' => ['nullable', 'integer'],
        ]);

        $bids = Bid::query()->with(['auction', 'user'])
            ->when(isset($filters['auction']) && $filters['auction'] !== null && $filters['auction'] !== '', fn ($query) => $query->where('auction_id', (int) $filters['auction']))
            ->when(AdminListFilters::term($filters), function ($query) use ($filters): void {
                $term = AdminListFilters::term($filters);
                $query->where(function ($inner) use ($term): void {
                    $inner->where('reference', 'like', $term)
                        ->orWhereHas('user', function ($user) use ($term): void {
                            $user->where('name', 'like', $term)
                                ->orWhere('first_name', 'like', $term)
                                ->orWhere('last_name', 'like', $term)
                                ->orWhere('phone', 'like', $term);
                        })
                        ->orWhereHas('auction', function ($auction) use ($term): void {
                            $auction->where('title', 'like', $term)
                                ->orWhere('reference', 'like', $term);
                        });
                });
            })
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('submitted_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('submitted_at', '<=', $filters['to']))
            ->latest('submitted_at')
            ->paginate(30)
            ->withQueryString();

        return view('admin.bids.index', [
            'bids' => $bids,
            'filters' => AdminListFilters::bag($filters),
        ]);
    }

    public function invalidateBid(Request $request, Bid $bid)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:8', 'max:500']]);
        $this->bids->invalidate($bid, $request->user(), $data['reason']);

        return back()->with('success', 'Bid invalidated and excluded from the winner calculation.');
    }

    public function results(Request $request)
    {
        $filters = AdminListFilters::validated($request, [
            'status' => ['nullable', 'in:awaiting_approval,published,no_winner'],
            'sort' => ['nullable', 'in:date,auction,item,winner,amount,participants,status'],
            'direction' => ['nullable', 'in:asc,desc'],
        ]);

        $sort = $filters['sort'] ?? 'date';
        $direction = $filters['direction'] ?? 'desc';
        $results = AuctionResult::query()->with(['auction', 'winner', 'winningBid'])
            ->when(AdminListFilters::term($filters), function ($query) use ($filters): void {
                $term = AdminListFilters::term($filters);
                $query->where(function ($inner) use ($term): void {
                    $inner->whereHas('auction', function ($auction) use ($term): void {
                        $auction->where('title', 'like', $term)
                            ->orWhere('reference', 'like', $term);
                    })->orWhereHas('winner', function ($user) use ($term): void {
                        $user->where('name', 'like', $term)
                            ->orWhere('first_name', 'like', $term)
                            ->orWhere('last_name', 'like', $term)
                            ->orWhere('phone', 'like', $term);
                    });
                });
            })
            ->when(filled($filters['status'] ?? null), fn ($query) => $query->where('status', $filters['status']))
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('calculated_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('calculated_at', '<=', $filters['to']));

        switch ($sort) {
            case 'auction':
                $results->orderBy(
                    \Illuminate\Support\Facades\DB::table('auction_items')
                        ->select('title')
                        ->whereColumn('auction_items.id', 'auction_results.auction_id')
                        ->limit(1),
                    $direction,
                );
                break;
            case 'item':
                $results->orderBy(
                    \Illuminate\Support\Facades\DB::table('auction_items')
                        ->select('reference')
                        ->whereColumn('auction_items.id', 'auction_results.auction_id')
                        ->limit(1),
                    $direction,
                );
                break;
            case 'winner':
                $results->orderBy(
                    \Illuminate\Support\Facades\DB::table('users')
                        ->select('name')
                        ->whereColumn('users.id', 'auction_results.winner_user_id')
                        ->limit(1),
                    $direction,
                );
                break;
            case 'amount':
                $results->orderBy('winning_amount', $direction);
                break;
            case 'participants':
                $results->orderBy('eligible_bid_count', $direction);
                break;
            case 'status':
                $results->orderBy('status', $direction);
                break;
            default:
                $results->orderBy('calculated_at', $direction);
        }
        $results->orderByDesc('id');
        $results = $results->paginate(20)->withQueryString();

        return view('admin.results.index', [
            'results' => $results,
            'filters' => AdminListFilters::bag($filters, ['q', 'from', 'to', 'status', 'sort', 'direction']),
            'statuses' => ['awaiting_approval', 'published', 'no_winner'],
            'sort' => $sort,
            'direction' => $direction,
        ]);
    }

    public function showResult(AuctionResult $result)
    {
        $result->load(['auction', 'winner', 'winningBid', 'details.user']);

        return view('admin.results.show', ['result' => $result]);
    }

    public function publishResult(Request $request, AuctionResult $result)
    {
        $this->calculator->publish($result, $request->user());

        return back()->with('success', 'Result published. Participants have been notified.');
    }
}
