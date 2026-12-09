<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BonusExpiryRun;
use App\Models\BonusProgram;
use App\Models\BonusTransaction;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BonusService;
use App\Services\ImageOptimizer;
use App\Services\XlsxExportService;
use App\Support\DepositBonusTiers;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BonusController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly BonusService $bonuses,
        private readonly ImageOptimizer $images,
        private readonly XlsxExportService $xlsx,
    ) {}

    public function index()
    {
        $programs = BonusProgram::query()->with('updatedBy')->orderBy('display_order')->get();

        return view('admin.bonuses.index', [
            'programs' => $programs,
            'dailyCap' => (string) SystemSetting::get('bonus_daily_cap', '0'),
            'lifetimeCap' => (string) SystemSetting::get('bonus_lifetime_cap', '0'),
            'expiryRuns' => BonusExpiryRun::query()->latest('started_at')->limit(10)->get(),
        ]);
    }

    public function resetUser(Request $request, User $user)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:8', 'max:500'],
        ]);
        $reversed = $this->bonuses->resetUser($user, $request->user(), trim($data['reason']));
        $user = $user->fresh();
        $welcome = $user->phone_verified_at ? $this->bonuses->awardWelcome($user) : null;
        $welcomeMessage = $user->phone_verified_at
            ? ($welcome ? ' Welcome bonus was reissued to the verified account.' : ' No welcome bonus was issued; check the program status and user limits.')
            : ' The welcome bonus will be available after phone verification.';

        return back()->with('success', 'Bonus eligibility and loyalty progress were reset. '.$reversed.' bonus record(s) were reversed; ledger history was retained.'.$welcomeMessage);
    }

    public function update(Request $request, BonusProgram $bonusProgram)
    {
        $program = $bonusProgram;
        $tiers = [];
        if ($program->type === 'deposit') {
            $submittedTiers = $request->input('deposit_tiers', []);
            if (! is_array($submittedTiers)) {
                throw ValidationException::withMessages([
                    'deposit_tiers' => 'Deposit bonus tiers must be submitted as a list.',
                ]);
            }

            foreach ($submittedTiers as $tier) {
                if (! is_array($tier)) {
                    throw ValidationException::withMessages([
                        'deposit_tiers' => 'Each deposit bonus tier must be a row of settings.',
                    ]);
                }

                $row = [];
                foreach (['minimum', 'maximum', 'percentage'] as $field) {
                    $value = $tier[$field] ?? null;
                    if ($value !== null && ! is_string($value) && ! is_numeric($value)) {
                        throw ValidationException::withMessages([
                            'deposit_tiers' => 'Deposit tier values must be numeric.',
                        ]);
                    }
                    $value = trim((string) ($value ?? ''));
                    $row[$field] = $value === '' ? null : $value;
                }
                if (array_filter($row, fn (?string $value): bool => $value !== null) !== []) {
                    $tiers[] = $row;
                }
            }
            $request->merge(['deposit_tiers' => $tiers]);
        }

        $hasTiers = $program->type === 'deposit' && $tiers !== [];
        $hasPercentage = $program->type === 'deposit' && filled($request->input('deposit_percentage'));
        $amountRequired = $program->type !== 'deposit' || (! $hasTiers && ! $hasPercentage);
        $depositRules = $program->type === 'deposit';
        $amountMinimumRule = $program->type === 'deposit' && $amountRequired ? 'min:0.01' : 'min:0';

        $validator = Validator::make($request->all(), [
            'enabled' => ['required', 'boolean'],
            'amount' => array_merge(
                [$amountRequired ? 'required' : 'nullable'],
                ['numeric', 'decimal:0,2', $amountMinimumRule, 'max:1000000'],
            ),
            'title_en' => ['required', 'string', 'max:160'],
            'description_en' => ['nullable', 'string', 'max:3000'],
            'description_am' => ['nullable', 'string', 'max:3000'],
            'terms_en' => ['nullable', 'string', 'max:10000'],
            'terms_am' => ['nullable', 'string', 'max:10000'],
            'display_order' => ['required', 'integer', 'min:0', 'max:1000'],
            'campaign_start_at' => ['nullable', 'date'],
            'campaign_end_at' => ['nullable', 'date', 'after_or_equal:campaign_start_at'],
            'expiry_mode' => ['required', Rule::in(['days', 'never'])],
            'expiry_days' => ['required_if:expiry_mode,days', 'nullable', 'integer', 'min:1', 'max:3650'],
            'banner_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_banner' => ['nullable', 'boolean'],
            'loyalty_required_bids' => [$program->type === 'loyalty' ? 'required' : 'prohibited', 'integer', 'min:1', 'max:100000'],
            'loyalty_repeats' => [$program->type === 'loyalty' ? 'nullable' : 'prohibited', 'boolean'],
            'loyalty_max_awards_per_user' => [$program->type === 'loyalty' ? 'nullable' : 'prohibited', 'integer', 'min:1', 'max:100000'],
            'loyalty_exclude_bonus_funded_bids' => [$program->type === 'loyalty' ? 'nullable' : 'prohibited', 'boolean'],
            'deposit_minimum' => [
                $depositRules && ! $hasTiers ? 'required' : ($depositRules ? 'nullable' : 'prohibited'),
                'numeric', 'decimal:0,2', 'min:0.01', 'max:1000000',
            ],
            'deposit_percentage' => [
                $depositRules ? 'nullable' : 'prohibited',
                'numeric', 'decimal:0,2', 'min:0.01', 'max:100',
            ],
            'deposit_tiers' => [
                $depositRules ? 'nullable' : 'prohibited',
                'array', 'max:20',
            ],
            'deposit_tiers.*' => ['array:minimum,maximum,percentage'],
            'deposit_tiers.*.minimum' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:1000000'],
            'deposit_tiers.*.maximum' => ['nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:1000000'],
            'deposit_tiers.*.percentage' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100'],
            'deposit_cap' => [$depositRules ? 'nullable' : 'prohibited', 'numeric', 'decimal:0,2', 'min:0.01', 'max:1000000'],
            'deposit_first_only' => [$depositRules ? 'nullable' : 'prohibited', 'boolean'],
            'deposit_max_awards_per_user' => [$depositRules ? 'nullable' : 'prohibited', 'integer', 'min:1', 'max:100000'],
        ]);

        $validator->after(function ($validator) use ($program, $tiers, $hasTiers, $hasPercentage): void {
            if ($program->type !== 'deposit' || ! $hasTiers) {
                return;
            }

            if ($hasPercentage) {
                $validator->errors()->add('deposit_percentage', 'Use either one flat percentage or tiered percentages, not both.');
            }

            $validTiers = [];
            foreach ($tiers as $index => $tier) {
                $minimumKey = "deposit_tiers.{$index}.minimum";
                $maximumKey = "deposit_tiers.{$index}.maximum";
                if ($validator->errors()->has($minimumKey)
                    || $validator->errors()->has("deposit_tiers.{$index}.percentage")
                    || ! is_numeric($tier['minimum'])
                    || ! is_numeric($tier['percentage'])) {
                    continue;
                }

                $minimum = BigDecimal::of($tier['minimum']);
                $maximum = filled($tier['maximum']) && is_numeric($tier['maximum'])
                    ? BigDecimal::of($tier['maximum'])
                    : null;
                if ($maximum !== null && $maximum->isLessThan($minimum)) {
                    $validator->errors()->add($maximumKey, 'The maximum deposit must be at least the minimum deposit.');
                    continue;
                }
                if (filled($tier['maximum']) && $validator->errors()->has($maximumKey)) {
                    continue;
                }

                $validTiers[] = [
                    'index' => $index,
                    'minimum' => $minimum,
                    'maximum' => $maximum,
                ];
            }

            usort($validTiers, fn (array $left, array $right): int => $left['minimum']->compareTo($right['minimum']));
            $previous = null;
            foreach ($validTiers as $tier) {
                if ($previous !== null) {
                    if ($tier['minimum']->isEqualTo($previous['minimum'])) {
                        $validator->errors()->add("deposit_tiers.{$tier['index']}.minimum", 'Each tier must have a unique minimum deposit.');
                    } elseif ($previous['maximum'] === null) {
                        $validator->errors()->add("deposit_tiers.{$previous['index']}.maximum", 'A tier without a maximum must be the last tier.');
                    } elseif ($tier['minimum']->isLessThan($previous['maximum'])) {
                        $validator->errors()->add("deposit_tiers.{$tier['index']}.minimum", 'Deposit tiers cannot overlap. A shared boundary is allowed.');
                    }
                }

                $previous = $tier;
            }
        });

        $data = $validator->validate();

        $before = $program->only([
            'enabled', 'amount', 'title_en', 'campaign_start_at', 'campaign_end_at',
            'expiry_days', 'banner_path', 'display_order', 'loyalty_required_bids',
            'deposit_minimum', 'deposit_percentage', 'deposit_tiers', 'deposit_cap',
            'deposit_first_only', 'deposit_max_awards_per_user',
        ]);

        $data['expiry_days'] = $data['expiry_mode'] === 'never' ? null : (int) $data['expiry_days'];
        foreach (['campaign_start_at', 'campaign_end_at'] as $dateField) {
            if (filled($data[$dateField] ?? null)) {
                $data[$dateField] = CarbonImmutable::parse($data[$dateField], config('app.timezone'))->utc();
            }
        }
        unset($data['expiry_mode'], $data['banner_image'], $data['remove_banner']);

        if ($program->type === 'deposit') {
            if ($hasTiers) {
                $tiers = DepositBonusTiers::sorted(array_map(fn (array $tier): array => [
                    'minimum' => (string) BigDecimal::of($tier['minimum'])->toScale(2),
                    'maximum' => filled($tier['maximum']) ? (string) BigDecimal::of($tier['maximum'])->toScale(2) : null,
                    'percentage' => (string) BigDecimal::of($tier['percentage'])->toScale(2),
                ], $tiers));
                $data['deposit_tiers'] = $tiers;
                $data['deposit_percentage'] = null;
                $data['deposit_minimum'] = $tiers[0]['minimum'];
                $data['amount'] = '0.00';
            } else {
                $data['deposit_tiers'] = null;
                if (filled($data['deposit_percentage'] ?? null)) {
                    $data['amount'] = '0.00';
                }
            }
        } else {
            unset(
                $data['deposit_minimum'],
                $data['deposit_percentage'],
                $data['deposit_tiers'],
                $data['deposit_cap'],
                $data['deposit_first_only'],
                $data['deposit_max_awards_per_user'],
            );
        }

        if ($program->type !== 'loyalty') {
            unset(
                $data['loyalty_required_bids'],
                $data['loyalty_repeats'],
                $data['loyalty_max_awards_per_user'],
                $data['loyalty_exclude_bonus_funded_bids'],
            );
        }
        if ($program->type === 'welcome') {
            $data['welcome_after_phone_verification'] = true;
        }
        $data['updated_by'] = $request->user()->id;

        foreach ([
            'loyalty_repeats',
            'loyalty_exclude_bonus_funded_bids',
            'deposit_first_only',
        ] as $flag) {
            if (in_array($flag, ['loyalty_repeats', 'loyalty_exclude_bonus_funded_bids'], true) && $program->type !== 'loyalty'
                || $flag === 'deposit_first_only' && $program->type !== 'deposit') {
                continue;
            }
            $data[$flag] = $request->boolean($flag);
        }

        $oldBanner = $program->banner_path;
        if ($request->boolean('remove_banner')) {
            $data['banner_path'] = null;
        }
        if ($request->hasFile('banner_image')) {
            $data['banner_path'] = $this->images->store($request->file('banner_image'), 'bonuses');
        }

        $program->fill($data)->save();
        if ($oldBanner && $oldBanner !== $program->banner_path) {
            Storage::disk('public')->delete($oldBanner);
        }

        $this->audit->log('bonus.program_updated', $program, $before, [
            'enabled' => $program->enabled,
            'amount' => (string) $program->amount,
            'deposit_minimum' => $program->deposit_minimum === null ? null : (string) $program->deposit_minimum,
            'deposit_percentage' => $program->deposit_percentage === null ? null : (string) $program->deposit_percentage,
            'deposit_tiers' => $program->deposit_tiers,
            'deposit_cap' => $program->deposit_cap === null ? null : (string) $program->deposit_cap,
            'deposit_first_only' => $program->deposit_first_only,
            'deposit_max_awards_per_user' => $program->deposit_max_awards_per_user,
            'expiry_days' => $program->expiry_days,
            'banner_path' => $program->banner_path,
            'updated_by' => $request->user()->id,
        ], $request->user());

        return back()->with('success', ucfirst($program->type).' bonus settings saved.');
    }

    public function updateCaps(Request $request)
    {
        $data = $request->validate([
            'daily_cap' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100000000'],
            'lifetime_cap' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100000000'],
        ]);
        $before = [
            'daily_cap' => SystemSetting::get('bonus_daily_cap', '0'),
            'lifetime_cap' => SystemSetting::get('bonus_lifetime_cap', '0'),
        ];
        SystemSetting::put('bonus_daily_cap', $data['daily_cap'], 'string', 'bonuses', 'Maximum ETB bonus credits per user per day');
        SystemSetting::put('bonus_lifetime_cap', $data['lifetime_cap'], 'string', 'bonuses', 'Maximum ETB bonus credits per user over time');
        $this->audit->log('bonus.caps_updated', null, $before, $data, $request->user());

        return back()->with('success', 'Per-user bonus limits updated.');
    }

    public function extend(Request $request, BonusTransaction $bonusTransaction)
    {
        $data = $request->validate([
            'expires_at' => ['required', 'date', 'after:now'],
            'reason' => ['required', 'string', 'min:8', 'max:500'],
        ]);

        try {
            $expiresAt = CarbonImmutable::parse($data['expires_at'], config('app.timezone'))->utc();
            $this->bonuses->extendExpiry($bonusTransaction, $expiresAt, $data['reason'], $request->user());
        } catch (\DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Bonus expiry extended. The reason was recorded in the audit log.');
    }

    public function cancel(Request $request, BonusTransaction $bonusTransaction)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:8', 'max:500'],
        ]);

        try {
            $this->bonuses->cancel($bonusTransaction, $data['reason'], $request->user());
        } catch (\DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Unused bonus funds were reversed. Amount already spent was not taken back.');
    }

    public function cancelSelected(Request $request)
    {
        $data = $request->validate([
            'bonus_ids' => ['required', 'array', 'min:1', 'max:100'],
            'bonus_ids.*' => ['required', 'integer', 'distinct', 'exists:bonus_transactions,id'],
            'reason' => ['required', 'string', 'min:8', 'max:500'],
        ]);

        try {
            $count = $this->bonuses->cancelMany($data['bonus_ids'], $data['reason'], $request->user());
        } catch (\DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $count.' bonus record(s) cancelled. Remaining bonus was reversed; amounts already spent were not taken back.');
    }

    public function reportIndex(Request $request)
    {
        $filters = $this->validatedReportFilters($request);
        $transactions = $this->reportQuery($filters)->latest('credited_at')->paginate(25)->withQueryString();

        return view('admin.bonuses.report', [
            'transactions' => $transactions,
            'filters' => $filters,
        ]);
    }

    public function exportReport(Request $request)
    {
        abort_unless(extension_loaded('zip'), 503, 'Excel export needs the PHP ZIP extension enabled on the server.');
        $filters = $this->validatedReportFilters($request);
        $query = $this->reportQuery($filters);
        $rows = (function () use ($query): \Generator {
            foreach ($query->lazyById(500) as $bonus) {
                yield [
                    $bonus->id,
                    $bonus->user?->name ?? 'Account removed',
                    $bonus->user?->phone,
                    $bonus->type,
                    $bonus->program?->title_en,
                    (string) $bonus->amount,
                    (string) $bonus->amount_remaining,
                    (string) $bonus->amount_used,
                    (string) $bonus->amount_expired,
                    (string) $bonus->amount_reversed,
                    $bonus->status,
                    $bonus->credited_at?->timezone(config('app.timezone'))->format('Y-m-d H:i:s'),
                    $bonus->expires_at?->timezone(config('app.timezone'))->format('Y-m-d H:i:s'),
                ];
            }
        })();
        $path = $this->xlsx->create('Bonus report', [
            'Bonus ID', 'Participant', 'Phone', 'Bonus type', 'Program',
            'Credited ETB', 'Remaining ETB', 'Used ETB', 'Expired ETB', 'Reversed ETB',
            'Status', 'Credited at', 'Expires at',
        ], $rows);

        return response()->download(
            $path,
            'yenebid-bonus-report-'.now()->format('Y-m-d').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        )->deleteFileAfterSend(true);
    }

    public function reportCsv(Request $request)
    {
        $filters = $this->validatedReportFilters($request);
        $query = $this->reportQuery($filters)->orderBy('credited_at');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'wb');
            fputcsv($out, ['User ID', 'Phone', 'Bonus type', 'Amount ETB', 'Remaining ETB', 'Used ETB', 'Expired ETB', 'Reversed ETB', 'Status', 'Source', 'Credited at', 'Expires at']);
            $query->chunk(500, function ($rows) use ($out): void {
                foreach ($rows as $row) {
                    $values = [
                        $row->user_id,
                        $row->user?->phone,
                        $row->type,
                        $row->amount,
                        $row->amount_remaining,
                        $row->amount_used,
                        $row->amount_expired,
                        $row->amount_reversed,
                        $row->status,
                        trim(($row->source_type ?? '').' '.($row->source_id ?? '')),
                        $row->credited_at?->timezone(config('app.timezone'))->toDateTimeString(),
                        $row->expires_at?->timezone(config('app.timezone'))->toDateTimeString(),
                    ];
                    $values = array_map(static function ($value): string {
                        $cell = (string) ($value ?? '');

                        return preg_match('/^[=+\-@\t\r]/u', $cell) ? "'".$cell : $cell;
                    }, $values);
                    fputcsv($out, $values);
                }
            });
            fclose($out);
        }, 'yenebid-bonus-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{q: string, type: string, status: string, amount_min: string, amount_max: string, from: string, to: string}
     */
    private function validatedReportFilters(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', Rule::in(['welcome', 'deposit', 'loyalty'])],
            'status' => ['nullable', Rule::in(['active', 'expired', 'used', 'reversed', 'credited'])],
            'amount_min' => ['nullable', 'numeric', 'min:0'],
            'amount_max' => ['nullable', 'numeric', 'min:0'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]) + [
            'q' => '',
            'type' => '',
            'status' => '',
            'amount_min' => '',
            'amount_max' => '',
            'from' => '',
            'to' => '',
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<BonusTransaction>
     */
    private function reportQuery(array $filters): Builder
    {
        $query = BonusTransaction::query()->with(['user', 'program'])
            ->when(filled($filters['q'] ?? null), function (Builder $bonuses) use ($filters): void {
                $term = '%'.trim((string) $filters['q']).'%';
                $bonuses->where(function (Builder $search) use ($term): void {
                    $search->whereHas('user', fn (Builder $user) => $user
                        ->where('name', 'like', $term)
                        ->orWhere('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('phone', 'like', $term))
                        ->orWhereHas('program', fn (Builder $program) => $program->where('title_en', 'like', $term))
                        ->orWhere('source_id', 'like', $term);
                });
            })
            ->when(filled($filters['type'] ?? null), fn (Builder $bonuses) => $bonuses->where('type', $filters['type']))
            ->when(isset($filters['amount_min']) && $filters['amount_min'] !== '', fn (Builder $bonuses) => $bonuses->where('amount', '>=', $filters['amount_min']))
            ->when(isset($filters['amount_max']) && $filters['amount_max'] !== '', fn (Builder $bonuses) => $bonuses->where('amount', '<=', $filters['amount_max']))
            ->when(filled($filters['from'] ?? null), fn (Builder $bonuses) => $bonuses->where('credited_at', '>=', CarbonImmutable::parse($filters['from'], config('app.timezone'))->startOfDay()->utc()))
            ->when(filled($filters['to'] ?? null), fn (Builder $bonuses) => $bonuses->where('credited_at', '<=', CarbonImmutable::parse($filters['to'], config('app.timezone'))->endOfDay()->utc()));

        return $query->when(filled($filters['status'] ?? null), function (Builder $bonuses) use ($filters): void {
            match ($filters['status']) {
                'active' => $bonuses->where('status', 'credited')
                    ->where('amount_remaining', '>', 0)
                    ->where(fn (Builder $active) => $active->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC'))),
                'expired' => $bonuses->where(fn (Builder $expired) => $expired
                    ->where('status', 'expired')
                    ->orWhere(fn (Builder $stale) => $stale->where('status', 'credited')->whereNotNull('expires_at')->where('expires_at', '<=', now('UTC')))),
                default => $bonuses->where('status', $filters['status']),
            };
        });
    }
}
