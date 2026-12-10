@php
    // ?embed=1: the page is shown inside a dialog (resources/js/page-dialog.js) — content only, no menu or top bar.
    $embedded = request()->boolean('embed');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if ($embedded) class="is-embedded" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php $tabTitle = $attributes->get('tab-title') ?? $attributes->get('title'); @endphp
    <link rel="icon" href="{{ asset('brand/sies-mark.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('brand/sies-mark-160.png') }}">
    <title>{{ $tabTitle ? $tabTitle . ' · ' : '' }}SIES Campus Portal</title>
    @if ($embedded)
        <meta name="dialog-title" content="{{ $attributes->get('title') }}">
        <meta name="dialog-subtitle" content="{{ $attributes->get('subtitle') }}">
        <meta name="dialog-size" content="{{ $attributes->get('dialog-size') }}">
    @else
        <script>try { if (localStorage.getItem('sies.sidebar.pinned') === '1') document.documentElement.classList.add('sidebar-pinned'); } catch (e) {}</script>
        {{-- A link in the menu was just clicked: open this page with the menu still expanded, before it paints. --}}
        <script>try { if (sessionStorage.getItem('sies.sidebar.hold') === '1') { sessionStorage.removeItem('sies.sidebar.hold'); document.documentElement.classList.add('sidebar-hold'); } } catch (e) {}</script>
    @endif
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
@if ($embedded)
    <body data-embedded>
        <main class="embed-content" id="main-content">
            {{ $slot }}
        </main>
        @stack('modals')
        <x-confirm-modal />
        <x-toasts />
        @stack('scripts')
    </body>
@else
    <body>
        <a href="#main-content" class="skip-link visually-hidden-focusable">Skip to content</a>
        <div class="app-shell">
            <x-sidebar />
            <div class="app-main">
                <x-topbar />
                <main class="app-content" id="main-content" tabindex="-1">
                    @if ($attributes->get('title'))
                        <x-page-header :title="$attributes->get('title')" :subtitle="$attributes->get('subtitle')"
                            :back="$attributes->get('back')" :back-label="$attributes->get('back-label', 'Back')"
                            :centered="(bool) $attributes->get('centered', false)" :actions="$actions ?? null" />
                    @endif
                    {{ $slot }}
                </main>
            </div>
        </div>
        {{-- Modals of content inside tabs and cards, kept outside them so they can always open. --}}
        @stack('modals')
        <x-logout-modal />
        <x-confirm-modal />
        <x-session-timeout-modal />
        <x-page-dialog />
        {{-- Back to the top: appears once you have scrolled down a long page. --}}
        <button type="button" class="back-to-top" data-back-to-top aria-label="Back to the top" title="Back to the top" hidden>
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5"/><path d="M5 12l7-7 7 7"/></svg>
        </button>
        <x-toasts />
        @stack('scripts')
    </body>
@endif
</html>
