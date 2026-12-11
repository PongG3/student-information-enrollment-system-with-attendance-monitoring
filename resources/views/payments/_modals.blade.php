{{-- Record a payment and void one: used on the Payments page ($student null: type the student ID) and on a
     student's Fees tab ($student given). --}}
@php
    $old = fn ($name, $default = null) => old($name, $default);
    $recording = $errors->hasAny(['student_number', 'receipt_number', 'amount', 'purpose', 'purpose_note', 'paid_on', 'method', 'reference']);
@endphp
@push('modals')
<x-modal id="paymentModal" title="Record payment">
    <form method="POST" action="{{ route('payments.store') }}" novalidate>
        @csrf
        <div class="modal-body">
            @if ($student)
                <input type="hidden" name="student_number" value="{{ $student->student_number }}">
                <p class="small mb-3"><strong>{{ $student->full_name }}</strong> · {{ $student->student_number }}</p>
            @else
                <x-field name="student_number" label="Student ID" required maxlength="20" placeholder="e.g. 2026-0001" autocomplete="off" />
            @endif
            <div class="mb-3">
                <label for="pay_term_id" class="form-label fw-semibold small">For the term <span class="text-danger">*</span></label>
                <select id="pay_term_id" name="term_id" class="form-select">
                    @foreach ($terms as $term)
                        <option value="{{ $term->id }}" @selected((int) $old('term_id', $termId) === $term->id)>{{ $term->name }} · {{ $term->academicYear->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="mb-3">
                <label for="purpose" class="form-label fw-semibold small">Payment for <span class="text-danger">*</span></label>
                <select id="purpose" name="purpose" @class(['form-select', 'is-invalid' => $errors->has('purpose')]) data-purpose-select>
                    @foreach (\App\Models\Payment::PURPOSES as $value => $label)
                        <option value="{{ $value }}" @selected($old('purpose', 'tuition') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('purpose')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div data-purpose-note @class(['d-none' => $old('purpose', 'tuition') !== 'other'])>
                <x-field name="purpose_note" label="What is it for?" required maxlength="100" placeholder="e.g. ID replacement, transcript request" autocomplete="off" />
            </div>
            <div class="row g-3">
                <div class="col-sm-6"><x-field name="receipt_number" label="Official receipt no." required maxlength="30" placeholder="e.g. 0012345" autocomplete="off" /></div>
                <div class="col-sm-6"><x-field name="amount" type="number" label="Amount (₱)" required min="0.01" step="0.01" max="999999.99" autocomplete="off" /></div>
                <div class="col-sm-6"><x-field name="paid_on" type="date" label="Date paid" required :value="today()->toDateString()" max="{{ today()->toDateString() }}" /></div>
                <div class="col-sm-6">
                    <div class="mb-3">
                        <label for="method" class="form-label fw-semibold small">Paid by <span class="text-danger">*</span></label>
                        <select id="method" name="method" @class(['form-select', 'is-invalid' => $errors->has('method')])>
                            @foreach (\App\Models\Payment::METHODS as $value => $label)
                                <option value="{{ $value }}" @selected($old('method', 'cash') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
            <x-field name="reference" label="Reference no. (optional)" maxlength="60" autocomplete="off" help="Bank deposit slip, GCash or check number." />
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-navy px-4">Record payment</button>
        </div>
    </form>
</x-modal>

<x-modal id="voidModal" title="Void this payment?" size="modal-compact">
    <form method="POST" action="" novalidate data-void-form>
        @csrf
        <div class="modal-body">
            <p class="small"><strong data-void-label></strong></p>
            <p class="small text-secondary">The payment stops counting toward the balance. It stays on record, marked voided, so the receipt number is still accounted for.</p>
            <x-field name="void_reason" label="Reason" required maxlength="255" placeholder="e.g. Wrong amount entered, recorded again as OR 0012346" autocomplete="off" />
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-danger px-4">Void payment</button>
        </div>
    </form>
</x-modal>
@endpush

@push('scripts')
    <script>
        document.querySelectorAll('[data-purpose-select]').forEach((select) => {
            const note = select.closest('form').querySelector('[data-purpose-note]');
            const sync = () => {
                const other = select.value === 'other';
                note.classList.toggle('d-none', ! other);
                if (other) note.querySelector('input')?.focus();
            };
            select.addEventListener('change', sync);
        });
        document.getElementById('voidModal').addEventListener('show.bs.modal', (event) => {
            const data = event.relatedTarget?.dataset ?? {};
            if (data.voidAction) event.target.querySelector('[data-void-form]').action = data.voidAction;
            event.target.querySelector('[data-void-label]').textContent = data.voidLabel || '';
        });
        @if ($recording)
            window.addEventListener('DOMContentLoaded', () => window.bootstrap.Modal.getOrCreateInstance(document.getElementById('paymentModal')).show());
        @endif
    </script>
@endpush
