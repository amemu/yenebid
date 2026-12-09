<?php

namespace App\Http\Controllers;

use App\Models\BonusProgram;
use App\Models\BonusTransaction;
use App\Models\Content;
use App\Services\BonusService;
use App\Services\WalletService;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class BonusController extends Controller
{
    public function __construct(
        private readonly BonusService $bonuses,
        private readonly WalletService $wallets,
    ) {}

    public function index(Request $request)
    {
        $programs = BonusProgram::query()
            ->where('enabled', true)
            ->where(fn ($query) => $query->whereNull('campaign_start_at')->orWhere('campaign_start_at', '<=', now('UTC')))
            ->where(fn ($query) => $query->whereNull('campaign_end_at')->orWhere('campaign_end_at', '>=', now('UTC')))
            ->orderBy('display_order')
            ->get();
        $user = $request->user();
        $wallet = $user ? $this->wallets->provision($user) : null;
        $history = $user ? $this->bonuses->userHistory($user) : collect();
        $bonusPage = Content::query()->where('slug', 'bonus')->where('is_published', true)->first()
            ?? new Content([
                'group' => 'page',
                'slug' => 'bonus',
                'title' => 'Bonus programmes',
                'title_am' => 'የቦነስ ፕሮግራሞች',
                'body' => 'Explore the current bonus programmes and review each programme’s qualifying rules.',
                'body_am' => 'የአሁኑን የቦነስ ፕሮግራሞች ይመልከቱ እና የእያንዳንዱን መስፈርቶች ያንብቡ።',
                'is_published' => true,
            ]);
        $bonusFaqs = Content::query()->where('group', 'bonus_faq')->where('is_published', true)->orderBy('sort_order')->get();
        $bonusTerms = Content::query()->where('group', 'bonus_terms')->where('is_published', true)->orderBy('sort_order')->get();
        $progress = $user
            ? $programs->where('type', 'loyalty')->mapWithKeys(fn (BonusProgram $program) => [
                $program->id => $this->bonuses->loyaltyProgress($user, $program),
            ])
            : collect();

        return view('site.bonuses', [
            'programs' => $programs,
            'user' => $user,
            'wallet' => $wallet,
            'history' => $history,
            'progress' => $progress,
            'bonusPage' => $bonusPage,
            'bonusFaqs' => $bonusFaqs,
            'bonusTerms' => $bonusTerms,
            'seo' => Seo::resolve(Seo::fromContent($bonusPage), 'bonus'),
        ]);
    }

    public function apiIndex()
    {
        return response()->json([
            'items' => BonusProgram::query()
                ->where('enabled', true)
                ->where(fn ($query) => $query->whereNull('campaign_start_at')->orWhere('campaign_start_at', '<=', now('UTC')))
                ->where(fn ($query) => $query->whereNull('campaign_end_at')->orWhere('campaign_end_at', '>=', now('UTC')))
                ->orderBy('display_order')
                ->get()
                ->map(function (BonusProgram $program): array {
                    $hasTiers = is_array($program->deposit_tiers) && $program->deposit_tiers !== [];
                    $hasPercentage = $program->deposit_percentage !== null;

                    return [
                        'type' => $program->type,
                        'title' => $program->localized('title'),
                        'description' => $program->localized('description'),
                        'amount' => (string) $program->amount,
                        'amount_is_fixed' => $program->type !== 'deposit' || (! $hasTiers && ! $hasPercentage),
                        'bonus_mode' => $program->type !== 'deposit'
                            ? 'fixed'
                            : ($hasTiers ? 'tiered_percentage' : ($hasPercentage ? 'percentage' : 'fixed')),
                        'deposit_minimum' => $program->type === 'deposit' ? (string) $program->deposit_minimum : null,
                        'deposit_percentage' => $program->type === 'deposit' && $hasPercentage ? (string) $program->deposit_percentage : null,
                        'deposit_tiers' => $program->type === 'deposit' ? ($program->deposit_tiers ?? []) : [],
                        'deposit_cap' => $program->type === 'deposit' && $program->deposit_cap !== null ? (string) $program->deposit_cap : null,
                        'expiry_days' => $program->expiry_days,
                        'banner_url' => $program->banner_path ? Storage::disk('public')->url($program->banner_path) : null,
                        'terms' => $program->localized('terms'),
                    ];
                }),
        ]);
    }

    public function apiMine(Request $request)
    {
        $user = $request->user();
        $wallet = $this->wallets->provision($user);
        $program = BonusProgram::query()->where('type', 'loyalty')->first();
        if ($program && ! $program->activeNow()) {
            $program = null;
        }

        return response()->json([
            'cash_balance' => (string) $wallet->available_balance,
            'bonus_balance' => (string) $wallet->bonus_balance,
            'progress' => $program ? $this->bonuses->loyaltyProgress($user, $program) : null,
            'history' => $this->bonuses->userHistory($user)->map(fn (BonusTransaction $bonus) => [
                'type' => $bonus->type,
                'title' => $bonus->program->localized('title'),
                'amount' => (string) $bonus->amount,
                'remaining' => (string) $bonus->amount_remaining,
                'used' => (string) $bonus->amount_used,
                'status' => $bonus->status,
                'credited_at' => $bonus->credited_at,
                'expires_at' => $bonus->expires_at,
            ]),
        ]);
    }
}
