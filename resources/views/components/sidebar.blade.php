@php
    $role = auth()->user()->role;
    $workspace = config('sidebar.' . $role);
    $badges = \App\Services\MenuBadges::for(auth()->user());

    // Items by category, in menu order. Each category opens and closes (a dropdown); the one holding the page
    // you are on starts open. A category with a single item (Overview: Dashboard) is always open.
    $groups = collect($workspace['items'])->map(function ($item) use ($badges) {
        $item['isActive'] = request()->routeIs(...(array) $item['active']);
        $item['count'] = isset($item['badge']) ? ($badges[$item['badge']] ?? 0) : 0;

        return $item;
    })->groupBy(fn ($item) => $item['group'] ?? '');

    // One icon per category, shown beside its name.
    $groupIcons = [
        'Overview' => 'dashboard', 'People' => 'students', 'Academics' => 'graduation', 'Teaching' => 'presentation',
        'Attendance' => 'clock', 'Finance' => 'wallet', 'Records' => 'archive', 'System' => 'sliders', 'Me' => 'user',
    ];
@endphp
{{-- A slim icon strip that opens over the page when the pointer or keyboard focus is on it. --}}
<aside class="sidebar" id="sidebar" aria-label="Main menu">
    <div class="sidebar-panel">
        <div class="sidebar-top">
            <x-brand />
            <button type="button" class="sidebar-pin" id="sidebarPin" aria-pressed="false" aria-label="Keep the menu open" title="Keep the menu open">
                <x-icon name="pin" :size="16" />
            </button>
        </div>
        <nav class="sidebar-nav" aria-label="{{ $workspace['workspace'] }}">
            @foreach ($groups as $name => $items)
                @php
                    $key = \Illuminate\Support\Str::slug($name ?: 'menu');
                    $holdsPage = $items->contains('isActive', true);
                    $collapsible = $name !== '';   // one-item categories open and close too, like the rest
                    $waiting = $items->sum('count');
                @endphp
                @if ($collapsible)
                    <button type="button" class="sidebar-group is-toggle" data-group-toggle="{{ $key }}" data-holds-page="{{ $holdsPage ? 1 : 0 }}"
                            aria-expanded="{{ $holdsPage ? 'true' : 'false' }}" aria-controls="navGroup-{{ $key }}">
                        <span class="group-icon" aria-hidden="true"><x-icon :name="$groupIcons[$name] ?? 'layers'" :size="15" /></span>
                        <span class="sidebar-group-name">{{ $name }}</span>
                        @if ($waiting > 0)
                            <span class="group-badge" title="{{ $waiting }} waiting"><span class="visually-hidden">{{ $waiting }} waiting</span><span aria-hidden="true">{{ $waiting > 99 ? '99+' : $waiting }}</span></span>
                        @endif
                        <span class="group-chevron" aria-hidden="true"><x-icon name="chevron" :size="14" /></span>
                    </button>
                @elseif ($name !== '')
                    <div class="sidebar-group"><span class="group-icon" aria-hidden="true"><x-icon :name="$groupIcons[$name] ?? 'layers'" :size="15" /></span>{{ $name }}</div>
                @endif
                <div @class(['sidebar-group-items', 'is-open' => ! $collapsible || $holdsPage]) id="navGroup-{{ $key }}">
                    <div class="sidebar-group-inner">
                        @foreach ($items as $item)
                            <a href="{{ route($item['route']) }}" class="nav-link {{ $item['isActive'] ? 'active' : '' }}"
                               title="{{ $item['label'] }}" @if ($item['isActive']) aria-current="page" @endif>
                                <x-icon :name="$item['icon'] ?? 'dashboard'" />
                                <span class="nav-text">{{ $item['label'] }}</span>
                                @if ($item['count'] > 0)
                                    <span class="nav-badge" title="{{ $item['count'] }} waiting"><span class="visually-hidden">{{ $item['count'] }} waiting</span><span aria-hidden="true">{{ $item['count'] > 99 ? '99+' : $item['count'] }}</span></span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>
        <div class="sidebar-foot">
            <button type="button" class="nav-link" title="Logout" data-bs-toggle="modal" data-bs-target="#logoutModal">
                <x-icon name="logout" />
                <span class="nav-text">Logout</span>
            </button>
        </div>
    </div>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
