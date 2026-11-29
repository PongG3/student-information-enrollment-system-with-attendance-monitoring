@php
    // The sign-in page must always load, even before the database is migrated.
    try {
        $contact = trim((string) \App\Models\Setting::get('registrar_contact', ''));
    } catch (\Throwable $e) {
        $contact = '';
    }
    $school = \App\Support\SchoolBranding::name();
    $showSchool = \App\Support\SchoolBranding::hasRealName();
    try {
        $logo = \App\Support\SchoolBranding::logoUrl();
    } catch (\Throwable $e) {
        $logo = null;
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $attributes->get('title', 'Sign in') }} · SIES Campus Portal</title>
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
    <style>
        /* Sign-in pages only: easier to read on weak screens and projectors. */
        .auth-form .form-control { border-color: #9fb0c8; }
        .auth-form .form-control::placeholder { color: #5f6f86; opacity: 1; }
        .auth-form .form-control:focus { border-color: #174c78; box-shadow: 0 0 0 0.2rem rgba(23, 76, 120, 0.2); }
        .auth-form .btn-outline-secondary { border-color: #9fb0c8; color: #3c4d66; }
        .school-logo { height: 40px; width: auto; max-width: 120px; object-fit: contain; border-radius: 0.4rem; }
    </style>
</head>
<body>
    <div class="auth-shell">
        {{-- One centred card: the portal's name, the form, and the privacy line. --}}
        <section class="auth-panel">
            <div class="d-flex align-items-center gap-2">
                @if ($logo)
                    <img src="{{ $logo }}" alt="" class="school-logo">
                @else
                    <div class="brand-mark" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M2 5.5C4.5 4 8 4 12 6c4-2 7.5-2 10-.5V19c-2.5-1.5-6-1.5-10 .5-4-2-7.5-2-10-.5z"/>
                            <path d="M12 6v13.5"/>
                        </svg>
                    </div>
                @endif
                <div>
                    <div class="fw-bold">SIES Campus Portal</div>
                    @if ($showSchool)<div class="small text-secondary">{{ $school }}</div>@endif
                </div>
            </div>
            <div class="auth-form">
                {{ $slot }}
            </div>
            <div class="small text-secondary border-top pt-3">
                <div class="mb-2">
                    Need help?
                    @if ($contact === '')
                        <span class="fw-semibold" style="color: #0d2a52">Ask the registrar's office.</span>
                    @elseif (filter_var($contact, FILTER_VALIDATE_EMAIL))
                        <a class="fw-semibold" href="mailto:{{ $contact }}">Contact the registrar</a>.
                    @else
                        <span class="fw-semibold" style="color: #0d2a52">Contact the registrar: {{ $contact }}</span>
                    @endif
                </div>
                Authorized users only. Sign-ins and changes are recorded. Personal data is handled under the Data Privacy Act of 2012 (RA 10173): <a href="{{ route('privacy') }}" data-bs-toggle="modal" data-bs-target="#privacyModal">read the privacy notice</a>.</div>
        </section>
    </div>

    {{-- The privacy notice in a window, so the sign-in form stays where it is. (The link still works as a page without JavaScript.) --}}
    <div class="modal fade" id="privacyModal" tabindex="-1" aria-labelledby="privacyTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title h5 fw-bold" id="privacyTitle">Privacy notice</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body privacy-modal-body">
                    @include('privacy._notice')
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-navy px-4" data-bs-dismiss="modal">Got it</button>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
