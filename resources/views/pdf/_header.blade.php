{{-- The header of every SIES Campus Portal PDF: the school's logo (or the portal's book mark), "SIES / CAMPUS
     PORTAL" with the school's name and address (System Settings), and on the right the kind of document as a navy
     pill, its title and a line under it. Needs: $kind, $docTitle; optional: $docSub. --}}
@php
    $pdfLogo = \App\Support\SchoolBranding::logoDataUri();
    $pdfSchool = \App\Support\SchoolBranding::hasRealName() ? \App\Support\SchoolBranding::name() : null;
    $pdfAddress = \App\Support\SchoolBranding::address();
    $pdfContact = trim((string) \App\Models\Setting::get('registrar_contact', ''));
    $pdfLine = collect([$pdfSchool, $pdfAddress, $pdfContact])->filter()->implode(' · ');
    $pdfMark = 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="#102f55" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 5.5C4.5 4 8 4 12 6c4-2 7.5-2 10-.5V19c-2.5-1.5-6-1.5-10 .5-4-2-7.5-2-10-.5z"/><path d="M12 6v13.5"/></svg>');
@endphp
<table class="brand"><tr>
    @if ($pdfLogo)
        <td class="logo" style="width: 52px"><img src="{{ $pdfLogo }}" alt=""></td>
    @else
        <td style="width: 50px"><div class="mark"><img src="{{ $pdfMark }}" alt=""></div></td>
    @endif
    <td>
        <div class="portal">SIES</div>
        <div class="portal-sub">CAMPUS PORTAL</div>
        @if ($pdfLine)<div class="school-line">{{ $pdfLine }}</div>@endif
    </td>
    <td class="doc" style="width: 50%">
        <span class="pill pill-navy">{{ mb_strtoupper($kind) }}</span>
        <div class="title">{{ $docTitle }}</div>
        @if (! empty($docSub))<div class="term">{{ $docSub }}</div>@endif
    </td>
</tr></table>
<div class="accent"></div>
