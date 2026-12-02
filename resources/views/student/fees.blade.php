<x-app-layout title="My Fees">
    @if (! $account)
        <div class="card-sies">
            <x-empty-state icon="wallet" message="No fees yet. Your fees appear here once you are enrolled in a class." />
        </div>
    @else
        <div class="card-sies mb-3">
            <div class="card-header-sies">
                <form method="GET" action="{{ route('student.fees') }}" class="filter-bar">
                    <select name="term" class="form-select" onchange="this.form.submit()" aria-label="Term">
                        @foreach ($terms as $term)
                            <option value="{{ $term->id }}" @selected($term->id === $account['term']->id)>{{ $term->name }} · {{ $term->academicYear->name }}</option>
                        @endforeach
                    </select>
                </form>
                <a href="{{ route('student.fees.statement', ['term' => $account['term']->id]) }}" data-download class="btn btn-outline-secondary btn-sm-sies">
                    <x-icon name="download" :size="14" /> Statement of account (PDF)
                </a>
            </div>
        </div>

        @include('fees._account', ['account' => $account, 'manage' => false])

        <p class="small text-secondary mt-3 mb-0">Pay at the registrar's office and keep your official receipt. Payments appear here once the office records them.
            Half of your fees is due by the midterm due date and the rest by the finals due date.</p>
    @endif
</x-app-layout>
