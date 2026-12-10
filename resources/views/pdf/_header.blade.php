{{-- The header of every SIES Campus Portal PDF: the school's logo (or the SIES Campus Portal icon, public/brand), the
     school's name over "CAMPUS PORTAL" ("SIES" until a real name is set in System Settings), its address and registrar
     contact, and on the right the kind of document as a navy pill, its title and a line under it.
     Needs: $kind, $docTitle; optional: $docSub. --}}
@php
    $pdfLogo = \App\Support\SchoolBranding::logoDataUri();
    $pdfSchool = \App\Support\SchoolBranding::hasRealName() ? \App\Support\SchoolBranding::name() : null;
    $pdfAddress = \App\Support\SchoolBranding::address();
    $pdfContact = \App\Support\RegistrarContact::line();
    $pdfLine = collect([$pdfAddress, $pdfContact])->filter()->implode(' · ');
    $pdfMark = 'data:image/png;base64,' . base64_encode((string) @file_get_contents(public_path('brand/sies-mark-160.png')));
@endphp
<table class="brand"><tr>
    @if ($pdfLogo)
        <td class="logo" style="width: 52px"><img src="{{ $pdfLogo }}" alt=""></td>
    @else
        <td style="width: 50px"><img class="mark" src="{{ $pdfMark }}" alt=""></td>
    @endif
    <td>
        <div @class(['portal', 'portal-school' => $pdfSchool])>{{ $pdfSchool ?? 'SIES' }}</div>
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
