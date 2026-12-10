{{-- One Export button for a page's documents: PDF, Excel and Print in one menu.
     One document:  <x-export-menu title="Report of grades" :pdf="$url" />
     Several:       <x-export-menu :sections="[['title' => ..., 'pdf' => ..., 'excel' => ..., 'print' => ...], ...]" />
     Print defaults to the PDF's own address with ?print=1 (the same document, printed from the browser; see PdfDocument).
     Pass 'print' => false to leave it out, or another address to use instead. --}}
@props(['sections' => null, 'title' => null, 'pdf' => null, 'excel' => null, 'print' => null, 'small' => false, 'label' => 'Export'])
@php
    $sections = collect($sections ?? [['title' => $title, 'pdf' => $pdf, 'excel' => $excel, 'print' => $print]])
        ->map(function (array $section) {
            $section += ['title' => null, 'pdf' => null, 'excel' => null, 'print' => null];
            if ($section['print'] === null && $section['pdf']) {
                $section['print'] = $section['pdf'] . (str_contains($section['pdf'], '?') ? '&' : '?') . 'print=1';
            }

            return $section;
        })
        ->filter(fn (array $section) => $section['pdf'] || $section['excel'] || $section['print'])
        ->values();
@endphp
@if ($sections->isNotEmpty())
    <div {{ $attributes->merge(['class' => 'dropdown']) }}>
        <button type="button" @class(['btn btn-outline-secondary dropdown-toggle', 'btn-sm-sies' => $small]) data-bs-toggle="dropdown" aria-expanded="false">
            <x-icon name="file" :size="$small ? 14 : 16" /> {{ $label }}
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
            @foreach ($sections as $section)
                @if (! $loop->first)<li><hr class="dropdown-divider"></li>@endif
                @if ($section['title'])<li><h3 class="dropdown-header">{{ $section['title'] }}</h3></li>@endif
                @if ($section['pdf'])<li><a class="dropdown-item" data-download href="{{ $section['pdf'] }}">PDF</a></li>@endif
                @if ($section['excel'])<li><a class="dropdown-item" data-download href="{{ $section['excel'] }}">Excel</a></li>@endif
                @if ($section['print'])<li><a class="dropdown-item" target="_blank" href="{{ $section['print'] }}">Print</a></li>@endif
            @endforeach
        </ul>
    </div>
@endif
