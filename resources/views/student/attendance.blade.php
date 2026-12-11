@use('App\Services\StudentPortalData', 'Portal')
<x-app-layout title="Attendance" subtitle="Your attendance for each class, as recorded by your teachers.">
    <div class="card-sies p-3 mb-4">
        <form method="GET" class="filter-bar">
            <select name="term" class="form-select" onchange="this.form.submit()" aria-label="Term">
                @foreach ($terms as $option)
                    <option value="{{ $option->id }}" @selected($term && $term->id === $option->id)>
                        {{ $option->name }} · {{ $option->academicYear->name }}{{ $option->is_current ? ' (current)' : '' }}
                    </option>
                @endforeach
            </select>
        </form>
    </div>

    @php $overall = $attendance['overall']; @endphp
    <div class="row g-3 mb-4">
        @foreach ([['Overall', Portal::percent($attendance['percentage']), 'teal'], ['Present', $overall['present'], 'present'], ['Late', $overall['late'], 'late'], ['Absent', $overall['absent'], 'absent'], ['Excused', $overall['excused'], 'excused']] as [$label, $value, $tone])
            <div class="col-6 col-md-4 col-xl">
                <div class="stat-card stat-tone stat-tone-{{ $tone }}"><div class="stat-label">@unless ($tone === 'teal')<span class="stat-dot" aria-hidden="true"></span>@endunless{{ $label }}</div><div class="stat-value">{{ $value }}</div></div>
            </div>
        @endforeach
    </div>

    @php
        $marks = ['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'excused' => 'Excused', 'noclass' => 'No class'];
        $rules = $attendance['rules'];
    @endphp
    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card-sies">
                @if (! $calendar)
                    <x-empty-state icon="calendar" message="This term has no dates set yet." />
                @else
                    @php $month = $calendar['month']; @endphp
                    <div class="card-header-sies flex-wrap gap-2">
                        <div class="cal-nav">
                            @if ($calendar['prev'])
                                <a href="{{ route('student.attendance', ['term' => $term->id, 'month' => $calendar['prev']]) }}" class="btn btn-outline-secondary btn-sm-sies" aria-label="Previous month">‹</a>
                            @else
                                <span class="btn btn-outline-secondary btn-sm-sies disabled" aria-hidden="true">‹</span>
                            @endif
                            <h2 class="h6 fw-bold mb-0 cal-month">{{ $month->format('F Y') }}</h2>
                            @if ($calendar['next'])
                                <a href="{{ route('student.attendance', ['term' => $term->id, 'month' => $calendar['next']]) }}" class="btn btn-outline-secondary btn-sm-sies" aria-label="Next month">›</a>
                            @else
                                <span class="btn btn-outline-secondary btn-sm-sies disabled" aria-hidden="true">›</span>
                            @endif
                            @if ($calendar['thisMonth'])
                                <a href="{{ route('student.attendance', ['term' => $term->id, 'month' => $calendar['thisMonth']]) }}" class="btn btn-link btn-sm p-0 ms-1">Today</a>
                            @endif
                        </div>
                        <div class="cal-legend small text-secondary">
                            @foreach ($marks as $key => $label)
                                <span><i class="cal-dot att-{{ $key }}"></i>{{ $label }}</span>
                            @endforeach
                        </div>
                    </div>

                    {{-- Month grid (tablets and computers). Each class that met that day, marked by its colour. --}}
                    <div class="cal-grid att-cal d-none d-md-grid" role="table" aria-label="Attendance, {{ $month->format('F Y') }}">
                        @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                            <div class="cal-head" role="columnheader">{{ $weekday }}</div>
                        @endforeach
                        @foreach ($calendar['weeks'] as $week)
                            @foreach ($week as $day)
                                <div @class(['cal-day', 'is-out' => ! $day['inMonth'], 'is-today' => $day['date']->isToday()]) role="cell">
                                    <div class="cal-date">{{ $day['date']->day }}</div>
                                    @foreach ($day['entries'] as $entry)
                                        <a href="{{ $entry['url'] }}" class="cal-chip att-{{ $entry['status'] }}"
                                           title="{{ $entry['code'] }} · {{ $entry['title'] }}: {{ $marks[$entry['status']] }}{{ $entry['reason'] ? ' (' . $entry['reason'] . ')' : '' }}">
                                            {{ $entry['code'] }}<span class="visually-hidden">: {{ $marks[$entry['status']] }}</span>
                                        </a>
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
                                        <a href="{{ $entry['url'] }}" class="cal-chip att-{{ $entry['status'] }}">{{ $entry['code'] }} · {{ $marks[$entry['status']] }}</a>
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            <x-empty-state icon="calendar" message="No attendance recorded this month." />
                        @endforelse
                    </div>
                @endif
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card-sies">
                <div class="card-header-sies"><h2 class="h6 fw-bold mb-0">By class</h2></div>
                @if ($attendance['rows']->isEmpty())
                    <x-empty-state icon="classes" message="You are not enrolled in any class this term." />
                @else
                    <ul class="list-unstyled mb-0">
                        @foreach ($attendance['rows'] as $row)
                            <li class="att-class">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div class="min-w-0">
                                        <a href="{{ route('student.attendance.show', $row['class']) }}" class="fw-semibold text-navy text-decoration-none">{{ $row['class']->subject->code }}</a>
                                        <div class="small text-secondary text-truncate">{{ $row['class']->subject->title }}</div>
                                    </div>
                                    <div class="text-end flex-none">
                                        <div class="fw-bold">{{ Portal::percent($row['percentage']) }}</div>
                                        @if ($row['flagged'])<span class="badge rounded-pill text-bg-danger">Frequent absence</span>@endif
                                    </div>
                                </div>
                                <div class="small text-secondary mt-1">
                                    {{ $row['meetings'] }} {{ \Illuminate\Support\Str::plural('meeting', $row['meetings']) }} ·
                                    {{ $row['counts']['present'] }} present · {{ $row['counts']['late'] }} late · {{ $row['counts']['absent'] }} absent · {{ $row['counts']['excused'] }} excused
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <div class="small text-secondary px-3 py-2 border-top">
                    {{ $rules['late'] ? 'Late counts as attended' : 'Late does not count as attended' }}.
                    Excused {{ $rules['excused'] === 'excluded' ? 'is left out' : 'counts as attended' }}.
                    Over {{ $rules['threshold'] }}% absent is flagged.
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
