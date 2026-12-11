<x-app-layout :title="$isStaff ? 'Attendance Monitoring' : 'Attendance'">
    @php
        $query = array_filter(['term' => $term?->id, 'class_offering' => $classId]);
        $percentFormat = fn ($value) => \App\Support\Num::percent($value);
        $totalMarked = array_sum($counts);
        $oneDay = $from->isSameDay($to);
        // Export: the reports already make PDF and Excel; open them with this page's filters.
        $reportQuery = $query + ['from' => $from->toDateString(), 'to' => $to->toDateString()];
        $dailyQuery = $query + ['date' => $from->toDateString()];
        // Nothing today? Offer the next wider range instead of a dead end.
        $wider = match ($range) { 'today' => ['week', 'Show this week'], 'week' => ['month', 'Show this month'], default => null };
    @endphp

    <x-slot:actions>
        {{-- Refreshed by the live filter: the export links follow the chosen class and dates. --}}
        @php
            $exportSections = [[
                'title' => 'Class summary · ' . ($oneDay ? $from->format('M j') : $from->format('M j') . '–' . $to->format('M j')),
                'pdf' => route('reports.pdf', ['class-summary'] + $reportQuery),
                'excel' => route('reports.excel', ['class-summary'] + $reportQuery),
                'print' => route('reports.print', ['class-summary'] + $reportQuery),
            ]];
            if ($oneDay) {
                $exportSections[] = [
                    'title' => 'Daily report · every student, ' . $from->format('M j'),
                    'pdf' => route('reports.pdf', ['attendance-daily'] + $dailyQuery),
                    'excel' => route('reports.excel', ['attendance-daily'] + $dailyQuery),
                    'print' => route('reports.print', ['attendance-daily'] + $dailyQuery),
                ];
            }
        @endphp
        <x-export-menu data-live-region="export" :sections="$exportSections" />
    </x-slot:actions>


    {{-- Two columns, like the dashboard: the filters, numbers and sheets on the left; what to record today and
         frequent absences on the right. Narrow screens stack them. --}}
    <div class="row g-3 align-items-start">
        <div class="col-xl-8 d-flex flex-column gap-3">
            <div class="card-sies p-3">
                {{-- Live: class and dates update the page in place; the term reloads it (its class list changes). Quick ranges are links. --}}
                <form method="GET" action="{{ route('attendance.index') }}" class="filter-bar" role="search" aria-label="Filter attendance" data-live-filter>
                    <select name="term" class="form-select" aria-label="Term" data-live-keep data-live-reload>
                        @foreach ($terms as $option)
                            <option value="{{ $option->id }}" @selected($term && $term->id === $option->id)>
                                {{ $option->name }} · {{ $option->academicYear->name }}{{ $option->is_current ? ' (current)' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @if ($calendar)
                        <input type="hidden" name="month" value="{{ $calendar['month']->format('Y-m') }}">
                    @endif
                    @if (in_array($range, ['today', 'week', 'month'], true))
                        {{-- Keeps the quick range when the term or class changes; editing a date drops it (custom dates). --}}
                        <input type="hidden" name="range" value="{{ $range }}" data-quick-range>
                    @endif
                    <select name="class_offering" class="form-select" aria-label="Class">
                        <option value="">All classes</option>
                        @foreach ($classes as $class)
                            <option value="{{ $class->id }}" @selected($classId === $class->id)>{{ $class->class_code }} · {{ $class->subject->code }}</option>
                        @endforeach
                    </select>
                    @unless ($calendar)
                    <label class="date-field">
                        <span>From</span>
                        <input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control" aria-label="From date" oninput="this.form.querySelector('[data-quick-range]')?.remove()">
                    </label>
                    <label class="date-field">
                        <span>To</span>
                        <input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control" aria-label="To date" oninput="this.form.querySelector('[data-quick-range]')?.remove()">
                    </label>
                    <div class="d-flex align-items-center gap-2 small" data-live-region="range">
                        <div class="segmented" role="group" aria-label="Quick range">
                            @foreach (['today' => 'Today', 'week' => 'This week', 'month' => 'This month'] as $key => $label)
                                <a @class(['segmented-item', 'is-active' => $range === $key]) href="{{ route('attendance.index', $query + ['range' => $key]) }}" @if ($range === $key) aria-current="true" @endif>{{ $label }}</a>
                            @endforeach
                        </div>
                        @unless (in_array($range, ['today', 'week', 'month'], true))
                            <span class="badge rounded-pill text-bg-light border">Custom dates</span>
                        @endunless
                    </div>
                    @endunless
                    <noscript><button class="btn btn-outline-secondary btn-sm-sies">Apply</button></noscript>
                </form>
            </div>

            {{-- Follows the filters and is refreshed in place by the live filter. --}}
            <div class="live-results d-flex flex-column gap-3" data-live-region="body">
                <div class="row g-2">
                    {{-- Each status has its colour (same as the sheet): green present, red absent, amber late, blue excused. --}}
                    @foreach ([
                        ['Students marked', $totalMarked, '', 'navy'],
                        ['Present', $counts['present'], $totalMarked ? $percentFormat($counts['present'] / $totalMarked * 100) . ' of records' : '', 'present'],
                        ['Absent', $counts['absent'], $totalMarked ? $percentFormat($counts['absent'] / $totalMarked * 100) . ' of records' : '', 'absent'],
                        ['Late', $counts['late'], $totalMarked ? $percentFormat($counts['late'] / $totalMarked * 100) . ' of records' : '', 'late'],
                        ['Excused', $counts['excused'], $totalMarked ? $percentFormat($counts['excused'] / $totalMarked * 100) . ' of records' : '', 'excused'],
                        ['Attendance rate (%)', $percentFormat($percentage), '', 'teal'],
                    ] as [$label, $value, $note, $tone])
                        <div class="col-6 col-md-4 col-xl-2">
                            <div class="stat-card stat-tone stat-tone-{{ $tone }}">
                                <div class="stat-label">@unless (in_array($tone, ['navy', 'teal'], true))<span class="stat-dot" aria-hidden="true"></span>@endunless{{ $label }}</div>
                                <div class="stat-value">{{ $value }}</div>
                                @if ($note)<div class="stat-note">{{ $note }}</div>@endif
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($calendar)
                    @php
                        $month = $calendar['month'];
                        $chipLabels = ['recorded' => 'Recorded', 'missing' => 'Not recorded', 'today' => 'Today', 'upcoming' => 'Coming up', 'noclass' => 'No class'];
                        $monthUrl = fn ($m) => route('attendance.index', $query + ['month' => $m]);
                    @endphp
                    <div class="card-sies">
                        <div class="card-header-sies flex-wrap gap-2">
                            <div class="cal-nav">
                                @if ($calendar['prev'])
                                    <a href="{{ $monthUrl($calendar['prev']) }}" class="btn btn-outline-secondary btn-sm-sies" aria-label="Previous month">‹</a>
                                @else
                                    <span class="btn btn-outline-secondary btn-sm-sies disabled" aria-hidden="true">‹</span>
                                @endif
                                <h2 class="h6 fw-bold mb-0 cal-month">{{ $month->format('F Y') }}</h2>
                                @if ($calendar['next'])
                                    <a href="{{ $monthUrl($calendar['next']) }}" class="btn btn-outline-secondary btn-sm-sies" aria-label="Next month">›</a>
                                @else
                                    <span class="btn btn-outline-secondary btn-sm-sies disabled" aria-hidden="true">›</span>
                                @endif
                                @if ($calendar['thisMonth'])
                                    <a href="{{ $monthUrl($calendar['thisMonth']) }}" class="btn btn-link btn-sm p-0 ms-1">Today</a>
                                @endif
                            </div>
                            <div class="cal-legend small text-secondary">
                                @foreach (['recorded', 'missing', 'today', 'noclass'] as $key)
                                    <span><i class="cal-dot tcal-{{ $key }}"></i>{{ $chipLabels[$key] }}</span>
                                @endforeach
                            </div>
                        </div>

                        {{-- Month grid: each class meeting is a chip; open it to see or take that day's sheet. --}}
                        <div class="cal-grid att-cal tcal-grid d-none d-md-grid" role="table" aria-label="Attendance, {{ $month->format('F Y') }}">
                            @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                                <div class="cal-head" role="columnheader">{{ $weekday }}</div>
                            @endforeach
                            @foreach ($calendar['weeks'] as $week)
                                @foreach ($week as $day)
                                    <div @class(['cal-day', 'is-out' => ! $day['inMonth'], 'is-today' => $day['date']->isToday(), 'is-off' => $day['off']]) role="cell" @if ($day['off']) title="No classes: {{ $day['off'] }}" @endif>
                                        <div class="cal-date">{{ $day['date']->day }}</div>
                                        @foreach ($day['entries'] as $entry)
                                            @php $tip = $entry['code'] . ' · ' . $entry['classCode'] . ': ' . $chipLabels[$entry['status']] . ($entry['count'] ? ' · ' . $entry['count'] . ' attended' : '') . ($entry['reason'] ? ' (' . $entry['reason'] . ')' : '') . ($entry['locked'] ? ' · only an administrator can record it now' : ''); @endphp
                                            @if ($entry['url'])
                                                <a href="{{ $entry['url'] }}" class="cal-chip tcal-{{ $entry['status'] }}" title="{{ $tip }}">
                                                    {{ $entry['code'] }}@if ($entry['count'])<span class="tcal-count">{{ $entry['count'] }}</span>@endif<span class="visually-hidden">: {{ $chipLabels[$entry['status']] }}</span>
                                                </a>
                                            @else
                                                <span class="cal-chip tcal-{{ $entry['status'] }}" title="{{ $tip }}">{{ $entry['code'] }}</span>
                                            @endif
                                        @endforeach
                                    </div>
                                @endforeach
                            @endforeach
                        </div>

                        {{-- Phones: only the days with a class. --}}
                        <div class="d-md-none">
                            @forelse ($calendar['agenda'] as $day)
                                <div @class(['cal-agenda-day', 'is-today' => $day['date']->isToday()])>
                                    <div class="cal-agenda-date"><strong>{{ $day['date']->format('j') }}</strong><span>{{ $day['date']->format('D') }}</span></div>
                                    <div class="min-w-0 flex-grow-1">
                                        @foreach ($day['entries'] as $entry)
                                            @if ($entry['url'])
                                                <a href="{{ $entry['url'] }}" class="cal-chip tcal-{{ $entry['status'] }}">{{ $entry['code'] }} · {{ $entry['count'] ? $entry['count'] . ' attended' : $chipLabels[$entry['status']] }}</a>
                                            @else
                                                <span class="cal-chip tcal-{{ $entry['status'] }}">{{ $entry['code'] }} · {{ $chipLabels[$entry['status']] }}</span>
                                            @endif
                                        @endforeach
                                    </div>
                                </div>
                            @empty
                                <x-empty-state icon="calendar" message="No classes this month." />
                            @endforelse
                        </div>
                    </div>
                @else
                <div class="card-sies">
                    <div class="card-header-sies"><h2 class="h6 fw-bold mb-0">Attendance sheets</h2></div>
                    @if ($sessions->isEmpty())
                        <x-empty-state icon="calendar" :message="$range === 'today' ? 'No attendance sheets yet today.' : 'No attendance sheets were recorded in this period.'">
                            @if ($wider)
                                <a href="{{ route('attendance.index', $query + ['range' => $wider[0]]) }}" class="btn btn-outline-secondary btn-sm-sies">{{ $wider[1] }}</a>
                            @endif
                            @if (auth()->user()->role !== 'registrar')
                                <a href="{{ route('dashboard') }}" class="btn btn-navy btn-sm-sies">Today's classes</a>
                            @endif
                        </x-empty-state>
                    @else
                        <div class="table-responsive" data-fit-viewport>
                            <table class="table table-sies table-hover align-middle mb-0">
                                <thead><tr><th scope="col">Date</th><th scope="col">Class</th><th scope="col">Teacher</th><th scope="col" class="text-center">Present</th><th scope="col" class="text-center">Late</th><th scope="col" class="text-center">Absent</th><th scope="col" class="text-center">Excused</th><th scope="col" class="text-end"></th></tr></thead>
                                <tbody>
                                    @foreach ($sessions as $session)
                                        <tr>
                                            <td class="text-nowrap fw-semibold">{{ $session->session_date->format('D, M j') }}</td>
                                            <td class="text-nowrap">{{ $session->classOffering->subject->code }} <span class="text-secondary small">· {{ $session->classOffering->class_code }}</span></td>
                                            <td class="small text-nowrap">{{ $session->classOffering->teacher->name }}</td>
                                            @if ($session->isNoClass())
                                                {{-- Marked "No class" by the teacher: no counts to show. --}}
                                                <td colspan="4" class="text-center"><x-status-badge value="inactive" label="No class" /> <span class="small text-secondary">{{ $session->no_class_reason }}</span></td>
                                            @else
                                                <td class="text-center">{{ $session->present_count }}</td>
                                                <td class="text-center">{{ $session->late_count }}</td>
                                                <td class="text-center">{{ $session->absent_count }}</td>
                                                <td class="text-center">{{ $session->excused_count }}</td>
                                            @endif
                                            <td class="text-end"><a href="{{ route('attendance.sheet', ['class_offering' => $session->class_offering_id, 'date' => $session->session_date->toDateString()]) }}" class="btn btn-outline-secondary btn-sm-sies">Open</a></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <x-table-footer :items="$sessions" noun="sheet" />
                    @endif
                </div>
                @endif
            </div>
        </div>

        <div class="col-xl-4 d-flex flex-column gap-3">
            @if ($take)
                {{-- Teachers: where attendance is taken. Today's classes first, then the oldest meetings still missing a sheet. --}}
                <div class="card-sies">
                    <div class="card-header-sies">
                        <h2 class="h6 fw-bold mb-0">Take attendance · today</h2>
                        <span class="small text-secondary">{{ today()->format('D, M j') }}</span>
                    </div>
                    @if ($take['today']['classes']->isEmpty())
                        <x-empty-state icon="calendar" :message="$take['today']['note'] ?? 'No classes meet today.'">
                            <a href="{{ route('teacher.classes') }}" class="btn btn-outline-secondary btn-sm-sies">Classes</a>
                        </x-empty-state>
                    @else
                        <ul class="list-group list-group-flush attendance-take-list">
                            @foreach ($take['today']['classes']->sortBy(fn ($row) => $row['recorded'] ? 1 : 0)->values() as $row)
                                <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                                    <div class="min-w-0">
                                        <div><span class="fw-semibold">{{ $row['class']->subject->code }}</span> <span class="small text-secondary">· {{ $row['class']->class_code }}</span></div>
                                        <div class="small text-secondary text-truncate">{{ $row['class']->scheduleSummary() }}</div>
                                    </div>
                                    <div class="text-nowrap">
                                        @if ($row['recorded'])
                                            <x-status-badge :value="($row['no_class'] ?? false) ? 'inactive' : 'verified'" :label="($row['no_class'] ?? false) ? 'No class' : 'Recorded'" />
                                            <a href="{{ route('attendance.sheet', ['class_offering' => $row['class']->id, 'date' => today()->toDateString()]) }}" class="btn btn-outline-secondary btn-sm-sies ms-1">Open</a>
                                        @else
                                            <a href="{{ route('attendance.sheet', ['class_offering' => $row['class']->id, 'date' => today()->toDateString()]) }}" class="btn btn-navy btn-sm-sies">Take attendance</a>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                @if ($take['missed']->isNotEmpty() || $take['locked'] > 0)
                    <div class="card-sies">
                        <div class="card-header-sies"><h2 class="h6 fw-bold mb-0">Still to record</h2></div>
                        @if ($take['missed']->isEmpty())
                            <x-empty-state icon="check" tone="good" message="Nothing you can still record is missing." />
                        @else
                            <ul class="list-group list-group-flush attendance-take-list">
                                @foreach ($take['missed'] as $row)
                                    <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                                        <div class="small"><span class="fw-semibold">{{ $row['class']->subject->code }}</span> · {{ $row['date']->format('D, M j') }}</div>
                                        <a href="{{ route('attendance.sheet', ['class_offering' => $row['class']->id, 'date' => $row['date']->toDateString()]) }}" class="btn btn-outline-secondary btn-sm-sies">Record</a>
                                    </li>
                                @endforeach
                            </ul>
                            @if ($take['missedMore'] > 0)
                                <div class="px-3 pt-2 small text-secondary">and {{ $take['missedMore'] }} more</div>
                            @endif
                        @endif
                        @if ($take['locked'] > 0)
                            <div class="px-3 py-2 small text-secondary border-top">
                                {{ $take['locked'] }} older {{ \Illuminate\Support\Str::plural('meeting', $take['locked']) }} (more than {{ $take['window'] }} days ago) can only be recorded by an administrator.
                            </div>
                        @endif
                    </div>
                @endif
            @endif

            {{-- Follows the term and class filter; refreshed by the live filter. --}}
            <div class="card-sies" data-live-region="flagged">
                <div class="card-header-sies">
                    <h2 class="h6 fw-bold mb-0">Frequent absences</h2>
                    <span class="text-secondary small">over {{ $threshold }}% this term</span>
                </div>
                @if ($flagged->isEmpty())
                    <x-empty-state icon="check" tone="good" message="Good news: no student is over the absence limit." />
                @else
                    <ul class="list-group list-group-flush">
                        @foreach ($flagged as $row)
                            <li class="list-group-item">
                                <div class="fw-semibold small">{{ $row['student']->full_name }}</div>
                                <div class="text-secondary small">{{ $row['student']->student_number }} · {{ $row['class']->class_code }} ({{ $row['class']->subject->code }})</div>
                                <div class="small mt-1">
                                    <span class="badge text-bg-danger">{{ $percentFormat($row['absence_rate']) }} absent</span>
                                    <span class="text-secondary">{{ $row['counts']['absent'] }} absent · {{ $row['counts']['late'] }} late · attendance {{ $percentFormat($row['percentage']) }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
