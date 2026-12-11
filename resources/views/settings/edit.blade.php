@php
    use App\Services\AttendanceStats;
    use App\Support\SessionTimeout;

    // Starting point for the attendance preview (a sample student, 20 meetings).
    $sample = ['present' => 14, 'late' => 3, 'absent' => 2, 'excused' => 1];
    $rules = [
        'late' => old('late_counts_as_attended', $values['late_counts_as_attended']) === '1',
        'excused' => old('excused_in_percentage', $values['excused_in_percentage']),
        'threshold' => (int) old('absentee_threshold_percent', $values['absentee_threshold_percent']),
    ];
    $percentage = AttendanceStats::percentage($sample, $rules);
    $absence = AttendanceStats::absenceRate($sample, $rules);
    $flagged = AttendanceStats::isFlagged($sample, $rules);
    $window = (int) old('attendance_edit_window_days', $values['attendance_edit_window_days']);

    // Tabs keep each part on one screen. Field lists decide the red error dot and which tab opens after a failed save.
    $tabs = [
        'school' => ['School', 'book', ['school_name', 'school_address', 'registrar_email', 'registrar_phone', 'registrar_office', 'registrar_hours', 'dpo_name', 'dpo_email', 'logo', 'remove_logo']],
        'rules' => ['Enrollment & attendance', 'check', ['max_units_per_term', 'attendance_edit_window_days', 'absentee_threshold_percent', 'late_counts_as_attended', 'excused_in_percentage']],
        'security' => ['Sign-in security', 'key', [SessionTimeout::SETTING]],
    ];
    $tabHasErrors = fn (array $fields) => collect($fields)->contains(fn ($f) => $errors->has($f));
    $openTab = collect($tabs)->search(fn ($tab) => $tabHasErrors($tab[2])) ?: 'school';
