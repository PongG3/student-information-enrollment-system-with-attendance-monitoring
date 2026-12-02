{{-- The Fees tab of a student record: one term at a time, with Record payment, discounts and the statement. --}}
@if (! $account)
    <div class="card-sies"><x-empty-state icon="wallet" message="No fees yet. Fees appear once the student is enrolled in a class." /></div>
@else
    @php $termId = $account['term']->id; @endphp
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <form method="GET" action="{{ route('students.show', $student) }}" class="me-auto">
            <input type="hidden" name="tab" value="fees">
            <select name="fee_term" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Term">
                @foreach ($feeTerms as $term)
                    <option value="{{ $term->id }}" @selected($term->id === $termId)>{{ $term->name }} · {{ $term->academicYear->name }}</option>
                @endforeach
            </select>
        </form>
        @unless ($student->trashed())
            <button type="button" class="btn btn-navy btn-sm-sies" data-bs-toggle="modal" data-bs-target="#paymentModal"><x-icon name="plus" :size="14" /> Record payment</button>
            <button type="button" class="btn btn-outline-secondary btn-sm-sies" data-bs-toggle="modal" data-bs-target="#adjustModal">Discount or charge</button>
        @endunless
        <a href="{{ route('students.statement', ['student' => $student, 'term' => $termId]) }}" data-download class="btn btn-outline-secondary btn-sm-sies">
            <x-icon name="download" :size="14" /> Statement of account (PDF)
        </a>
    </div>

    @include('fees._account', ['account' => $account, 'manage' => true])

    @unless ($student->trashed())
        @include('payments._modals', ['student' => $student, 'termId' => $termId, 'terms' => $feeTerms])

        @push('modals')
        <x-modal id="adjustModal" title="Discount or added charge">
            <form method="POST" action="{{ route('students.fee-adjustments.store', $student) }}" novalidate>
                @csrf
                <input type="hidden" name="term_id" value="{{ $termId }}">
                <div class="modal-body">
                    <p class="small text-secondary">For {{ $account['term']->name }} · {{ $account['term']->academicYear->name }}. A discount or scholarship lowers the fees; a charge adds to them.</p>
                    <div class="mb-3 d-flex gap-3">
                        <div class="form-check"><input class="form-check-input" type="radio" name="kind" id="kind_discount" value="discount" @checked(old('kind', 'discount') === 'discount')><label class="form-check-label small" for="kind_discount">Discount or scholarship</label></div>
                        <div class="form-check"><input class="form-check-input" type="radio" name="kind" id="kind_charge" value="charge" @checked(old('kind') === 'charge')><label class="form-check-label small" for="kind_charge">Added charge</label></div>
                    </div>
                    <x-field name="label" label="Description" required maxlength="100" placeholder="e.g. Academic scholarship (50% of tuition) or Late enrollment fee" autocomplete="off" />
                    <x-field name="adjust_amount" type="number" label="Amount (₱)" required min="0.01" step="0.01" max="999999.99" autocomplete="off" />
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-navy px-4">Add</button>
                </div>
            </form>
        </x-modal>
        @endpush
        @if ($errors->hasAny(['label', 'adjust_amount', 'kind']))
            @push('scripts')
                <script>window.addEventListener('DOMContentLoaded', () => window.bootstrap.Modal.getOrCreateInstance(document.getElementById('adjustModal')).show());</script>
            @endpush
        @endif
    @endunless
@endif
