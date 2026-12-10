@php
    // The sign-in page must always load, even before the database is migrated.
    $registrar = \App\Support\RegistrarContact::details();   // never throws: this page must load before the database is ready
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
    <link rel="icon" href="{{ asset('brand/sies-mark.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('brand/sies-mark-160.png') }}">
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
                    <x-logo-mark :size="40" />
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
                    <a href="#" class="fw-semibold" data-bs-toggle="modal" data-bs-target="#registrarModal">Ask the registrar's office.</a>
                </div>
                Authorized users only. Sign-ins and changes are recorded. Personal data is handled under the Data Privacy Act of 2012 (RA 10173): <a href="{{ route('privacy') }}" data-bs-toggle="modal" data-bs-target="#privacyModal">read the privacy notice</a>.</div>
        </section>
    </div>

    {{-- How to reach the registrar's office (System Settings → School), opened from "Ask the registrar's office." --}}
    <div class="modal fade compact-modal contact-modal" id="registrarModal" tabindex="-1" aria-labelledby="registrarTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title h5 fw-bold" id="registrarTitle">Registrar's office</h2>
                        <p class="contact-intro">For sign-in problems, password resets, and questions about your records or enrollment.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    @php
                        $registrarRows = array_filter([
                            ['mail', 'Email', $registrar['email'], $registrar['email'] !== '' ? 'mailto:' . $registrar['email'] : null],
                            ['phone', 'Phone', $registrar['phone'], $registrar['phone'] !== '' ? \App\Support\RegistrarContact::telHref($registrar['phone']) : null],
                            ['map-pin', 'Office', $registrar['office'], null],
                            ['clock', 'Office hours', $registrar['hours'], null],
                        ], fn ($row) => $row[2] !== '');
                    @endphp
                    @if ($registrarRows)
                        <ul class="contact-list">
                            @foreach ($registrarRows as [$icon, $label, $value, $href])
                                <li>
                                    <span class="contact-icon"><x-icon :name="$icon" :size="18" /></span>
                                    <span>
                                        <span class="contact-label">{{ $label }}</span>
                                        @if ($href)<a href="{{ $href }}" class="contact-value">{{ $value }}</a>@else<span class="contact-value">{{ $value }}</span>@endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <div class="contact-empty">
                            <x-icon name="map-pin" :size="18" />
                            <span>Please visit the registrar's office in person during school hours. The school has not listed an email or phone number here yet.</span>
                        </div>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-navy px-4" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- The privacy notice in a window, so the sign-in form stays where it is. (The link still works as a page without JavaScript.) --}}
    <div class="modal fade compact-modal" id="privacyModal" tabindex="-1" aria-labelledby="privacyTitle" aria-hidden="true">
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
