@props(['title', 'subtitle' => null, 'back' => null, 'backLabel' => 'Back', 'centered' => false, 'actions' => null])
{{-- No breadcrumb trail (it made the dashboard look like the parent of every page); the sidebar shows where you
     are. Pages opened from another page keep their "Back to ..." link. --}}
<div @class(['page-header', 'page-header-centered' => $centered])>
    @if ($back)
        {{-- Back goes to the page you came from (with its filters), or to the usual parent when there is none. --}}
        @php(['url' => $back, 'label' => $backLabel] = \App\Support\BackLink::resolve($back, $backLabel))
        <div class="page-crumbs">
            <a href="{{ $back }}" class="back-link"><span aria-hidden="true">←</span> {{ $backLabel }}</a>
        </div>
    @endif
    {{-- Title on the left, the page's main actions (Add, Export...) on the right. --}}
    <div class="page-heading">
        <div class="min-w-0">
            <h1 class="page-title">{{ $title }}</h1>
            @if ($subtitle)
                <p class="page-subtitle">{{ $subtitle }}</p>
            @endif
        </div>
        @if ($actions && trim($actions) !== '')
            <div class="page-actions">{{ $actions }}</div>
        @endif
    </div>
</div>
