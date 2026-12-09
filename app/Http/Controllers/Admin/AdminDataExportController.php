<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auction;
use App\Models\AuctionResult;
use App\Models\AuctionResultDetail;
use App\Models\AuctionSettlement;
use App\Models\Bid;
use App\Models\Delivery;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\XlsxExportService;
use App\Support\AdminListFilters;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminDataExportController extends Controller
{
    public function __construct(private readonly XlsxExportService $xlsx) {}

    public function participants(Request $request): BinaryFileResponse
    {
        $filters = AdminListFilters::validated($request, [
            'status' => ['nullable', 'in:active,pending,suspended'],
        ]);
        $query = User::query()->with(['roles', 'wallet', 'profile'])
            ->whereHas('roles', fn (Builder $roles) => $roles->where('slug', 'participant'))
            ->whereDoesntHave('roles', fn (Builder $roles) => $roles->whereIn('slug', ['admin', 'finance', 'support']))
            ->when(AdminListFilters::term($filters), function (Builder $users) use ($filters): void {
                $term = AdminListFilters::term($filters);
                $users->where(fn (Builder $inner) => $inner
                    ->where('name', 'like', $term)
                    ->orWhere('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('phone', 'like', $term));
            })
            ->when(filled($filters['status'] ?? null), fn (Builder $users) => $users->where('status', $filters['status']))
            ->when(filled($filters['from'] ?? null), fn (Builder $users) => $users->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn (Builder $users) => $users->whereDate('created_at', '<=', $filters['to']));

        return $this->exportModels(
            $query,
            new User,
            '5santim-participants',
            'Participants',
            ['Role names', 'Available balance ETB', 'Bonus balance ETB', 'Address', 'Country'],
            fn (User $user): array => [
                $user->roles->pluck('name')->join(', '),
                $user->wallet?->available_balance,
                $user->wallet?->bonus_balance,
                $user->profile?->address,
                $user->profile?->country,
            ],
        );
    }

    public function auctions(Request $request): BinaryFileResponse
    {
        $statuses = ['draft', 'scheduled', 'live', 'paused', 'awaiting_approval', 'completed', 'completed_no_winner', 'cancelled', 'archived'];
        $filters = AdminListFilters::validated($request, [
            'status' => ['nullable', 'string', \Illuminate\Validation\Rule::in($statuses)],
        ]);
        $query = Auction::query()->with(['category', 'delivery', 'result.winner'])
            ->withCount(['participants', 'bids'])
            ->when(filled($filters['status'] ?? null), fn (Builder $auctions) => $auctions->where('status', $filters['status']))
            ->when(AdminListFilters::term($filters), function (Builder $auctions) use ($filters): void {
                $term = AdminListFilters::term($filters);
                $auctions->where(fn (Builder $inner) => $inner
                    ->where('title', 'like', $term)
                    ->orWhere('reference', 'like', $term)
                    ->orWhereHas('result.winner', fn (Builder $winner) => $winner
                        ->where('name', 'like', $term)
                        ->orWhere('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('phone', 'like', $term)));
            })
            ->when(filled($filters['from'] ?? null), fn (Builder $auctions) => $auctions->whereDate('closes_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn (Builder $auctions) => $auctions->whereDate('closes_at', '<=', $filters['to']));

        return $this->exportModels(
            $query,
            new Auction,
            '5santim-auctions',
            'Auctions',
            ['Category', 'Participants', 'Bids', 'Winner', 'Delivery status'],
            fn (Auction $auction): array => [
                $auction->category?->name,
                $auction->participants_count,
                $auction->bids_count,
                $auction->result?->winner?->name,
                $auction->delivery?->status,
            ],
        );
    }

    public function bids(Request $request): BinaryFileResponse
    {
        $filters = AdminListFilters::validated($request, ['auction' => ['nullable', 'integer', 'min:1']]);
        $query = Bid::query()->with(['auction', 'user'])
            ->when(filled($filters['auction'] ?? null), fn (Builder $bids) => $bids->where('auction_id', (int) $filters['auction']))
            ->when(AdminListFilters::term($filters), function (Builder $bids) use ($filters): void {
                $term = AdminListFilters::term($filters);
                $bids->where(fn (Builder $inner) => $inner
                    ->where('reference', 'like', $term)
                    ->orWhereHas('user', fn (Builder $user) => $user
                        ->where('name', 'like', $term)
                        ->orWhere('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('phone', 'like', $term))
                    ->orWhereHas('auction', fn (Builder $auction) => $auction
                        ->where('title', 'like', $term)
                        ->orWhere('reference', 'like', $term)));
            })
            ->when(filled($filters['from'] ?? null), fn (Builder $bids) => $bids->whereDate('submitted_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn (Builder $bids) => $bids->whereDate('submitted_at', '<=', $filters['to']));

        return $this->exportModels(
            $query,
            new Bid,
            '5santim-bids',
            'Bids',
            ['Participant', 'Participant phone', 'Auction reference', 'Auction title'],
            fn (Bid $bid): array => [
                $bid->user?->name,
                $bid->user?->phone,
                $bid->auction?->reference,
                $bid->auction?->title,
            ],
            ['ip_address', 'idempotency_key'],
        );
    }

    public function results(Request $request): BinaryFileResponse
    {
        $filters = AdminListFilters::validated($request);
        $query = AuctionResult::query()->with(['auction', 'winner'])
            ->when(AdminListFilters::term($filters), function (Builder $results) use ($filters): void {
                $term = AdminListFilters::term($filters);
                $results->where(fn (Builder $inner) => $inner
                    ->whereHas('auction', fn (Builder $auction) => $auction
                        ->where('title', 'like', $term)
                        ->orWhere('reference', 'like', $term))
                    ->orWhereHas('winner', fn (Builder $user) => $user
                        ->where('name', 'like', $term)
                        ->orWhere('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('phone', 'like', $term)));
            })
            ->when(filled($filters['from'] ?? null), fn (Builder $results) => $results->whereDate('calculated_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn (Builder $results) => $results->whereDate('calculated_at', '<=', $filters['to']));

        return $this->exportModels(
            $query,
            new AuctionResult,
            '5santim-results',
            'Results',
            ['Auction reference', 'Auction title', 'Winner', 'Winner phone'],
            fn (AuctionResult $result): array => [
                $result->auction?->reference,
                $result->auction?->title,
                $result->winner?->name,
                $result->winner?->phone,
            ],
        );
    }

    public function result(AuctionResult $result): BinaryFileResponse
    {
        $result->load(['auction', 'winner', 'winningBid']);
        $columns = $this->safeColumns(new AuctionResult);
        $detailColumns = $this->safeColumns(new AuctionResultDetail);
        $headers = array_merge(
            array_map([Str::class, 'headline'], $columns),
            ['Auction reference', 'Auction title', 'Winner', 'Winner phone', 'Winning bid reference'],
            array_map([Str::class, 'headline'], $detailColumns),
            ['Frequency participant', 'Frequency participant phone'],
        );
        $base = $this->modelValues($result, $columns);
        $summary = [
            $result->auction?->reference,
            $result->auction?->title,
            $result->winner?->name,
            $result->winner?->phone,
            $result->winningBid?->reference,
        ];
        $rows = (function () use ($result, $base, $summary, $detailColumns): \Generator {
            $found = false;
            foreach ($result->details()->with('user')->lazyById(500) as $detail) {
                $found = true;
                yield array_merge($base, $summary, $this->modelValues($detail, $detailColumns), [
                    $detail->user?->name,
                    $detail->user?->phone,
                ]);
            }

            if (! $found) {
                yield array_merge($base, $summary, array_fill(0, count($detailColumns), ''), ['', '']);
            }
        })();

        return $this->download('5santim-result-'.$result->id, 'Result details', $headers, $rows);
    }

    public function wallets(Request $request): BinaryFileResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'amount_min' => ['nullable', 'numeric', 'min:0'],
            'amount_max' => ['nullable', 'numeric', 'min:0'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $term = trim((string) ($filters['q'] ?? ''));
        $query = Wallet::query()->with('user')
            ->when($term !== '', function (Builder $wallets) use ($term): void {
                $like = '%'.$term.'%';
                $wallets->whereHas('user', fn (Builder $user) => $user
                    ->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('name', 'like', $like)
                    ->orWhere('phone', 'like', $like));
            })
            ->when(isset($filters['amount_min']) && $filters['amount_min'] !== '', fn (Builder $wallets) => $wallets->where('available_balance', '>=', $filters['amount_min']))
            ->when(isset($filters['amount_max']) && $filters['amount_max'] !== '', fn (Builder $wallets) => $wallets->where('available_balance', '<=', $filters['amount_max']))
            ->when(filled($filters['from'] ?? null), fn (Builder $wallets) => $wallets->whereDate('updated_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn (Builder $wallets) => $wallets->whereDate('updated_at', '<=', $filters['to']));

        return $this->exportModels(
            $query,
            new Wallet,
            '5santim-wallets',
            'Wallets',
            ['Participant', 'Participant phone', 'Participant email'],
            fn (Wallet $wallet): array => [
                $wallet->user?->name,
                $wallet->user?->phone,
                $wallet->user?->email,
            ],
        );
    }

    public function payments(Request $request): BinaryFileResponse
    {
        $filters = AdminListFilters::validated($request, ['status' => ['nullable', 'string', 'max:40']]);
        $query = PaymentTransaction::query()->walletDeposits()->with(['user', 'method'])
            ->when(AdminListFilters::term($filters), function (Builder $payments) use ($filters): void {
                $term = AdminListFilters::term($filters);
                $payments->where(fn (Builder $inner) => $inner
                    ->where('reference', 'like', $term)
                    ->orWhere('provider_reference', 'like', $term)
                    ->orWhereHas('user', fn (Builder $user) => $user
                        ->where('name', 'like', $term)
                        ->orWhere('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('phone', 'like', $term)));
            })
            ->when(filled($filters['status'] ?? null), fn (Builder $payments) => $payments->where('status', $filters['status']))
            ->when(filled($filters['from'] ?? null), fn (Builder $payments) => $payments->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn (Builder $payments) => $payments->whereDate('created_at', '<=', $filters['to']));

        return $this->exportModels(
            $query,
            new PaymentTransaction,
            '5santim-payments',
            'Payments',
            ['Participant', 'Participant phone', 'Payment method'],
            fn (PaymentTransaction $payment): array => [
                $payment->user?->name,
                $payment->user?->phone,
                $payment->method?->name,
            ],
        );
    }

    public function settlements(Request $request): BinaryFileResponse
    {
        $filters = AdminListFilters::validated($request, ['status' => ['nullable', 'string', 'max:40']]);
        $query = AuctionSettlement::query()->with(['auction', 'user', 'collectionRecorder'])
            ->when(AdminListFilters::term($filters), function (Builder $settlements) use ($filters): void {
                $term = AdminListFilters::term($filters);
                $settlements->where(fn (Builder $inner) => $inner
                    ->where('reference', 'like', $term)
                    ->orWhereHas('user', fn (Builder $user) => $user
                        ->where('name', 'like', $term)
                        ->orWhere('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('phone', 'like', $term))
                    ->orWhereHas('auction', fn (Builder $auction) => $auction
                        ->where('title', 'like', $term)
                        ->orWhere('reference', 'like', $term)));
            })
            ->when(filled($filters['status'] ?? null), fn (Builder $settlements) => $settlements->where('status', $filters['status']))
            ->when(filled($filters['from'] ?? null), fn (Builder $settlements) => $settlements->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn (Builder $settlements) => $settlements->whereDate('created_at', '<=', $filters['to']));

        return $this->exportModels(
            $query,
            new AuctionSettlement,
            '5santim-settlements',
            'Settlements',
            ['Participant', 'Participant phone', 'Auction reference', 'Auction title', 'Payment method at handover', 'Payment reference', 'Recorded by'],
            fn (AuctionSettlement $settlement): array => [
                $settlement->user?->name,
                $settlement->user?->phone,
                $settlement->auction?->reference,
                $settlement->auction?->title,
                $settlement->collection_payment_method,
                $settlement->collection_payment_reference,
                $settlement->collectionRecorder?->name,
            ],
        );
    }

    public function deliveries(Request $request): BinaryFileResponse
    {
        $filters = AdminListFilters::validated($request, [
            'status' => ['nullable', 'in:pending,preparing,ready,shipped,delivered,collected'],
        ]);
        $query = Delivery::query()->with(['auction', 'user', 'settlement'])
            ->when(AdminListFilters::term($filters), function (Builder $deliveries) use ($filters): void {
                $term = AdminListFilters::term($filters);
                $deliveries->where(fn (Builder $inner) => $inner
                    ->whereHas('user', fn (Builder $user) => $user
                        ->where('name', 'like', $term)
                        ->orWhere('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('phone', 'like', $term))
                    ->orWhereHas('auction', fn (Builder $auction) => $auction
                        ->where('title', 'like', $term)
                        ->orWhere('reference', 'like', $term)));
            })
            ->when(filled($filters['status'] ?? null), fn (Builder $deliveries) => $deliveries->where('status', $filters['status']))
            ->when(filled($filters['from'] ?? null), fn (Builder $deliveries) => $deliveries->whereDate('created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn (Builder $deliveries) => $deliveries->whereDate('created_at', '<=', $filters['to']));

        return $this->exportModels(
            $query,
            new Delivery,
            '5santim-deliveries',
            'Deliveries',
            ['Winner', 'Winner phone', 'Auction reference', 'Auction title', 'Settlement reference'],
            fn (Delivery $delivery): array => [
                $delivery->user?->name,
                $delivery->user?->phone,
                $delivery->auction?->reference,
                $delivery->auction?->title,
                $delivery->settlement?->reference,
            ],
        );
    }

    /**
     * @param  Builder<Model>  $query
     * @param  list<string>  $extraHeaders
     */
    private function exportModels(
        Builder $query,
        Model $model,
        string $filename,
        string $sheet,
        array $extraHeaders,
        Closure $extraValues,
        array $extraExcluded = [],
    ): BinaryFileResponse {
        $columns = $this->safeColumns($model, $extraExcluded);
        $headers = array_merge(array_map([Str::class, 'headline'], $columns), $extraHeaders);
        $rows = (function () use ($query, $columns, $extraValues): \Generator {
            foreach ($query->lazyById(500) as $row) {
                yield array_merge($this->modelValues($row, $columns), $extraValues($row));
            }
        })();

        return $this->download($filename, $sheet, $headers, $rows);
    }

    /**
     * @param  list<string>  $headers
     * @param  iterable<list<mixed>>  $rows
     */
    private function download(string $filename, string $sheet, array $headers, iterable $rows): BinaryFileResponse
    {
        abort_unless(extension_loaded('zip'), 503, 'Excel export needs the PHP ZIP extension enabled on the server.');

        $path = $this->xlsx->create($sheet, $headers, $rows);
        $filename .= '-'.now()->format('Y-m-d').'.xlsx';

        return response()->download(
            $path,
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        )->deleteFileAfterSend(true);
    }

    /**
     * @return list<string>
     */
    private function safeColumns(Model $model, array $additionalExcluded = []): array
    {
        $excluded = array_fill_keys(array_merge($additionalExcluded, [
            'password',
            'remember_token',
            'telegram_id',
            'payload',
            'checkout_token',
            'idempotency_key',
            'ip_address',
        ]), true);
        $schema = $model->getConnection()->getSchemaBuilder();

        return array_values(array_filter(
            $schema->getColumnListing($model->getTable()),
            fn (string $column): bool => ! isset($excluded[$column]) && ! $this->isSensitiveColumn($column),
        ));
    }

    private function isSensitiveColumn(string $column): bool
    {
        $name = Str::lower($column);

        foreach (['password', 'secret', 'token', 'otp', 'verification_code', 'recovery_code', 'api_key', 'private_key', 'credential', 'payload', 'telegram', 'identity_document_path'] as $part) {
            if (str_contains($name, $part)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $columns
     * @return list<mixed>
     */
    private function modelValues(Model $model, array $columns): array
    {
        $attributes = $model->getAttributes();

        return array_map(fn (string $column) => $attributes[$column] ?? null, $columns);
    }
}
