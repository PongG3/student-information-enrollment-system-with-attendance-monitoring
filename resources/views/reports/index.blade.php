<x-app-layout title="Reports" subtitle="Open a report, choose its filters, then print it or save it as a PDF or an Excel file.">
    {{-- Each category is its own tinted, bordered panel with its own colour, so a tile clearly belongs to it.
         Square tiles inside (icon above the name, the whole tile is the link). On wide screens the panels share an
         eight-column grid across the page: Students, Grades and Fees on the first row, Attendance on the second. --}}
    @php
        $categories = ['Students and enrollment' => 'students', 'Grades' => 'grades', 'Attendance' => 'attendance', 'Fees and payments' => 'fees'];
        $icons = ['students' => 'students', 'grades' => 'graduation', 'attendance' => 'check', 'fees' => 'wallet'];
    @endphp
    <div class="report-groups">
        @foreach ($groups as $group => $reports)
            @php $category = $categories[$group] ?? 'students'; @endphp
            <section class="report-group is-{{ $category }}" style="--tiles: {{ count($reports) }}" aria-labelledby="report-group-{{ $loop->index }}">
                <h2 class="report-group-title" id="report-group-{{ $loop->index }}">
                    <span class="report-group-icon" aria-hidden="true"><x-icon :name="$icons[$category]" :size="14" /></span>
                    {{ $group }}
                </h2>
                <div class="report-grid">
                    @foreach ($reports as $report)
                        <a href="{{ route('reports.show', $report['slug']) }}" class="report-card">
                            <span class="section-icon" aria-hidden="true"><x-icon :name="$icons[$category]" :size="20" /></span>
                            <span class="report-card-title">{{ $report['title'] }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</x-app-layout>
