{{-- The SIES Campus Portal icon: a navy tile with an open book and a teal check (see public/brand).
     Inline so it is sharp at any size and needs no extra request.
     :size = width and height in pixels. edge = a faint light outline, for navy backgrounds (the sidebar). --}}
@props(['size' => 40, 'edge' => false])
@php($gradient = 'sies-tile-' . \Illuminate\Support\Str::random(6))
<svg {{ $attributes->merge(['class' => 'logo-mark']) }} xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="{{ $size }}" height="{{ $size }}" role="img" aria-label="SIES Campus Portal">
    <defs>
        <linearGradient id="{{ $gradient }}" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#1a4677"/>
            <stop offset="1" stop-color="#0c2645"/>
        </linearGradient>
    </defs>
    @if ($edge)
        <rect x="0.75" y="0.75" width="62.5" height="62.5" rx="14.5" fill="url(#{{ $gradient }})" stroke="#ffffff" stroke-opacity="0.22" stroke-width="1.5"/>
    @else
        <rect width="64" height="64" rx="15" fill="url(#{{ $gradient }})"/>
    @endif
    <path d="M12 21.5c6.5-3.2 13.5-3 19 1.2V47c-5.5-3.6-12.5-3.9-19-1.2z" fill="#ffffff"/>
    <path d="M52 21.5c-6.5-3.2-13.5-3-19 1.2V47c5.5-3.6 12.5-3.9 19-1.2z" fill="#dff6f2"/>
    <path d="M16.5 28.2c3.4-1.1 6.8-.9 10 .5M16.5 33.4c3.4-1.1 6.8-.9 10 .5M16.5 38.6c3.4-1.1 6.8-.9 10 .5" stroke="#9fb3cc" stroke-width="1.8" stroke-linecap="round" fill="none"/>
    <path d="M37 34.6l4.2 4.2 8.6-9.6" stroke="#20b8a4" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
    <path d="M14 51.5c11.5-3.2 24.5-3.2 36 0" stroke="#42d6c2" stroke-width="2.6" stroke-linecap="round" fill="none"/>
</svg>
