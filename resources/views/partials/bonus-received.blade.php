<div
    x-data="{
        open: @js((bool) data_get(session('bonus_received'), 'amount')),
        bonus: @js(session('bonus_received')),
        close() { this.open = false; }
    }"
    x-on:bonus-received.window="if ($event.detail && Number($event.detail.amount) > 0) { bonus = $event.detail; open = true }"
    x-on:keydown.escape.window="close()"
    x-cloak
    x-show="open"
    x-transition.opacity
    class="fixed inset-0 z-[2147483100] grid place-items-center overflow-y-auto bg-[#171126]/70 p-4 backdrop-blur-sm"
    style="z-index:2147483100"
    role="dialog"
    aria-modal="true"
    aria-labelledby="bonus-received-title"
    @click.self="close()"
>
    <section class="relative w-full max-w-md overflow-hidden rounded-[2rem] border border-white/70 bg-white p-6 text-center shadow-[0_28px_90px_-28px_rgba(20,15,36,0.7)] sm:p-8">
        <div class="pointer-events-none absolute -top-20 left-1/2 h-52 w-52 -translate-x-1/2 rounded-full bg-accent/20 blur-3xl"></div>
        <button class="absolute top-4 right-4 grid h-9 w-9 place-items-center rounded-full bg-paper text-ink/60 hover:bg-brand-soft hover:text-brand" type="button" aria-label="Close" @click="close()">
            <svg viewBox="0 0 20 20" class="h-4 w-4" fill="none" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
        </button>
        <div class="relative mx-auto grid h-24 w-24 place-items-center rounded-[1.8rem] bg-gradient-to-br from-[#3e2d69] to-[#7254a5] text-[#f4a032] shadow-[0_16px_35px_-15px_rgba(62,45,105,0.7)]">
            <svg viewBox="0 0 64 64" class="h-14 w-14" fill="none" aria-hidden="true">
                <path d="M12 28h40v26H12zM8 20h48v10H8zM32 20v34M32 20H20.5a6.5 6.5 0 1 1 6.5-6.5c0 3.6 5 6.5 5 6.5Zm0 0h11.5a6.5 6.5 0 1 0-6.5-6.5c0 3.6-5 6.5-5 6.5Z" stroke="currentColor" stroke-width="3" stroke-linejoin="round"/>
                <path d="m8 7 1.2 3.2L12.5 11l-3.3 1.1L8 15.5l-1.1-3.4L3.5 11l3.4-.8L8 7Zm47 5 1.1 3 3 .8-3 .9-1.1 3.3-1-3.3-3.3-.9 3.3-.8 1-3Z" fill="currentColor"/>
            </svg>
        </div>
        <p class="relative mt-6 text-[11px] font-extrabold tracking-[0.2em] text-brand uppercase">Bonus credited</p>
        <h2 id="bonus-received-title" class="relative mt-2 font-display text-2xl font-extrabold tracking-tight text-ink sm:text-3xl">A little extra for your next bid</h2>
        <p class="relative mt-2 text-sm leading-6 text-ink/60">Your bonus is ready. It can be used for eligible auction bids and is kept separate from withdrawable cash.</p>
        <p x-show="Number(bonus?.amount) > 0" class="relative mt-5 text-4xl font-extrabold text-brand" x-text="`+ ETB ${Number(bonus?.amount ?? 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`"></p>
        <p x-show="bonus?.title" class="relative mt-1 text-xs font-semibold text-ink/55" x-text="bonus?.title ?? ''"></p>
        <div class="relative mt-7 grid gap-2 sm:grid-cols-2">
            <a class="btn btn-primary w-full" href="{{ route('auctions.index') }}">Browse auctions</a>
            <button class="btn btn-ghost w-full" type="button" @click="close()">Close</button>
        </div>
    </section>
</div>