@php
    $types = \App\Models\SchoolActivity::TYPES;
    $prev = $month->copy()->subMonth()->format('Y-m');
    $next = $month->copy()->addMonth()->format('Y-m');
    $isThisMonth = $month->isSameMonth(today());
    // Days of this month that have something on them, for the phone list.
    $agenda = collect($weeks)->flatten(1)->filter(fn ($d) => $d['inMonth']
        && ($d['activities']->isNotEmpty() || $d['terms']->isNotEmpty() || $d['classes']->isNotEmpty()));
@endphp
<x-app-layout title="Calendar of Activities"
    :subtitle="$canManage
        ? 'Planned school activities. Days marked No classes need no attendance sheet; sudden suspensions are marked by teachers on the attendance sheet.'
        : ($showsClasses ? 'School activities, holidays and your classes, month by month.' : 'School activities and holidays, month by month.')">
    @if ($canManage)
        <x-slot:actions>
            <button type="button" class="btn btn-navy" data-bs-toggle="modal" data-bs-target="#activityModal"><x-icon name="plus" :size="16" /> Add activity</button>
        </x-slot:actions>
    @endif

    {{-- Wide screens: the month and its list of activities side by side, so the whole month fits on screen. --}}
    <div class="row g-4">
    <div class="col-xl-8">
    <div class="card-sies">
        <div class="card-header-sies">
            <div class="cal-nav">
                <a href="{{ route('calendar.index', ['month' => $prev]) }}" class="btn btn-outline-secondary btn-sm-sies" aria-label="Previous month">‹</a>
                <h2 class="h6 fw-bold mb-0 cal-month">{{ $month->format('F Y') }}</h2>
                <a href="{{ route('calendar.index', ['month' => $next]) }}" class="btn btn-outline-secondary btn-sm-sies" aria-label="Next month">›</a>
                @unless ($isThisMonth)
                    <a href="{{ route('calendar.index') }}" class="btn btn-link btn-sm p-0 ms-1">Today</a>
                @endunless
            </div>
            <div class="cal-legend small text-secondary">
                @foreach ($types as $key => [$label])
                    <span><i class="cal-dot is-{{ $key }}"></i>{{ $label }}</span>
                @endforeach
                @if ($showsClasses)<span><i class="cal-dot is-class"></i>Your classes</span>@endif
                <span class="d-none d-md-inline-flex"><i class="cal-swatch"></i>No classes</span>
            </div>
        </div>

        {{-- Month grid (tablets and computers). --}}
        <div class="cal-grid d-none d-md-grid" role="table" aria-label="{{ $month->format('F Y') }}">
            @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                <div class="cal-head" role="columnheader">{{ $weekday }}</div>
            @endforeach
            @foreach ($weeks as $week)
                @foreach ($week as $day)
                    <div @class(['cal-day', 'is-out' => ! $day['inMonth'], 'is-today' => $day['date']->isToday(),
                                 'is-off' => $day['activities']->contains('no_classes', true)]) role="cell">
                        <div class="cal-date">{{ $day['date']->day }}</div>
                        @foreach ($day['activities'] as $activity)
                            <div class="cal-chip is-{{ $activity->type }}" title="{{ $activity->title }} · {{ $activity->dateRange() }}{{ $activity->no_classes ? ' · No classes' : '' }}">
                                {{ $activity->title }}@if ($activity->no_classes)<span class="cal-off">No classes</span>@endif
                            </div>
                        @endforeach
                        @foreach ($day['terms'] as $label)
                            <div class="cal-chip is-term" title="{{ $label }}">{{ $label }}</div>
                        @endforeach
                        @foreach ($day['classes']->take(3) as $item)
                            <div @class(['cal-chip', 'is-class', 'is-cancelled' => $item['no_class']])
                                 title="{{ $item['class']->subject->code }} · {{ \App\Services\ScheduleChecker::time($item['start']) }}{{ $item['no_class'] ? ' · No class: ' . $item['no_class'] : '' }}">
                                {{ \Carbon\Carbon::parse($item['start'])->format('g:i') }} {{ $item['class']->subject->code }}
                            </div>
                        @endforeach
                        @if ($day['classes']->count() > 3)
                            <div class="cal-more">+{{ $day['classes']->count() - 3 }} more</div>
                        @endif
                    </div>
                @endforeach
            @endforeach
        </div>

        {{-- Phones: only the days that have something on them. --}}
        <div class="d-md-none">
            @forelse ($agenda as $day)
                <div @class(['cal-agenda-day', 'is-today' => $day['date']->isToday()])>
                    <div class="cal-agenda-date">
                        <strong>{{ $day['date']->format('j') }}</strong><span>{{ $day['date']->format('D') }}</span>
                    </div>
                    <div class="min-w-0 flex-grow-1">
                        @foreach ($day['activities'] as $activity)
                            <div class="cal-chip is-{{ $activity->type }}">{{ $activity->title }}@if ($activity->no_classes)<span class="cal-off">No classes</span>@endif</div>
                        @endforeach
                        @foreach ($day['terms'] as $label)
                            <div class="cal-chip is-term">{{ $label }}</div>
                        @endforeach
                        @foreach ($day['classes'] as $item)
                            <div @class(['cal-chip', 'is-class', 'is-cancelled' => $item['no_class']])>
                                {{ \App\Services\ScheduleChecker::time($item['start']) }} {{ $item['class']->subject->code }}{{ $item['no_class'] ? ' · No class' : '' }}
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <x-empty-state icon="calendar" message="Nothing on the calendar this month." />
            @endforelse
        </div>
    </div>

    </div>

    {{-- The month's activities as a list (with Edit and Remove for the administrator and the registrar). --}}
    <div class="col-xl-4">
    <div class="card-sies">
        <div class="card-header-sies"><h2 class="h6 fw-bold mb-0">Activities in {{ $month->format('F Y') }}</h2></div>
        @if ($activities->isEmpty())
            <x-empty-state icon="flag" :message="'No activities in ' . $month->format('F Y') . '.'" />
        @else
            <ul class="list-unstyled mb-0 cal-list">
                        @foreach ($activities as $activity)
                            <li class="cal-list-item">
                                <div class="d-flex align-items-start justify-content-between gap-2">
                                    <div class="min-w-0">
                                        <div class="fw-semibold">{{ $activity->title }}</div>
                                        <div class="small text-secondary">{{ $activity->dateRange() }}</div>
                                    </div>
                                    <span class="cal-chip is-{{ $activity->type }} mb-0 flex-none">{{ $activity->typeLabel() }}</span>
                                </div>
                                <div class="d-flex align-items-center justify-content-between gap-2 mt-1">
                                    @if ($activity->no_classes)<x-status-badge value="rejected" label="No classes" />@else<span class="text-secondary small">Classes as usual</span>@endif
                                @if ($canManage)
                                    <span class="text-nowrap">
                                        <button type="button" class="btn btn-outline-secondary btn-sm-sies"
                                            data-bs-toggle="modal" data-bs-target="#activityModal"
                                            data-id="{{ $activity->id }}" data-action="{{ route('calendar.update', $activity) }}"
                                            data-values="{{ json_encode(['title' => $activity->title, 'type' => $activity->type, 'start_date' => $activity->start_date->toDateString(), 'end_date' => $activity->end_date->toDateString(), 'no_classes' => $activity->no_classes]) }}">Edit</button>
                                        <button type="button" class="btn btn-outline-danger btn-sm-sies"
                                            data-bs-toggle="modal" data-bs-target="#confirmModal"
                                            data-confirm-title="Remove this activity?"
                                            data-confirm-message="{{ $activity->title }} ({{ $activity->dateRange() }}) will be taken off the calendar.{{ $activity->no_classes ? ' Those days count as class days again.' : '' }}"
                                            data-confirm-action="{{ route('calendar.destroy', $activity) }}"
                                            data-confirm-method="DELETE" data-confirm-variant="danger" data-confirm-button="Remove">Remove</button>
                                    </span>
                                @endif
                                </div>
                            </li>
                        @endforeach
            </ul>
        @endif
    </div>
    </div>
    </div>

    @if ($canManage)
        <x-form-modal id="activityModal" add-title="Add activity" edit-title="Edit activity"
            :store-url="route('calendar.store')" :update-url="route('calendar.update', '__ID__')">
            <x-field name="title" label="Activity" required maxlength="150" placeholder="e.g. Foundation Day or Midterm Examinations" />
            <div class="mb-3">
                <label for="type" class="form-label fw-semibold small">Type <span class="text-danger">*</span></label>
                <select id="type" name="type" @class(['form-select', 'is-invalid' => $errors->has('type')]) data-activity-type>
                    @foreach ($types as $key => [$label])
                        <option value="{{ $key }}" @selected(old('type', 'event') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <div class="row g-3">
                <div class="col-sm-6"><x-field name="start_date" type="date" label="First day" required /></div>
                <div class="col-sm-6"><x-field name="end_date" type="date" label="Last day" help="Leave empty for one day." /></div>
            </div>
            <div class="form-check mt-1">
                <input class="form-check-input" type="checkbox" id="no_classes" name="no_classes" value="1" @checked(old('no_classes'))>
                <label class="form-check-label fw-semibold small" for="no_classes">No classes</label>
                <div class="form-text mt-0">No class meets on these days: no attendance sheet is expected and nobody is marked absent.</div>
            </div>
        </x-form-modal>

        @push('scripts')
            <script>
                // A new holiday usually means no classes: tick the box when Holiday is chosen while adding.
                document.addEventListener('change', (event) => {
                    if (!event.target.matches('[data-activity-type]')) return;
                    const form = event.target.form;
                    if (event.target.value === 'holiday' && !form.querySelector('input[name="_edit_id"]').value) {
                        form.querySelector('#no_classes').checked = true;
                    }
                });
            </script>
        @endpush
    @endif
</x-app-layout>
