<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auction;
use App\Models\AuctionResult;
use App\Models\AuctionSettlement;
use App\Models\AuditLog;
use App\Models\Bid;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $days = collect(range(13, 0))->map(fn ($daysAgo) => now()->subDays($daysAgo)->startOfDay());
        $depositSeries = $days->map(function ($day) {
            return (float) WalletTransaction::query()->where('type', 'deposit')->whereDate('created_at', $day)->sum('amount');
        });
        $feeSeries = $days->map(function ($day) {
            return (float) WalletTransaction::query()->where('type', 'participation_fee')->whereDate('created_at', $day)->sum('amount')
                + (float) PaymentTransaction::query()->directEntryFees()->whereDate('verified_at', $day)->sum('amount');
        });

        $statusCounts = Auction::query()->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');

        return view('admin.dashboard', [
            'stats' => [
                'users' => User::query()->count(),
                'verified' => User::query()->whereNotNull('phone_verified_at')->where('status', 'active')->count(),
                'live' => Auction::query()->where('status', 'live')->count(),
                'upcoming' => Auction::query()->where('status', 'scheduled')->count(),
                'completed' => Auction::query()->whereIn('status', ['completed', 'completed_no_winner'])->count(),
                'fees' => (string) \Brick\Math\BigDecimal::of((string) WalletTransaction::query()->where('type', 'participation_fee')->sum('amount'))
                    ->plus((string) PaymentTransaction::query()->directEntryFees()->sum('amount'))->toScale(2),
                'deposits' => WalletTransaction::query()->where('type', 'deposit')->sum('amount'),
                'debits' => WalletTransaction::query()->where('direction', 'debit')->sum('amount'),
                'bids' => Bid::query()->where('status', 'accepted')->count(),
                'winners' => AuctionResult::query()->whereNotNull('winner_user_id')->whereNotNull('published_at')->count(),
                'no_winners' => AuctionResult::query()->whereNull('winner_user_id')->count(),
                'pending_payments' => AuctionSettlement::query()->where('status', 'pending')->count(),
                'paid_settlements' => AuctionSettlement::query()->where('status', 'paid')->sum('amount'),
                'pending_reviews' => PaymentTransaction::query()->where('status', 'pending_review')->count(),
                'customer_funds' => Wallet::query()->sum('available_balance'),
            ],
            'labels' => $days->map(fn ($day) => $day->format('d M'))->values(),
            'deposits' => $depositSeries->values(),
            'fees' => $feeSeries->values(),
            'statuses' => $statusCounts,
            'activity' => AuditLog::query()->with('user')->latest('created_at')->limit(8)->get(),
        ]);
    }
}
