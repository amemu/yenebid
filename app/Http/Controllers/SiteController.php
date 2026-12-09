<?php

namespace App\Http\Controllers;

use App\Models\Auction;
use App\Models\AuctionResult;
use App\Models\Category;
use App\Models\Content;
use App\Models\PaymentMethod;
use App\Models\SupportTicket;
use App\Models\SystemSetting;
use App\Services\WalletDepositMethodCatalog;
use App\Support\Reference;
use App\Support\Seo;
use App\Support\StarPaySettings;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SiteController extends Controller
{
    public function home()
    {
        $homePage = Content::query()->where('slug', 'home')->where('is_published', true)->first();
        $live = Auction::query()->with(['category', 'images'])->withCount(['participants', 'submittedBids'])
            ->where('status', 'live')
            ->where('opens_at', '<=', now())
            ->where('closes_at', '>', now())
            ->orderBy('closes_at')
            ->get();

        $featured = Auction::query()->with(['category', 'images'])->withCount(['participants', 'submittedBids'])
            ->where('is_featured', true)
            ->where('status', 'live')
            ->where('opens_at', '<=', now())
            ->where('closes_at', '>', now())
            ->inRandomOrder()
            ->limit(4)
            ->get();

        if ($featured->count() < 4) {
            $extra = $live->whereNotIn('id', $featured->pluck('id'))
                ->shuffle()
                ->take(4 - $featured->count())
                ->values();
            $featured = $featured->concat($extra)->take(4)->values();
        }

        return view('site.home', [
            'categories' => Category::query()
                ->where('is_active', true)
                ->withCount(['auctions' => fn ($query) => $query->whereIn('status', ['live', 'scheduled', 'completed', 'completed_no_winner'])])
                ->orderByDesc('auctions_count')
                ->orderBy('sort_order')
                ->limit(4)
                ->get(),
            'categoryImages' => [
                'electronics' => 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?auto=format&fit=crop&w=900&q=80',
                'home-living' => 'https://images.unsplash.com/photo-1586023492125-27b2c045efd7?auto=format&fit=crop&w=900&q=80',
                'fashion' => 'https://images.unsplash.com/photo-1445205170230-053b83016050?auto=format&fit=crop&w=900&q=80',
                'experiences' => 'https://images.unsplash.com/photo-1507525428034-b723cf961d3e?auto=format&fit=crop&w=900&q=80',
            ],
            'featured' => $featured,
            'live' => $live,
            'ending' => $live->sortBy('closes_at')->take(4)->values(),
            'upcoming' => Auction::query()->with(['category', 'images'])->withCount(['participants', 'submittedBids'])
                ->whereIn('status', ['live', 'scheduled'])
                ->where('opens_at', '>', now())
                ->where('closes_at', '>', now())
                ->orderBy('opens_at')
                ->limit(4)
                ->get(),
            'completed' => Auction::query()->with(['category', 'images', 'result.winner'])->withCount('submittedBids')
                ->whereIn('status', ['completed', 'completed_no_winner'])
                ->latest('updated_at')->limit(4)->get(),
            'winners' => AuctionResult::query()->with(['auction.images', 'winner.profile'])
                ->whereNotNull('published_at')->whereNotNull('winner_user_id')
                ->whereHas('auction', fn ($query) => $query->where('status', '!=', 'archived'))
                ->latest('published_at')->limit(8)->get(),
            'faqs' => Content::query()->where('group', 'faq')->where('is_published', true)->orderBy('sort_order')->get(),
            'steps' => Content::query()->where('group', 'how')->where('is_published', true)->orderBy('sort_order')->get(),
            'homePage' => $homePage,
            'heroImageUrl' => $homePage?->heroImageUrl(),
        ]);
    }

    public function featuredAuctions(Request $request)
    {
        $data = $request->validate([
            'sort' => ['required', 'in:fee,newest,random'],
        ]);
        $query = Auction::query()
            ->with(['category', 'images'])
            ->withCount(['participants', 'submittedBids'])
            ->where('status', 'live')
            ->where('opens_at', '<=', now())
            ->where('closes_at', '>', now());

        if ($data['sort'] === 'fee') {
            $query->orderBy('participation_fee')->orderByDesc('id');
        } elseif ($data['sort'] === 'newest') {
            $query->orderByDesc('created_at')->orderByDesc('id');
        } else {
            $query->inRandomOrder();
        }

        return response()->json([
            'html' => view('site.partials.featured-auction-cards', [
                'auctions' => $query->limit(4)->get(),
            ])->render(),
        ])->header('Cache-Control', 'no-store');
    }

    public function searchSuggest(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['items' => []]);
        }

        $items = Auction::query()
            ->with('category:id,name')
            ->where(function ($query) use ($q): void {
                $query->where('title', 'like', '%'.$q.'%')
                    ->orWhereHas('category', fn ($category) => $category->where('name', 'like', '%'.$q.'%'));
            })
            ->whereIn('status', ['live', 'scheduled', 'completed', 'completed_no_winner'])
            ->orderByRaw("case when status = 'live' then 0 when status = 'scheduled' then 1 else 2 end")
            ->orderBy('closes_at')
            ->limit(8)
            ->get(['id', 'category_id', 'title', 'slug', 'reference', 'status', 'opens_at', 'closes_at'])
            ->map(fn (Auction $auction) => [
                'title' => $auction->title,
                'category' => $auction->category?->name ?? 'Auction',
                'slug' => $auction->slug,
                'reference' => $auction->reference,
                'status' => $auction->publicStatus(),
                'url' => route('auctions.show', $auction),
            ]);

        return response()->json(['items' => $items]);
    }

    public function auctions(Request $request)
    {
        $status = $request->string('status')->toString() ?: 'live';
        $sort = $request->string('sort')->toString() ?: 'expiry';
        $status = in_array($status, ['live', 'upcoming', 'completed'], true) ? $status : 'live';
        $sort = in_array($sort, ['fee', 'alpha', 'release', 'expiry'], true) ? $sort : 'expiry';
        $isAppendRequest = $request->boolean('append');
        $pageContent = $isAppendRequest
            ? null
            : Content::query()->where('slug', 'auctions')->where('is_published', true)->first();
        $query = Auction::query()->with(['category', 'images'])->withCount(['participants', 'submittedBids'])
            ->when($request->filled('category'), fn ($builder) => $builder->where('category_id', $request->integer('category')))
            ->when($request->filled('q'), function ($builder) use ($request): void {
                $term = '%'.$request->string('q').'%';
                $builder->where(function ($search) use ($term): void {
                    $search->where('title', 'like', $term)
                        ->orWhereHas('category', fn ($category) => $category->where('name', 'like', $term));
                });
            });

        $query = match ($status) {
            'upcoming' => $query->whereIn('status', ['scheduled', 'live'])
                ->where('opens_at', '>', now())
                ->where('closes_at', '>', now()),
            'completed' => $query->whereIn('status', ['completed', 'completed_no_winner']),
            default => $query->where('status', 'live')
                ->where('opens_at', '<=', now())
                ->where('closes_at', '>', now()),
        };

        $query = match ($sort) {
            'fee' => $query->orderBy('participation_fee')->orderBy('title')->orderBy('id'),
            'alpha' => $query->orderBy('title')->orderBy('id'),
            'release' => $query->orderBy('opens_at')->orderBy('published_at')->orderBy('id'),
            default => $status === 'upcoming'
                ? $query->orderBy('opens_at')->orderBy('id')
                : ($status === 'completed'
                    ? $query->latest('updated_at')->orderByDesc('id')
                    : $query->orderBy('closes_at')->orderBy('id')),
        };

        $auctions = $query->paginate(12)->withQueryString();
        $heroImageUrl = $pageContent?->heroImageUrl();

        if ($request->ajax()) {
            $payload = [
                'status' => $status,
                'resultsHtml' => view('site.partials.auction-results', compact('auctions'))->render(),
                'count' => $auctions->count(),
                'total' => $auctions->total(),
                'currentPage' => $auctions->currentPage(),
                'hasMorePages' => $auctions->hasMorePages(),
                'nextPageUrl' => $auctions->nextPageUrl(),
            ];
            if (! $isAppendRequest) {
                $payload['heroHtml'] = view('site.partials.auction-index-hero', [
                    'pageContent' => $pageContent,
                    'heroImageUrl' => $heroImageUrl,
                ])->render();
            }

            return response()->json($payload)
                ->header('Cache-Control', 'no-store')
                ->header('Vary', 'X-Requested-With');
        }

        return view('site.auctions', [
            'auctions' => $auctions,
            'categories' => Category::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'status' => $status,
            'sort' => $sort,
            'heroImageUrl' => $heroImageUrl,
            'pageContent' => $pageContent,
        ]);
    }

    public function show(Auction $auction)
    {
        abort_if(in_array($auction->status, ['draft', 'archived'], true) && ! auth()->user()?->canAdmin('auctions.read'), 404);

        $auction->load(['category', 'images', 'result.winner', 'result.winningBid', 'result.details.user', 'settlement', 'delivery']);
        $auction->loadCount('submittedBids');
        $user = auth()->user();
        $participation = $user ? $auction->participants()->where('user_id', $user->id)->first() : null;
        $myBids = $user
            ? $auction->bids()->where('user_id', $user->id)->latest('submitted_at')->get()
            : collect();

        $publishedResult = $auction->result && $auction->result->published_at ? $auction->result : null;
        $bidSummary = collect();
        if ($publishedResult) {
            $frequency = $publishedResult->details->keyBy(fn ($detail) => (string) $detail->amount_minor);
            $bidSummary = $auction->bids()
                ->with('user')
                ->where('status', 'accepted')
                ->orderBy('amount')
                ->orderBy('submitted_at')
                ->get()
                ->map(function ($bid) use ($publishedResult, $frequency) {
                    $minor = $bid->canonicalAmountMinor();
                    $detail = $frequency->get($minor);
                    $isUnique = (bool) ($detail?->is_unique);
                    $isWinning = (bool) ($detail?->is_winning) || $publishedResult->winning_bid_id === $bid->id;

                    return [
                        'bid_id' => $bid->reference,
                        'amount' => (string) $bid->amount,
                        'amount_minor' => (int) $minor,
                        'frequency' => (int) ($detail?->frequency ?? 1),
                        'is_unique' => $isUnique,
                        'is_winning' => $isWinning,
                        'name' => $isUnique || $isWinning
                            ? mask_name($bid->user?->name)
                            : 'Hidden · duplicated',
                        'phone' => $isUnique || $isWinning
                            ? mask_phone($bid->user?->phone)
                            : '',
                        'submitted_at' => optional($bid->submitted_at)->timezone(config('app.timezone'))->format('d M Y H:i'),
                        'submitted_ts' => optional($bid->submitted_at)->timestamp ?? 0,
                    ];
                })
                ->values();
        }

        return view('site.auction', [
            'seo' => Seo::resolve([
                'title' => $auction->title,
                'description' => Str::limit(strip_tags((string) ($auction->description ?: $auction->title)), 160, ''),
                'image' => $auction->imageUrl(),
                'keywords' => '5Santim, '.$auction->title.', lowest unique bid',
            ]),
            'auction' => $auction,
            'participation' => $participation,
            'myBids' => $myBids,
            'publishedResult' => $publishedResult,
            'bidSummary' => $bidSummary,
            'walletDepositAvailable' => app(WalletDepositMethodCatalog::class)->enabled()->isNotEmpty(),
            'directPaymentMethods' => app(WalletDepositMethodCatalog::class)->enabled()->whereIn('driver', ['starpay', 'arifpay'])->values(),
            'paymentMethods' => PaymentMethod::query()
                ->where('enabled', true)
                ->orderBy('name')
                ->get()
                ->filter(function (PaymentMethod $method) {
                    if ($method->driver === 'sandbox' && ! app()->environment(['local', 'testing'])) {
                        return false;
                    }

                    if ($method->driver === 'chapa' && ! config('santim.chapa.secret')) {
                        return false;
                    }

                    if ($method->driver === 'starpay' && ! StarPaySettings::isConfigured()) {
                        return false;
                    }

                    return true;
                })
                ->values(),
        ]);
    }

    public function winners(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $term = trim((string) ($filters['q'] ?? ''));

        $results = AuctionResult::query()->with(['auction.images', 'auction.category', 'winner'])
            ->whereNotNull('published_at')
            ->whereNotNull('winner_user_id')
            ->whereHas('auction', fn ($query) => $query->where('status', '!=', 'archived'))
            ->when($term !== '', fn ($query) => $query->whereHas('auction', fn ($auction) => $auction->where('title', 'like', '%'.$term.'%')))
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('published_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('published_at', '<=', $filters['to']))
            ->latest('published_at')
            ->paginate(16)
            ->withQueryString();
        $auctionSuggestions = AuctionResult::query()
            ->join('auction_items', 'auction_items.id', '=', 'auction_results.auction_id')
            ->whereNotNull('auction_results.published_at')
            ->whereNotNull('auction_results.winner_user_id')
            ->where('auction_items.status', '!=', 'archived')
            ->distinct()
            ->orderBy('auction_items.title')
            ->limit(100)
            ->pluck('auction_items.title');

        $pageContent = Content::query()->where('slug', 'winners')->where('is_published', true)->first();

        return view('site.winners', [
            'results' => $results,
            'auctionSuggestions' => $auctionSuggestions,
            'heroImageUrl' => $pageContent?->heroImageUrl(),
            'pageContent' => $pageContent,
            'filters' => [
                'q' => $term,
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
            ],
        ]);
    }

    public function apiAuctions()
    {
        return Auction::query()->with('category:id,name,slug')
            ->whereIn('status', ['live', 'scheduled', 'completed', 'completed_no_winner'])
            ->latest('closes_at')
            ->paginate(20);
    }

    public function apiAuction(Auction $auction)
    {
        abort_if(in_array($auction->status, ['draft', 'archived'], true), 404);
        $auction->load('category:id,name,slug');

        return [
            'reference' => $auction->reference,
            'title' => $auction->title,
            'status' => $auction->publicStatus(),
            'category' => $auction->category?->name,
            'min_bid' => (string) $auction->min_bid,
            'max_bid' => (string) $auction->max_bid,
            'participation_fee' => (string) $auction->participation_fee,
            'opens_at' => $auction->opens_at?->toIso8601String(),
            'closes_at' => $auction->closes_at?->toIso8601String(),
            'currency' => config('santim.currency'),
        ];
    }

    public function page(string $slug)
    {
        $page = Content::query()->where('slug', $slug)->where('is_published', true)->firstOrFail();
        $related = Content::query()
            ->where('group', 'page')
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->get();
        $seo = Seo::resolve(Seo::fromContent($page));

        if ($slug === 'how-it-works') {
            return view('site.how-it-works', [
                'seo' => $seo,
                'page' => $page,
                'faqs' => Content::query()->where('group', 'faq')->where('is_published', true)->orderBy('sort_order')->get(),
                'steps' => Content::query()->where('group', 'how')->where('is_published', true)->orderBy('sort_order')->get(),
            ]);
        }

        if ($slug === 'contact') {
            return view('site.contact', [
                'seo' => $seo,
                'page' => $page,
                'telegram' => 'https://t.me/Vsantim_support',
                'phone' => '+251 70 166 2627',
                'officeAddress' => 'Gulf Aziz Building, Bole',
            ]);
        }

        if ($slug === 'help-center') {
            return view('site.help', [
                'seo' => $seo,
                'page' => $page,
                'related' => $related,
            ]);
        }

        return view('site.page', [
            'seo' => $seo,
            'page' => $page,
            'related' => $related,
        ]);
    }

    public function contactSubmit(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:120'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        SupportTicket::query()->create([
            'reference' => Reference::make('SUP'),
            'user_id' => $request->user()?->id,
            'subject' => 'Contact form: '.$data['name'],
            'body' => "Name: {$data['name']}\nPhone: {$data['phone']}\nEmail: ".($data['email'] ?: '—')."\n\n".$data['message'],
            'status' => 'open',
        ]);

        return back()->with('success', 'Thanks. Your message was sent to 5Santim support.');
    }
}