@endphp
<x-app-layout title="System Settings" subtitle="Rules used across enrollment, attendance, reports and sign-in.">

    @if ($placeholderName)
        <div class="alert alert-warning d-flex gap-2 align-items-start py-2" role="alert">
            <x-icon name="alert" size="18" />
            <div><strong>Set the real school name.</strong> Reports and the sign-in page still say "{{ $values['school_name'] ?: 'School Name' }}".</div>
        </div>
    @endif

    <form method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data" novalidate
          id="settingsForm" data-settings-form>
        @csrf
        @method('PUT')

        <ul class="form-tabs" role="tablist" aria-label="Settings">
            @foreach ($tabs as $key => [$label, $icon, $fields])
                <li role="presentation">
                    <button type="button" role="tab" id="tab-{{ $key }}" data-bs-toggle="tab" data-bs-target="#pane-{{ $key }}"
                        aria-controls="pane-{{ $key }}" aria-selected="{{ $openTab === $key ? 'true' : 'false' }}"
                        @class(['form-tab', 'active' => $openTab === $key])>
                        <x-icon :name="$icon" :size="16" /> <span>{{ $label }}</span>
                        @if ($tabHasErrors($fields))<span class="form-tab-error" title="Has errors"><span class="visually-hidden">(has errors)</span></span>@endif
                    </button>
                </li>
            @endforeach
        </ul>

        {{-- One card holds the open tab and the Save bar at its foot. --}}
        <div class="card-sies settings-card">
        <div class="tab-content">
            {{-- School --}}
            <div @class(['tab-pane', 'fade', 'show active' => $openTab === 'school']) id="pane-school" role="tabpanel" aria-labelledby="tab-school" tabindex="0">
                <section class="form-pane settings-pane">
                    <div class="settings-layout">
                        <div class="setting-rows">
                            <h3 class="setting-group">School</h3>
                            <x-setting-row label="School name" for="school_name" required error="school_name">
                                <x-setting-input name="school_name" :value="$values['school_name']" width="wide" required maxlength="150" />
                            </x-setting-row>
                            <x-setting-row label="Address" for="school_address" error="school_address">
                                <x-setting-input name="school_address" :value="$values['school_address']" width="wide" maxlength="255" placeholder="e.g. 123 Rizal Street, Quezon City" />
                            </x-setting-row>

                            <h3 class="setting-group">Registrar's office</h3>
                            <x-setting-row label="Email" for="registrar_email" error="registrar_email">
                                <x-setting-input name="registrar_email" type="email" :value="$values['registrar_email']" width="wide" maxlength="150" placeholder="registrar@school.edu.ph" />
                            </x-setting-row>
                            <x-setting-row label="Phone" for="registrar_phone" error="registrar_phone">
                                <x-setting-input name="registrar_phone" :value="$values['registrar_phone']" width="wide" maxlength="60" placeholder="e.g. (046) 123 4567 / 0917 123 4567" />
                            </x-setting-row>
                            <x-setting-row label="Office location" for="registrar_office" error="registrar_office">
                                <x-setting-input name="registrar_office" :value="$values['registrar_office']" width="wide" maxlength="150" placeholder="e.g. Admin Building, Room 101" />
                            </x-setting-row>
                            <x-setting-row label="Office hours" for="registrar_hours" error="registrar_hours">
                                <x-setting-input name="registrar_hours" :value="$values['registrar_hours']" width="wide" maxlength="150" placeholder="e.g. Mon–Fri, 8:00 AM–5:00 PM" />
                            </x-setting-row>

                            <h3 class="setting-group">Data privacy</h3>
                            <x-setting-row label="Data Protection Officer" for="dpo_name" error="dpo_name">
                                <x-setting-input name="dpo_name" :value="$values['dpo_name']" width="wide" maxlength="120" help placeholder="Full name" />
                            </x-setting-row>
                            <x-setting-row label="DPO email" for="dpo_email" error="dpo_email">
                                <x-setting-input name="dpo_email" type="email" :value="$values['dpo_email']" width="wide" maxlength="150" help placeholder="dpo@school.edu.ph" />
                            </x-setting-row>
                        </div>

                        <aside class="settings-side">
                            <label class="setting-label d-block mb-2" for="logo">Logo <span class="fw-normal text-secondary">(optional)</span></label>
                            <div class="logo-box mb-2" data-logo-box>
                                <img src="{{ $logoUrl ?? '' }}" alt="Current school logo" data-logo-preview @if (! $logoUrl) hidden @endif>
                                <span class="small text-secondary text-center" data-logo-empty @if ($logoUrl) hidden @endif>No logo yet</span>
                            </div>
                            <input type="file" name="logo" id="logo" accept="image/png,image/jpeg"
                                   class="form-control form-control-sm @error('logo') is-invalid @enderror" data-logo-input aria-describedby="logo-help">
                            <div class="form-text" id="logo-help">PNG or JPG, up to 1 MB. A square image looks best.</div>
                            @error('logo')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            @if ($logoUrl)
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="checkbox" name="remove_logo" value="1" id="remove_logo" data-logo-remove>
                                    <label class="form-check-label small" for="remove_logo">Remove the logo</label>
                                </div>
                            @endif
                        </aside>
                    </div>
                </section>
            </div>

            {{-- Enrollment & attendance, with the live preview beside the rules --}}
            <div @class(['tab-pane', 'fade', 'show active' => $openTab === 'rules']) id="pane-rules" role="tabpanel" aria-labelledby="tab-rules" tabindex="0">
                <section class="form-pane settings-pane">
                    <div class="settings-layout">
                        <div class="setting-rows">
                            <x-setting-row label="Maximum load per term" for="max_units_per_term" required help="No student may hold more units in a term." error="max_units_per_term">
                                <x-setting-input name="max_units_per_term" type="number" :value="$values['max_units_per_term']" suffix="units" required min="1" max="40" help />
                            </x-setting-row>
                            <x-setting-row label="Teacher edit window" for="attendance_edit_window_days" required help="Older attendance sheets need an administrator." error="attendance_edit_window_days">
                                <x-setting-input name="attendance_edit_window_days" type="number" :value="$values['attendance_edit_window_days']" suffix="days" required min="0" max="60" data-setting="window" help />
                            </x-setting-row>
                            <x-setting-row label="Frequent-absence alert" for="absentee_threshold_percent" required help="Flagged after at least {{ AttendanceStats::MIN_MEETINGS_FOR_ALERT }} meetings." error="absentee_threshold_percent">
                                <x-setting-input name="absentee_threshold_percent" type="number" :value="$values['absentee_threshold_percent']" suffix="%" required min="1" max="100" data-setting="threshold" help />
                            </x-setting-row>
                            <x-setting-row label="Excused absences" for="excused_in_percentage" required help="How an excused absence affects the percentage." error="excused_in_percentage">
                                <select id="excused_in_percentage" name="excused_in_percentage" aria-describedby="excused_in_percentage-help"
                                        class="form-select setting-input is-medium @error('excused_in_percentage') is-invalid @enderror">
                                    @foreach (['excluded' => 'Leave out of the percentage', 'attended' => 'Count as attended'] as $optionValue => $optionLabel)
                                        <option value="{{ $optionValue }}" @selected((string) old('excused_in_percentage', $values['excused_in_percentage']) === $optionValue)>{{ $optionLabel }}</option>
                                    @endforeach
                                </select>
                            </x-setting-row>
                            <x-setting-row label="Late counts as attended" for="late_counts_as_attended" help="When off, a late arrival counts as an absence.">
                                @php($lateOn = session()->hasOldInput() ? (bool) old('late_counts_as_attended') : $values['late_counts_as_attended'] === '1')
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="late_counts_as_attended" name="late_counts_as_attended" value="1"
                                           aria-describedby="late_counts_as_attended-help" @checked($lateOn)>
                                </div>
                            </x-setting-row>
                        </div>

                        <aside class="settings-side">
                            <div class="settings-preview" data-attendance-preview data-min-meetings="{{ AttendanceStats::MIN_MEETINGS_FOR_ALERT }}">
                                <h2 class="section-title mb-2" title="A sample student. Change the numbers or the rules; nothing here is saved.">Attendance preview <span class="small text-secondary fw-normal">· sample student, not saved</span></h2>
                                <div class="preview-counts mb-2">
                                    @foreach (['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'excused' => 'Excused'] as $key => $label)
                                        <label class="preview-count">
                                            <span class="small text-secondary">{{ $label }}</span>
                                            <input type="number" min="0" max="99" value="{{ $sample[$key] }}" class="form-control form-control-sm"
                                                   data-count="{{ $key }}" form="previewOnly" aria-label="{{ $label }} meetings in the sample">
                                        </label>
                                    @endforeach
                                </div>
                                <div class="preview-result" aria-live="polite">
                                    <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2">
                                        <span><span class="preview-percentage" data-out="percentage">{{ $percentage === null ? '—' : number_format($percentage, 1) . '%' }}</span> <span class="small text-secondary">attendance</span></span>
                                        <span data-out="flag">
                                            @if ($flagged)<span class="badge text-bg-danger">Flagged for frequent absence</span>@else<span class="badge text-bg-success">Not flagged</span>@endif
                                        </span>
                                    </div>
                                    <div class="small text-secondary" data-out="formula"></div>
                                    <div class="small">Absence rate: <strong data-out="absence">{{ $absence === null ? '—' : number_format($absence, 1) . '%' }}</strong></div>
                                </div>
                                <ul class="settings-effects small mt-2 mb-0" aria-label="What this means today">
                                    <li><x-icon name="calendar" size="16" /><span><span class="visually-hidden">What this means today: </span>Teachers can still correct sheets dated
                                        <strong data-out="window-date">{{ today()->subDays($window)->format('M j, Y') }}</strong> or later.</span></li>
                                </ul>
                            </div>
                        </aside>
                    </div>
                </section>
            </div>

            {{-- Sign-in security --}}
            <div @class(['tab-pane', 'fade', 'show active' => $openTab === 'security']) id="pane-security" role="tabpanel" aria-labelledby="tab-security" tabindex="0">
                <section class="form-pane settings-pane">
                    <div class="settings-layout">
                        <div class="setting-rows">
                            <h3 class="setting-group">Sign-in security</h3>
                            <x-setting-row label="Sign out after being idle for" :for="SessionTimeout::SETTING" required :error="SessionTimeout::SETTING"
                                help="From {{ SessionTimeout::MIN }} minutes to {{ SessionTimeout::MAX / 60 }} hours. 30 to 120 minutes suits shared school computers.">
                                <x-setting-input :name="SessionTimeout::SETTING" type="number" :value="$values[SessionTimeout::SETTING]" suffix="minutes"
                                    required :min="SessionTimeout::MIN" :max="SessionTimeout::MAX" data-setting="session" help />
                            </x-setting-row>
                        </div>
                        <aside class="settings-side">
                            <div class="settings-preview">
                                <h2 class="section-title mb-2">What this means</h2>
                                <ul class="settings-effects small mb-0">
                                    <li><x-icon name="key" size="16" /><span>Anyone idle for <strong data-out="session">{{ $values[SessionTimeout::SETTING] }} minutes</strong> is signed out and sees a "Session timed out" notice.</span></li>
                                </ul>
                            </div>
                        </aside>
                    </div>
                </section>
            </div>
        </div>

        {{-- Always in view: says whether anything is unsaved. --}}
        <div class="form-actionbar settings-savebar-sies" data-settings-savebar>
            <span class="small" data-savebar-status>
                {{-- Who saved last sits here (not in the page header), so the page fits on one screen. --}}
                <span class="text-secondary" data-saved>
                    All changes saved.
                    @if ($lastChange)
                        Last saved by <strong class="text-navy">{{ $lastChange->user?->name ?? 'Someone' }}</strong>,
                        <span title="{{ $lastChange->created_at->format('M j, Y g:i A') }}@if ($lastChangedLabels) · Changed: {{ implode(', ', $lastChangedLabels) }}@endif">{{ $lastChange->created_at->diffForHumans() }}</span>
                        · <a href="{{ route('audit-logs.index', ['action' => 'settings.updated']) }}" class="fw-semibold">See all changes</a>
                    @else
                        No changes recorded yet.
                    @endif
                </span>
                <span class="fw-semibold text-navy" data-unsaved hidden>You have unsaved changes.</span>
            </span>
            <div class="form-actions ms-sm-auto">
                <a href="{{ route('settings.edit') }}" class="btn btn-outline-secondary px-4" data-settings-discard hidden>Discard</a>
                <button type="submit" class="btn btn-navy px-4">Save settings</button>
            </div>
        </div>
        </div>
    </form>
</x-app-layout>
