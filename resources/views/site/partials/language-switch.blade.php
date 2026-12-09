@php($compactLanguageSwitch = (bool) ($mobile ?? false))
<nav id="site-language-{{ $compactLanguageSwitch ? 'mobile' : 'desktop' }}" class="inline-flex shrink-0 items-center rounded-full border border-line bg-white p-1 shadow-sm" aria-label="Choose language">
    <a
        href="{{ request()->fullUrlWithQuery(['lang' => 'en']) }}"
        lang="en"
        @class([
            'rounded-full px-2.5 py-1.5 text-[11px] font-bold transition sm:px-3 sm:text-xs',
            'bg-brand text-white shadow-sm' => app()->getLocale() === 'en',
            'text-ink/60 hover:bg-paper hover:text-ink' => app()->getLocale() !== 'en',
        ])
        @if (app()->getLocale() === 'en') aria-current="page" @endif
    ><span class="sr-only">English</span><span aria-hidden="true">{{ $compactLanguageSwitch ? 'EN' : 'English' }}</span></a>
    <a
        href="{{ request()->fullUrlWithQuery(['lang' => 'am']) }}"
        lang="am"
        @class([
            'rounded-full px-2.5 py-1.5 text-[11px] font-bold transition sm:px-3 sm:text-xs',
            'bg-brand text-white shadow-sm' => app()->getLocale() === 'am',
            'text-ink/60 hover:bg-paper hover:text-ink' => app()->getLocale() !== 'am',
        ])
        @if (app()->getLocale() === 'am') aria-current="page" @endif
    ><span class="sr-only">አማርኛ</span><span aria-hidden="true">{{ $compactLanguageSwitch ? 'አማ' : 'አማርኛ' }}</span></a>
</nav>
