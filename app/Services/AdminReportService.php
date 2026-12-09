<?php

namespace App\Services;

use App\Models\Auction;
use App\Models\AuctionParticipant;
use App\Models\AuctionResult;
use App\Models\AuctionSettlement;
use App\Models\Bid;
use App\Models\BonusTransaction;
use App\Models\PaymentTransaction;
use Brick\Math\BigDecimal;
use App\Models\User;
use App\Models\WalletTransaction;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AdminReportService
{
    /**
     * @return array{from: Carbon, to: Carbon}
     */
    public function resolveRange(?string $from, ?string $to): array
    {
        $end = filled($to) ? Carbon::parse($to)->endOfDay() : now()->endOfDay();
        $start = filled($from) ? Carbon::parse($from)->startOfDay() : $end->copy()->subDays(29)->startOfDay();

        if ($start->greaterThan($end)) {
            [$start, $end] = [$end->copy()->subDays(29)->startOfDay(), $start->copy()->endOfDay()];
        }

        return ['from' => $start, 'to' => $end];
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Carbon $from, Carbon $to, string $report): array
    {
        $labels = $this->dayLabels($from, $to);

        $summary = [
            'participants' => User::query()->whereBetween('created_at', [$from, $to])->count(),
            'bids' => Bid::query()->where('status', 'accepted')->whereBetween('submitted_at', [$from, $to])->count(),
            'auctions' => Auction::query()->whereBetween('created_at', [$from, $to])->count(),
            'live_auctions' => Auction::query()->where('status', 'live')->count(),
            'completed_auctions' => Auction::query()->whereIn('status', ['completed', 'completed_no_winner'])->whereBetween('updated_at', [$from, $to])->count(),
            'joins' => AuctionParticipant::query()->whereBetween('joined_at', [$from, $to])->count(),
            'deposits' => (string) WalletTransaction::query()->where('type', 'deposit')->where('direction', 'credit')->whereBetween('created_at', [$from, $to])->sum('amount'),
            'entry_fees' => $this->entryFeeTotal($from, $to),
            'legacy_bid_payments' => (string) WalletTransaction::query()->where('type', 'bid_fee')->whereBetween('created_at', [$from, $to])->sum('amount'),
            'winning_payments' => (string) AuctionSettlement::query()->where('status', 'paid')->whereBetween('paid_at', [$from, $to])->sum('amount'),
            'winners' => AuctionResult::query()->whereNotNull('winner_user_id')->whereNotNull('published_at')->whereBetween('published_at', [$from, $to])->count(),
            'bonus_credits' => (string) BonusTransaction::query()->whereBetween('credited_at', [$from, $to])->sum('amount'),
        ];

        $charts = match ($report) {
            'participants' => [
                $this->lineChart('New participants', $labels, $this->countByDay(User::query()->whereBetween('created_at', [$from, $to]), 'created_at', $labels)),
                $this->doughnutChart('Account status', User::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')),
            ],
            'bids' => [
                $this->lineChart('Accepted bids', $labels, $this->countByDay(Bid::query()->where('status', 'accepted')->whereBetween('submitted_at', [$from, $to]), 'submitted_at', $labels)),
                $this->doughnutChart('Bid status', Bid::query()->whereBetween('submitted_at', [$from, $to])->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')),
            ],
            'auctions' => [
                $this->lineChart('Auctions created', $labels, $this->countByDay(Auction::query()->whereBetween('created_at', [$from, $to]), 'created_at', $labels)),
                $this->doughnutChart('Auction status', Auction::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')),
            ],
            'wallet' => [
                $this->multiLineChart($labels, [
                    ['label' => 'Deposits (ETB)', 'data' => $this->sumByDay(WalletTransaction::query()->where('type', 'deposit')->where('direction', 'credit')->whereBetween('created_at', [$from, $to]), 'created_at', 'amount', $labels), 'borderColor' => '#3e2d69'],
                    ['label' => 'Entry fees (ETB)', 'data' => $this->entryFeeSeries($from, $to, $labels), 'borderColor' => '#0f766e'],
                    ['label' => 'Legacy sealed-bid wallet charges (old policy)', 'data' => $this->sumByDay(WalletTransaction::query()->where('type', 'bid_fee')->whereBetween('created_at', [$from, $to]), 'created_at', 'amount', $labels), 'borderColor' => '#94a3b8'],
                    ['label' => 'Winning amounts recorded', 'data' => $this->sumByDay(AuctionSettlement::query()->where('status', 'paid')->whereBetween('paid_at', [$from, $to]), 'paid_at', 'amount', $labels), 'borderColor' => '#f4a032'],
                ]),
                $this->doughnutChart('Wallet transaction types', WalletTransaction::query()->whereBetween('created_at', [$from, $to])->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type')),
            ],
            'winners' => [
                $this->lineChart('Published winners', $labels, $this->countByDay(AuctionResult::query()->whereNotNull('winner_user_id')->whereNotNull('published_at')->whereBetween('published_at', [$from, $to]), 'published_at', $labels)),
                $this->doughnutChart('Result status', AuctionResult::query()->whereBetween('calculated_at', [$from, $to])->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')),
            ],
            default => [
                $this->multiLineChart($labels, [
                    ['label' => 'Participants', 'data' => $this->countByDay(User::query()->whereBetween('created_at', [$from, $to]), 'created_at', $labels), 'borderColor' => '#3e2d69'],
                    ['label' => 'Bids', 'data' => $this->countByDay(Bid::query()->where('status', 'accepted')->whereBetween('submitted_at', [$from, $to]), 'submitted_at', $labels), 'borderColor' => '#0f766e'],
                    ['label' => 'Winners', 'data' => $this->countByDay(AuctionResult::query()->whereNotNull('winner_user_id')->whereNotNull('published_at')->whereBetween('published_at', [$from, $to]), 'published_at', $labels), 'borderColor' => '#f4a032'],
                ]),
                $this->doughnutChart('Auction status', Auction::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')),
                $this->multiLineChart($labels, [
                    ['label' => 'Deposits (ETB)', 'data' => $this->sumByDay(WalletTransaction::query()->where('type', 'deposit')->where('direction', 'credit')->whereBetween('created_at', [$from, $to]), 'created_at', 'amount', $labels), 'borderColor' => '#5b45a0'],
                    ['label' => 'Entry fees (ETB)', 'data' => $this->entryFeeSeries($from, $to, $labels), 'borderColor' => '#047857'],
                ]),
            ],
            'bonuses' => [
                $this->lineChart(
                    'Bonus credits (ETB)',
                    $labels,
                    $this->sumByDay(BonusTransaction::query()->whereBetween('credited_at', [$from, $to]), 'credited_at', 'amount', $labels),
                ),
                $this->doughnutChart(
                    'Bonus awards by type',
                    BonusTransaction::query()->whereBetween('credited_at', [$from, $to])->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type'),
                ),
            ],
        };

        $rows = $this->tableRows($from, $to, $report);

        return [
            'summary' => $summary,
            'charts' => $charts,
            'rows' => $rows,
            'columns' => $rows['columns'],
            'records' => $rows['records'],
        ];
    }

    /**
     * @return array{columns: list<string>, records: list<list<string|int|float|null>>}
     */
    public function exportRows(Carbon $from, Carbon $to, string $report): array
    {
        return $this->tableRows($from, $to, $report);
    }

    /**
     * @return array{columns: list<string>, records: list<list<string|int|float|null>>}
     */
    private function tableRows(Carbon $from, Carbon $to, string $report): array
    {
        return match ($report) {
            'participants' => [
                'columns' => ['Name', 'Phone', 'Status', 'Verified', 'Registered'],
                'records' => User::query()->whereBetween('created_at', [$from, $to])->latest('id')->limit(500)->get()
                    ->map(fn (User $user) => [
                        $user->name,
                        $user->phone,
                        $user->status,
                        $user->phone_verified_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '',
                        $user->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                    ])->all(),
            ],
            'bids' => [
                'columns' => ['Bid ID', 'Item ID', 'Auction', 'Participant', 'Amount', 'Status', 'Submitted'],
                'records' => Bid::query()->with(['auction', 'user'])->whereBetween('submitted_at', [$from, $to])->latest('id')->limit(500)->get()
                    ->map(fn (Bid $bid) => [
                        $bid->reference,
                        $bid->auction?->reference,
                        $bid->auction?->title,
                        $bid->user?->name,
                        (string) $bid->amount,
                        $bid->status,
                        $bid->submitted_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                    ])->all(),
            ],
            'auctions' => [
                'columns' => ['Item ID', 'Title', 'Status', 'Entry fee', 'Min bid', 'Max bid', 'Opens', 'Closes'],
                'records' => Auction::query()->whereBetween('created_at', [$from, $to])->latest('id')->limit(500)->get()
                    ->map(fn (Auction $auction) => [
                        $auction->reference,
                        $auction->title,
                        $auction->status,
                        (string) $auction->participation_fee,
                        (string) $auction->min_bid,
                        (string) $auction->max_bid,
                        $auction->opens_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                        $auction->closes_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                    ])->all(),
            ],
            'wallet' => [
                'columns' => ['Reference', 'User', 'Type', 'Direction', 'Amount', 'Balance after', 'Created'],
                'records' => WalletTransaction::query()->with('user')->whereBetween('created_at', [$from, $to])->latest('id')->limit(500)->get()
                    ->map(fn (WalletTransaction $row) => [
                        $row->reference,
                        $row->user?->name,
                        $row->type,
                        $row->direction,
                        (string) $row->amount,
                        (string) $row->balance_after,
                        $row->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                    ])->all(),
            ],
            'bonuses' => [
                'columns' => ['Participant', 'Phone', 'Bonus type', 'Program', 'Credited ETB', 'Remaining ETB', 'Status', 'Credited at', 'Expires at'],
                'records' => BonusTransaction::query()->with(['user', 'program'])->whereBetween('credited_at', [$from, $to])->latest('credited_at')->limit(500)->get()
                    ->map(fn (BonusTransaction $bonus) => [
                        $bonus->user?->name ?? 'Account removed',
                        $bonus->user?->phone,
                        $bonus->type,
                        $bonus->program?->title_en,
                        (string) $bonus->amount,
                        (string) $bonus->amount_remaining,
                        $bonus->status,
                        $bonus->credited_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                        $bonus->expires_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                    ])->all(),
            ],
            'winners' => [
                'columns' => ['Item ID', 'Auction', 'Winner', 'Winning amount', 'Published'],
                'records' => AuctionResult::query()->with(['auction', 'winner'])->whereNotNull('winner_user_id')->whereNotNull('published_at')->whereBetween('published_at', [$from, $to])->latest('published_at')->limit(500)->get()
                    ->map(fn (AuctionResult $result) => [
                        $result->auction?->reference,
                        $result->auction?->title,
                        $result->winner?->name,
                        (string) $result->winning_amount,
                        $result->published_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                    ])->all(),
            ],
            default => [
                'columns' => ['Metric', 'Value'],
                'records' => [
                    ['Participants registered', User::query()->whereBetween('created_at', [$from, $to])->count()],
                    ['Accepted bids', Bid::query()->where('status', 'accepted')->whereBetween('submitted_at', [$from, $to])->count()],
                    ['Auctions created', Auction::query()->whereBetween('created_at', [$from, $to])->count()],
                    ['Auction joins', AuctionParticipant::query()->whereBetween('joined_at', [$from, $to])->count()],
                    ['Published winners', AuctionResult::query()->whereNotNull('winner_user_id')->whereNotNull('published_at')->whereBetween('published_at', [$from, $to])->count()],
                    ['Deposits (ETB)', (string) WalletTransaction::query()->where('type', 'deposit')->where('direction', 'credit')->whereBetween('created_at', [$from, $to])->sum('amount')],
                    ['Entry fees (ETB)', $this->entryFeeTotal($from, $to)],
                    ['Legacy sealed-bid wallet charges (historical)', (string) WalletTransaction::query()->where('type', 'bid_fee')->whereBetween('created_at', [$from, $to])->sum('amount')],
                    ['Winning amounts recorded at handover (ETB)', (string) AuctionSettlement::query()->where('status', 'paid')->whereBetween('paid_at', [$from, $to])->sum('amount')],
                ],
            ],
        };
    }

    /**
     * @return list<string>
     */
    private function entryFeeTotal(Carbon $from, Carbon $to): string
    {
        return (string) BigDecimal::of((string) WalletTransaction::query()->where('type', 'participation_fee')->whereBetween('created_at', [$from, $to])->sum('amount'))
            ->plus((string) PaymentTransaction::query()->directEntryFees()->whereBetween('verified_at', [$from, $to])->sum('amount'))->toScale(2);
    }

    private function entryFeeSeries(Carbon $from, Carbon $to, array $labels): array
    {
        $wallet = $this->sumByDay(WalletTransaction::query()->where('type', 'participation_fee')->whereBetween('created_at', [$from, $to]), 'created_at', 'amount', $labels);
        $direct = $this->sumByDay(PaymentTransaction::query()->directEntryFees()->whereBetween('verified_at', [$from, $to]), 'verified_at', 'amount', $labels);

        return array_map(fn ($a, $b) => $a + $b, $wallet, $direct);
    }

    private function dayLabels(Carbon $from, Carbon $to): array
    {
        return collect(CarbonPeriod::create($from->copy()->startOfDay(), '1 day', $to->copy()->startOfDay()))
            ->map(fn (Carbon $day) => $day->format('Y-m-d'))
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $labels
     * @return list<int>
     */
    private function countByDay($query, string $column, array $labels): array
    {
        $dayExpression = $this->dayExpression($column);
        $counts = (clone $query)
            ->selectRaw($dayExpression.' as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        return collect($labels)->map(fn (string $day) => (int) ($counts[$day] ?? 0))->all();
    }

    /**
     * @param  list<string>  $labels
     * @return list<float>
     */
    private function sumByDay($query, string $column, string $amountColumn, array $labels): array
    {
        $dayExpression = $this->dayExpression($column);
        $sums = (clone $query)
            ->selectRaw($dayExpression.' as day, SUM('.$amountColumn.') as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        return collect($labels)->map(fn (string $day) => (float) ($sums[$day] ?? 0))->all();
    }

    private function dayExpression(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m-%d', {$column})"
            : "DATE({$column})";
    }

    /**
     * @param  list<string>  $labels
     * @param  list<int|float>  $data
     * @return array<string, mixed>
     */
    private function lineChart(string $label, array $labels, array $data): array
    {
        return [
            'type' => 'line',
            'title' => $label,
            'data' => [
                'labels' => $labels,
                'datasets' => [[
                    'label' => $label,
                    'data' => $data,
                    'borderColor' => '#3e2d69',
                    'backgroundColor' => 'rgba(62, 45, 105, 0.12)',
                    'fill' => true,
                    'tension' => 0.35,
                ]],
            ],
        ];
    }

    /**
     * @param  list<string>  $labels
     * @param  list<array{label: string, data: list<int|float>, borderColor: string}>  $datasets
     * @return array<string, mixed>
     */
    private function multiLineChart(array $labels, array $datasets): array
    {
        return [
            'type' => 'line',
            'title' => 'Trend',
            'data' => [
                'labels' => $labels,
                'datasets' => collect($datasets)->map(fn (array $set) => [
                    'label' => $set['label'],
                    'data' => $set['data'],
                    'borderColor' => $set['borderColor'],
                    'backgroundColor' => 'transparent',
                    'fill' => false,
                    'tension' => 0.35,
                ])->all(),
            ],
        ];
    }

    /**
     * @param  Collection<string, int|string>  $values
     * @return array<string, mixed>
     */
    private function doughnutChart(string $title, Collection $values): array
    {
        return [
            'type' => 'doughnut',
            'title' => $title,
            'data' => [
                'labels' => $values->keys()->values()->all(),
                'datasets' => [[
                    'data' => $values->values()->map(fn ($value) => (int) $value)->all(),
                    'backgroundColor' => ['#3e2d69', '#0f766e', '#f4a032', '#9f1239', '#57534e', '#5b45a0', '#047857'],
                ]],
            ],
        ];
    }
}
