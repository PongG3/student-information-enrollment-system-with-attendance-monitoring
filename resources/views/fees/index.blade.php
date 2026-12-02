{{-- Fee setup, term by term: tuition per unit, fixed fees per term and laboratory fees, for every program or one. --}}
@php
    use App\Models\Fee;
    use App\Support\Num;
@endphp
<x-app-layout title="Fee Setup">
    @if ($term)
        <x-slot:actions>
            <button type="button" class="btn btn-navy" data-bs-toggle="modal" data-bs-target="#feeModal"><x-icon name="plus" :size="16" /> Add fee</button>
        </x-slot:actions>
    @endif

    @if (! $term)
        <div class="card-sies"><x-empty-state icon="calendar" message="Add an academic year and a term first. Fees are set term by term." /></div>
    @else
        <div class="card-sies mb-3">
            <div class="card-header-sies">
                <form method="GET" action="{{ route('fees.index') }}" class="filter-bar">
                    <select name="term" class="form-select" onchange="this.form.submit()" aria-label="Term">
                        @foreach ($terms as $option)
                            <option value="{{ $option->id }}" @selected($option->id === $term->id)>{{ $option->name }} · {{ $option->academicYear->name }}{{ $option->is_current ? ' (current)' : '' }}</option>
                        @endforeach
                    </select>
                </form>
                <div class="small text-secondary">
                    Payment due:
                    <strong>Midterm</strong> {{ $term->midterm_payment_due_on?->format('M j, Y') ?? 'not set' }} ·
                    <strong>Finals</strong> {{ $term->final_payment_due_on?->format('M j, Y') ?? 'not set' }}
                    · <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-bs-toggle="modal" data-bs-target="#dueDatesModal">Change</button>
                </div>
            </div>

            @if ($fees->isEmpty())
                <x-empty-state icon="layers" :message="'No fees are set for ' . $term->name . ' · ' . $term->academicYear->name . ' yet.'">
                    @if ($copyFrom)
                        <form method="POST" action="{{ route('fees.copy') }}" class="mt-2">
                            @csrf
                            <input type="hidden" name="term_id" value="{{ $term->id }}">
                            <input type="hidden" name="from_term_id" value="{{ $copyFrom->id }}">
                            <button class="btn btn-navy btn-sm-sies">Copy the fees of {{ $copyFrom->name }} · {{ $copyFrom->academicYear->name }}</button>
                        </form>
                    @else
                        <span class="small text-secondary d-block">Start with tuition per unit, then the fixed fees (Miscellaneous, Registration...) and laboratory fees.</span>
                    @endif
                </x-empty-state>
            @else
                <div class="table-responsive">
                    <table class="table table-sies align-middle mb-0 table-stack">
                        <thead>
                            <tr><th scope="col">Fee</th><th scope="col">Charged</th><th scope="col">For</th><th scope="col" class="text-end">Amount</th><th scope="col" class="text-end">Actions</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($fees as $fee)
                                <tr>
                                    <td class="fw-semibold">{{ $fee->name }}</td>
                                    <td data-label="Charged">{{ $fee->basisLabel() }}</td>
                                    <td data-label="For">@if ($fee->program)<span class="program-chip">{{ $fee->program->code }}</span>@else<span class="text-secondary">All programs</span>@endif</td>
                                    <td data-label="Amount" class="text-end fw-semibold">{{ Num::peso($fee->amount) }}</td>
                                    <td class="text-end text-nowrap">
                                        <button type="button" class="btn btn-outline-secondary btn-sm-sies" data-bs-toggle="modal" data-bs-target="#feeModal"
                                            data-id="{{ $fee->id }}" data-action="{{ route('fees.update', $fee) }}"
                                            data-values="{{ json_encode(['name' => $fee->name, 'basis' => $fee->basis, 'amount' => $fee->amount, 'program_id' => $fee->program_id]) }}">Edit</button>
                                        <button type="button" class="btn btn-quiet-danger btn-sm-sies" data-bs-toggle="modal" data-bs-target="#confirmModal"
                                            data-confirm-title="Remove {{ $fee->name }}?"
                                            data-confirm-message="Students of {{ $term->name }} are no longer charged this fee, and their balances change."
                                            data-confirm-action="{{ route('fees.destroy', $fee) }}"
                                            data-confirm-method="DELETE" data-confirm-variant="danger" data-confirm-button="Remove">Remove</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="small text-secondary">
            How a student's fees are worked out: tuition is the units of their enrolled classes × the per-unit rate; each per-semester fee is charged once;
            a laboratory fee is charged for each enrolled class whose subject has laboratory units. A fee for one program is charged only to its students.
            Half of the total is due by the midterm due date and the rest by the finals due date. Discounts and scholarships are added on the student's record.
        </div>

        <x-form-modal id="feeModal" add-title="Add fee" edit-title="Edit fee" :store-url="route('fees.store')" :update-url="route('fees.update', '__ID__')">
            <input type="hidden" name="term_id" value="{{ $term->id }}">
            <x-field name="name" label="Fee" required maxlength="100" placeholder="e.g. Tuition, Miscellaneous, Laboratory" autocomplete="off" />
            <div class="mb-3">
                <label for="basis" class="form-label fw-semibold small">Charged <span class="text-danger">*</span></label>
                <select id="basis" name="basis" @class(['form-select', 'is-invalid' => $errors->has('basis')])>
                    @foreach (Fee::BASES as $value => [$label])
                        <option value="{{ $value }}" @selected(old('basis', Fee::PER_TERM) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('basis')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <x-field name="amount" type="number" label="Amount (₱)" required min="0" step="0.01" max="999999.99" placeholder="e.g. 1250.00" autocomplete="off" />
            <div class="mb-1">
                <label for="program_id" class="form-label fw-semibold small">For</label>
                <select id="program_id" name="program_id" @class(['form-select', 'is-invalid' => $errors->has('program_id')])>
                    <option value="">All programs</option>
                    @foreach ($programs as $program)
                        <option value="{{ $program->id }}" @selected((string) old('program_id') === (string) $program->id)>{{ $program->code }} only · {{ $program->name }}</option>
                    @endforeach
                </select>
                @error('program_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
        </x-form-modal>

        <x-modal id="dueDatesModal" title="Payment due dates">
            <form method="POST" action="{{ route('fees.due-dates', $term) }}" novalidate>
                @csrf
                @method('PUT')
                <div class="modal-body">
                    <p class="small text-secondary">Half of each student's fees is due by the midterm date and the rest by the finals date.
                        Balances still unpaid after a date are shown as overdue.</p>
                    <x-field name="midterm_payment_due_on" type="date" label="Midterm payment due" :value="$term->midterm_payment_due_on?->toDateString()" />
                    <x-field name="final_payment_due_on" type="date" label="Finals payment due" :value="$term->final_payment_due_on?->toDateString()" />
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-navy px-4">Save</button>
                </div>
            </form>
        </x-modal>
        @if ($errors->hasAny(['midterm_payment_due_on', 'final_payment_due_on']))
            @push('scripts')
                <script>window.addEventListener('DOMContentLoaded', () => window.bootstrap.Modal.getOrCreateInstance(document.getElementById('dueDatesModal')).show());</script>
            @endpush
        @endif
    @endif
</x-app-layout>
