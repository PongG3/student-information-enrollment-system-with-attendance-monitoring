{{-- Error pages in the portal's look (the sign-in card). Kept free of database calls so they still show
     when the database is the thing that failed. Each page sets: code, title, message, and optional hint. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <link rel="icon" href="{{ asset('brand/sies-mark.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('brand/sies-mark-160.png') }}">
    <title>@yield('title') · SIES Campus Portal</title>
    @vite(['resources/scss/app.scss'])
</head>
<body>
    <div class="auth-shell">
        <section class="auth-panel error-panel">
            <div class="d-flex align-items-center gap-2">
                <x-logo-mark :size="40" />
                <div class="fw-bold">SIES Campus Portal</div>
            </div>
            <div>
                <div class="error-code">Error @yield('code')</div>
                <h1 class="h3 fw-bold mb-2">@yield('title')</h1>
                <p class="text-secondary mb-0">@yield('message')</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @section('actions')
                    <a href="{{ url('/dashboard') }}" class="btn btn-navy">Go to my dashboard</a>
                    <a href="javascript:history.back()" class="btn btn-outline-secondary">Go back</a>
                @show
            </div>
            <div class="small text-secondary border-top pt-3">
                @hasSection('hint')@yield('hint')@else If this keeps happening, tell the registrar's office what you were doing and the error number above.@endif
            </div>
        </section>
    </div>
</body>
</html>
