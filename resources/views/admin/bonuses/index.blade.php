@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-7xl space-y-8">
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="kicker">Rewards and wallet controls</p>
            <h1 class="section-title">Bonus management</h1>
            <p class="mt-2 max-w-3xl text-sm text-ink/55">Bonus funds are held separately from cash, can only be spent on bid and entry fees, and expire independently. All changes and credits are recorded in the audit trail.</p>
        </div>
        <a class="btn btn-ghost" href="{{ route('admin.bonuses.report') }}">Open bonus report</a>
    </header>

    <form class="card space-y-3 p-5" method="POST" action="{{ route('admin.bonuses.caps') }}">
        @csrf @method('PUT')
        <div>
            <h2 class="font-bold">Per-user bonus limits</h2>
            <p class="text-sm text-ink/55">Set 0 for no cap. Limits apply to future bonus credits and never change existing balances.</p>
        </div>
        <div class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
            <div><label class="label" for="bonus-daily-cap">Daily cap ETB</label><input class="field" id="bonus-daily-cap" name="daily_cap" type="number" min="0" max="100000000" step="0.01" value="{{ old('daily_cap', $dailyCap) }}" required></div>
            <div><label class="label" for="bonus-lifetime-cap">Lifetime cap ETB</label><input class="field" id="bonus-lifetime-cap" name="lifetime_cap" type="number" min="0" max="100000000" step="0.01" value="{{ old('lifetime_cap', $lifetimeCap) }}" required></div>
            <button class="btn btn-primary" type="submit">Save caps</button>
        </div>
    </form>

    <section class="grid gap-5 xl:grid-cols-3">
        @foreach ($programs as $program)
            @php
                $depositTierRows = old('deposit_tiers', $program->deposit_tiers ?? []);
                $depositTierRows = is_array($depositTierRows)
                    ? array_values(array_filter($depositTierRows, 'is_array'))
                    : [];
            @endphp
            <article class="card overflow-hidden">
                <div class="border-b border-line p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="kicker">{{ ucfirst($program->type) }} bonus</p>
                            <h2 class="mt-1 text-xl font-extrabold">{{ $program->title_en }}</h2>
                        </div>
                        <span class="badge {{ $program->enabled ? 'badge-ok' : 'badge-muted' }}">{{ $program->enabled ? 'Enabled' : 'Disabled' }}</span>
                    </div>
                    @if ($program->banner_path)
                        <img class="mt-4 aspect-[2/1] w-full rounded-2xl object-cover" src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($program->banner_path) }}" alt="" loading="lazy">
                    @else
                        <div class="mt-4 flex aspect-[2/1] items-center justify-center rounded-2xl bg-gradient-to-br from-brand to-[#5b45a0] text-2xl font-extrabold tracking-[0.08em] text-white">YENEBID</div>
                    @endif
                </div>

                <form class="space-y-4 p-5" method="POST" action="{{ route('admin.bonuses.update', $program) }}" enctype="multipart/form-data" @if ($program->type === 'deposit') x-data="{ depositTiers: @js($depositTierRows), depositPercentage: @js((string) old('deposit_percentage', $program->deposit_percentage ?? '')) }" @endif>
                    @csrf @method('PUT')
                    <input type="hidden" name="enabled" value="0">
                    <label class="flex items-center gap-2 text-sm font-semibold">
                        <input type="checkbox" name="enabled" value="1" @checked($program->enabled)>
                        Enable this bonus program
                    </label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="label">{{ $program->type === 'deposit' ? 'Fixed bonus amount ETB' : 'Bonus amount ETB' }}</label>
                            <input class="field" name="amount" type="number" min="0" max="1000000" step="0.01" value="{{ old('amount', $program->amount) }}" @required($program->type !== 'deposit') @if ($program->type === 'deposit') x-show="depositTiers.length === 0 && !depositPercentage" :disabled="depositTiers.length > 0 || !!depositPercentage" :required="depositTiers.length === 0 && !depositPercentage" @endif>
                            @if ($program->type === 'deposit')
                                <p class="mt-1 text-xs text-ink/50">Used only for fixed bonuses. Percentage settings replace this amount.</p>
                            @endif
                        </div>
                        <div><label class="label">Display order</label><input class="field" name="display_order" type="number" min="0" max="1000" value="{{ old('display_order', $program->display_order) }}" required></div>
                    </div>
                    <div><label class="label">Title · English</label><input class="field" name="title_en" maxlength="160" value="{{ old('title_en', $program->title_en) }}" required></div>
                    <div><label class="label">Short description · English</label><textarea class="field min-h-20" name="description_en" maxlength="3000">{{ old('description_en', $program->description_en) }}</textarea></div>
                    <div><label class="label">Short description · Amharic</label><textarea class="field min-h-20" name="description_am" maxlength="3000">{{ old('description_am', $program->description_am) }}</textarea></div>

                    @if ($program->type === 'welcome')
                        <p class="rounded-2xl bg-brand-soft/50 px-4 py-3 text-sm text-ink/75">Phone verification is required. Welcome has no separate “Maximum awards per user” setting: it is awarded once per eligible account, subject to the global daily and lifetime ETB caps. An admin reset can reopen eligibility.</p>
                    @elseif ($program->type === 'loyalty')
                        <div><label class="label">Valid bids required for each bonus</label><input class="field" name="loyalty_required_bids" type="number" min="1" max="100000" value="{{ old('loyalty_required_bids', $program->loyalty_required_bids) }}" required></div>
                        <label class="flex gap-2 text-sm"><input type="checkbox" name="loyalty_repeats" value="1" @checked($program->loyalty_repeats)> Repeat after every required set of bids</label>
                        <div><label class="label">Maximum awards per user (blank = unlimited)</label><input class="field" name="loyalty_max_awards_per_user" type="number" min="1" value="{{ old('loyalty_max_awards_per_user', $program->loyalty_max_awards_per_user) }}"></div>
                        <label class="flex gap-2 text-sm"><input type="checkbox" name="loyalty_exclude_bonus_funded_bids" value="1" @checked($program->loyalty_exclude_bonus_funded_bids)> Do not count bids paid partly with bonus funds</label>
                    @else
                        <div class="space-y-4 rounded-2xl border border-line bg-paper/40 p-4">
                            <div x-show="depositTiers.length === 0">
                                <label class="label">Minimum single deposit ETB</label>
                                <input class="field" name="deposit_minimum" type="number" min="0.01" max="1000000" step="0.01" value="{{ old('deposit_minimum', $program->deposit_minimum) }}" :required="depositTiers.length === 0">
                                <p class="mt-1 text-xs text-ink/50">Used with a fixed bonus or one flat percentage. Tier ranges below set their own minimums.</p>
                            </div>
                            <div>
                                <label class="label">Single deposit percentage</label>
                                <input class="field" name="deposit_percentage" type="number" min="0.01" max="100" step="0.01" value="{{ old('deposit_percentage', $program->deposit_percentage) }}" x-model="depositPercentage" :disabled="depositTiers.length > 0">
                                <p class="mt-1 text-xs text-ink/50">Use this for one rate across all qualifying deposits, or leave blank and add percentage tiers below.</p>
                            </div>
                            <div>
                                <label class="label">Percentage bonus cap ETB</label>
                                <input class="field" name="deposit_cap" type="number" min="0.01" step="0.01" value="{{ old('deposit_cap', $program->deposit_cap) }}">
                                <p class="mt-1 text-xs text-ink/50">Optional maximum bonus per deposit; applies to flat percentages and tiers.</p>
                            </div>
                            <div class="space-y-3 border-t border-line pt-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <h3 class="text-sm font-bold">Tiered deposit percentages</h3>
                                        <p class="mt-1 text-xs text-ink/50">Ranges include both ends. At a shared boundary, the tier with the higher minimum applies. Tiers replace the fixed amount and single rate; deposits outside all tiers get no deposit bonus.</p>
                                    </div>
                                    <button type="button" class="btn btn-ghost min-h-9 px-3 py-1.5 text-xs" @click="depositTiers.push({ minimum: '', maximum: '', percentage: '' })" :disabled="depositTiers.length >= 20">Add tier</button>
                                </div>
                                <p x-show="depositTiers.length === 0" class="rounded-xl bg-white px-3 py-3 text-xs text-ink/50">No tiers configured. The fixed amount or single percentage above will apply.</p>
                                <template x-for="(tier, index) in depositTiers" :key="index">
                                    <div class="space-y-3 rounded-xl border border-line bg-white p-3">
                                        <div class="flex items-center justify-between gap-2">
                                            <p class="text-xs font-bold text-ink/65" x-text="`Tier ${index + 1}`"></p>
                                            <button type="button" class="text-xs font-semibold text-rose-700 hover:underline" @click="depositTiers.splice(index, 1)">Remove</button>
                                        </div>
                                        <div class="grid gap-3 sm:grid-cols-3">
                                            <div>
                                                <label class="label" :for="`deposit-tier-min-${index}`">Minimum deposit ETB</label>
                                                <input class="field" type="number" min="0.01" max="1000000" step="0.01" :id="`deposit-tier-min-${index}`" :name="`deposit_tiers[${index}][minimum]`" x-model="tier.minimum" required>
                                            </div>
                                            <div>
                                                <label class="label" :for="`deposit-tier-max-${index}`">Maximum deposit ETB</label>
                                                <input class="field" type="number" min="0.01" max="1000000" step="0.01" :id="`deposit-tier-max-${index}`" :name="`deposit_tiers[${index}][maximum]`" x-model="tier.maximum" placeholder="No maximum">
                                            </div>
                                            <div>
                                                <label class="label" :for="`deposit-tier-percent-${index}`">Bonus percentage</label>
                                                <input class="field" type="number" min="0.01" max="100" step="0.01" :id="`deposit-tier-percent-${index}`" :name="`deposit_tiers[${index}][percentage]`" x-model="tier.percentage" required>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                        <label class="flex gap-2 text-sm"><input type="checkbox" name="deposit_first_only" value="1" @checked($program->deposit_first_only)> First confirmed deposit only</label>
                        <div><label class="label">Maximum awards per user (blank = unlimited)</label><input class="field" name="deposit_max_awards_per_user" type="number" min="1" value="{{ old('deposit_max_awards_per_user', $program->deposit_max_awards_per_user) }}"></div>
                    @endif

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label">Campaign starts (optional)</label><input class="field" type="datetime-local" name="campaign_start_at" value="{{ old('campaign_start_at', $program->campaign_start_at?->timezone(config('app.timezone'))->format('Y-m-d\TH:i')) }}"></div>
                        <div><label class="label">Campaign ends (optional)</label><input class="field" type="datetime-local" name="campaign_end_at" value="{{ old('campaign_end_at', $program->campaign_end_at?->timezone(config('app.timezone'))->format('Y-m-d\TH:i')) }}"></div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="label">Bonus expiry</label>
                            <select class="field" name="expiry_mode">
                                <option value="days" @selected($program->expiry_days !== null)>Expires after a set number of days</option>
                                <option value="never" @selected($program->expiry_days === null)>Never expires</option>
                            </select>
                        </div>
                        <div><label class="label">Days after credit</label><input class="field" name="expiry_days" type="number" min="1" max="3650" value="{{ old('expiry_days', $program->expiry_days ?? 30) }}"></div>
                    </div>
                    <div><label class="label">Terms · English</label><textarea class="field min-h-24" name="terms_en" maxlength="10000">{{ old('terms_en', $program->terms_en) }}</textarea></div>
                    <div><label class="label">Terms · Amharic</label><textarea class="field min-h-24" name="terms_am" maxlength="10000">{{ old('terms_am', $program->terms_am) }}</textarea></div>
                    <div>
                        <label class="label">Banner image · JPG, PNG or WebP, max 2 MB</label>
                        <input class="field" type="file" name="banner_image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                        <label class="mt-2 flex gap-2 text-sm"><input type="checkbox" name="remove_banner" value="1"> Remove current banner</label>
                    </div>
                    <button class="btn btn-primary w-full" type="submit">Save {{ $program->type }} bonus</button>
                    <p class="text-xs text-ink/45">Last updated {{ $program->updated_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }} by {{ $program->updatedBy?->name ?? 'system' }}. Existing bonuses keep their original expiry.</p>
                </form>
            </article>
        @endforeach
    </section>

    <section class="card p-5">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-brand/15 bg-brand-soft/30 p-4">
            <div>
                <h2 class="font-bold">Public bonus page</h2>
                <p class="mt-1 text-sm text-ink/60">Edit the page banner, Amharic translation, FAQs, and global safeguards in Pages &amp; SEO.</p>
            </div>
            <a class="btn btn-ghost" href="{{ route('admin.content.index', ['group' => 'bonus_faq']) }}">Manage bonus page content</a>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-brand/15 bg-brand-soft/30 p-4">
            <div>
                <h2 class="font-bold">Bonus transaction report</h2>
                <p class="mt-1 text-sm text-ink/55">Search and export bonus credits, balances, use, expiry, and reversals in the separate report page.</p>
            </div>
            <a class="btn btn-primary" href="{{ route('admin.bonuses.report') }}">Open bonus report</a>
        </div>
    </section>

    <section class="card p-5">
        <h2 class="font-bold">Automatic expiry runs</h2>
        <p class="mt-1 text-sm text-ink/55">This job runs hourly. Configure Laravel’s scheduler cron in cPanel for expiry and reminders to run automatically.</p>
        <div class="mt-3 overflow-x-auto">
            <table class="data-table">
                <thead><tr><th>Started</th><th>Finished</th><th>Expired records</th><th>Total ETB</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($expiryRuns as $run)
                        <tr><td>{{ $run->started_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</td><td>{{ $run->finished_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}</td><td>{{ $run->expired_count }}</td><td>{{ money($run->expired_amount) }}</td><td class="capitalize">{{ $run->status }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="text-ink/50">No expiry runs recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
