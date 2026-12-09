@php
    $variant = $variant ?? 'color';
    $size = $size ?? 'md';
    $sizes = [
        'sm' => 'text-lg sm:text-xl',
        'md' => 'text-xl sm:text-2xl',
        'lg' => 'text-2xl sm:text-3xl',
    ];
    $tone = $variant === 'reversed'
        ? 'text-white'
        : 'text-brand';
@endphp
<span
    class="inline-block {{ $sizes[$size] ?? $sizes['md'] }} font-bold tracking-[0.08em] {{ $tone }}"
    style="font-family: 'Space Grotesk', ui-sans-serif, system-ui, sans-serif;"
    aria-label="YeneBid"
>YENEBID</span>
