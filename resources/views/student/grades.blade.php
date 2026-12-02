@php
    use App\Services\StudentGrades;
    use App\Support\GradeScale;
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
@endphp
<x-app-layout title="My Grades">
    @if ($all->isEmpty())
        <div class="card-sies">
            <x-empty-state icon="graduation" message="No grades yet. Your grades appear here once your teachers submit them and the registrar's office approves them." />
        </div>
    @else
        <div class="row g-3 mb-3">
            @foreach ([['Cumulative GWA', StudentGrades::gwa($overall['gwa'])], ['Subjects graded', $all->sum(fn ($t) => $t['rows']->count())], ['Units taken', $n($overall['units'])], ['Units earned', $n($overall['earned'])]] as [$label, $value])
                <div class="col-6 col-md-3"><div class="card-sies p-3 text-center"><div class="h4 fw-bold mb-0">{{ $value }}</div><div class="small text-secondary">{{ $label }}</div></div></div>
            @endforeach
        </div>

        <div class="card-sies mb-3">
            <div class="card-header-sies">
                <form method="GET" action="{{ route('student.grades') }}" class="filter-bar">
                    <select name="term" class="form-select" onchange="this.form.submit()" aria-label="Term">
                        <option value="">All terms</option>
                        @foreach ($all as $block)
                            <option value="{{ $block['term']->id }}" @selected($termId === (int) $block['term']->id)>{{ $block['term']->name }} · {{ $block['term']->academicYear->name }}</option>
                        @endforeach
                    </select>
                </form>
                <a href="{{ route('student.grades.report', array_filter(['term' => $termId])) }}" data-download class="btn btn-outline-secondary btn-sm-sies">
                    <x-icon name="download" :size="14" /> Report of grades (PDF)
                </a>
            </div>
        </div>

        @foreach ($terms as $block)
            <div class="card-sies mb-3">
                <div class="card-header-sies">
                    <h2 class="h6 fw-bold mb-0">{{ $block['term']->name }} · {{ $block['term']->academicYear->name }}</h2>
                    <span class="small text-secondary">GWA <strong>{{ StudentGrades::gwa($block['gwa']) }}</strong> · {{ $n($block['earned']) }} of {{ $n($block['units']) }} units earned</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sies align-middle mb-0">
                        <thead><tr><th scope="col">Subject</th><th scope="col">Teacher</th><th scope="col">Units</th><th scope="col" class="text-center">Midterm</th><th scope="col" class="text-center">Final</th><th scope="col" class="text-center">Rating</th><th scope="col">Remark</th></tr></thead>
                        <tbody>
                            @foreach ($block['rows'] as $row)
                                <tr>
                                    <td class="fw-semibold">{{ $row['code'] }}<div class="small text-secondary fw-normal">{{ $row['title'] }}</div></td>
                                    <td class="small">{{ $row['teacher'] }}</td>
                                    <td>{{ $n($row['units']) }}</td>
                                    <td class="text-center">{{ GradeScale::format($row['midterm']) }}</td>
                                    <td class="text-center">{{ GradeScale::format($row['final']) }}</td>
                                    <td class="text-center fw-bold">{{ $row['mark'] }}</td>
                                    <td><span class="badge badge-soft {{ $row['passed'] ? 'badge-soft-success' : ($row['special'] ? 'badge-soft-warning' : 'badge-soft-danger') }}">{{ $row['remark'] }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach

        <p class="small text-secondary">
            1.00 is the highest grade, 3.00 the lowest passing grade, 5.00 failed. INC: incomplete · DRP: dropped.
            Only grades approved by the registrar's office are shown. The GWA is weighted by units and leaves out INC and DRP.
        </p>
    @endif
</x-app-layout>
