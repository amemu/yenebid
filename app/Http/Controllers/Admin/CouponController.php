<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auction;
use App\Models\AuctionCoupon;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CouponController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index()
    {
        $coupons = AuctionCoupon::query()
            ->with('auctions:id,title')
            ->withCount(['redemptions as redeemed_count' => fn ($query) => $query->where('status', 'redeemed')])
            ->orderByDesc('created_at')
            ->paginate(25);

        return view('admin.coupons.index', compact('coupons'));
    }

    public function create()
    {
        return view('admin.coupons.form', [
            'coupon' => new AuctionCoupon(['active' => true, 'all_auctions' => true, 'discount_percent' => '10.00']),
            'auctions' => $this->auctionOptions(),
            'editing' => false,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $auctionIds = $data['auction_ids'] ?? [];
        unset($data['auction_ids']);
        $coupon = DB::transaction(function () use ($data, $auctionIds, $request): AuctionCoupon {
            $coupon = AuctionCoupon::query()->create([
                ...$data,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            $coupon->auctions()->sync($auctionIds);

            return $coupon;
        });
        $this->audit->log('coupon.created', $coupon, [], $this->auditData($coupon), $request->user());

        return redirect()->route('admin.coupons.edit', $coupon)->with('success', 'Coupon created.');
    }

    public function edit(AuctionCoupon $coupon)
    {
        $coupon->load('auctions');

        return view('admin.coupons.form', [
            'coupon' => $coupon,
            'auctions' => $this->auctionOptions(),
            'editing' => true,
        ]);
    }

    public function update(Request $request, AuctionCoupon $coupon)
    {
        $data = $this->validated($request, $coupon);
        $auctionIds = $data['auction_ids'] ?? [];
        unset($data['auction_ids']);
        $before = $this->auditData($coupon);
        DB::transaction(function () use ($coupon, $data, $auctionIds, $request): void {
            $coupon->fill([
                ...$data,
                'updated_by' => $request->user()->id,
            ])->save();
            $coupon->auctions()->sync($auctionIds);
        });
        $this->audit->log('coupon.updated', $coupon, $before, $this->auditData($coupon->fresh()), $request->user());

        return redirect()->route('admin.coupons.edit', $coupon)->with('success', 'Coupon settings saved.');
    }

    private function validated(Request $request, ?AuctionCoupon $coupon = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => [
                'required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]{3,40}$/',
                Rule::unique('auction_coupons', 'code')->ignore($coupon?->id),
            ],
            'discount_percent' => ['required', 'numeric', 'gt:0', 'lte:100'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'active' => ['required', 'boolean'],
            'show_on_website' => ['required', 'boolean'],
            'all_auctions' => ['required', 'boolean'],
            'max_uses_per_user' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'auction_ids' => ['nullable', 'array', 'min:1'],
            'auction_ids.*' => ['integer', 'distinct', 'exists:auction_items,id'],
        ]);
        $data['active'] = $request->boolean('active');
        $data['show_on_website'] = $request->boolean('show_on_website');
        $data['all_auctions'] = $request->boolean('all_auctions');

        if (! $data['all_auctions'] && empty($data['auction_ids'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'auction_ids' => 'Choose at least one auction, or enable all auctions.',
            ]);
        }

        unset($data['auction_ids']);
        $data['auction_ids'] = $request->input('auction_ids', []);

        return $data;
    }

    private function auctionOptions()
    {
        return Auction::query()->orderByDesc('created_at')->get(['id', 'title', 'reference', 'status']);
    }

    private function auditData(AuctionCoupon $coupon): array
    {
        return [
            'code' => $coupon->code,
            'discount_percent' => (string) $coupon->discount_percent,
            'starts_at' => $coupon->starts_at?->toIso8601String(),
            'ends_at' => $coupon->ends_at?->toIso8601String(),
            'active' => $coupon->active,
            'show_on_website' => $coupon->show_on_website,
            'all_auctions' => $coupon->all_auctions,
            'max_uses_per_user' => $coupon->max_uses_per_user,
            'auction_ids' => $coupon->auctions()->pluck('auction_items.id')->all(),
        ];
    }
}
