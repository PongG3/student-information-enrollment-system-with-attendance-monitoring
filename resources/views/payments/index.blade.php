{{-- Payments: every payment with its official receipt number, the day's collections, record and void. --}}
@php
    use App\Models\Payment;
    use App\Support\Num;
@endphp
<x-app-layout title="Payments">
    <x-slot:actions>
        <button type="button" class="btn btn-navy" data-bs-toggle="modal" data-bs-target="#paymentModal"><x-icon name="plus" :size="16" /> Record payment</button>
    </x-slot:actions>

    <div class="row g-3 mb-3">
        @foreach ([['Collected today', Num::peso($today), $todayCount . ' ' . \Illuminate\Support\Str::plural('payment', $todayCount)],
                   ['Total of the list below', Num::peso($total), number_format($payments->total()) . ' ' . \Illuminate\Support\Str::plural('payment', $payments->total())]] as [$label, $value, $sub])
            <div class="col-sm-6 col-lg-4">
                <div class="card-sies p-3">
                    <div class="small text-secondary">{{ $label }}</div>
                    <div class="h4 fw-bold mb-0">{{ $value }}</div>
                    <div class="small text-secondary">{{ $sub }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card-sies">
        <div class="card-header-sies">
            <form method="GET" action="{{ route('payments.index') }}" class="filter-bar" role="search" aria-label="Filter payments">
                <input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search OR number, student ID or name" aria-label="Search OR number, student ID or name">
                <select name="term" class="form-select" aria-label="Term" onchange="this.form.submit()">
                    <option value="0" @selected(! $termId)>All terms</option>
                    @foreach ($terms as $term)
                        <option value="{{ $term->id }}" @selected($termId === $term->id)>{{ $term->name }} · {{ $term->academicYear->name }}</option>
                    @endforeach
                </select>
                <select name="method" class="form-select" aria-label="Paid by" onchange="this.form.submit()">
                    <option value="">Any method</option>
                    @foreach (Payment::METHODS as $value => $label)
                        <option value="{{ $value }}" @selected(request('method') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <label class="date-field"><span>From</span><input type="date" name="from" value="{{ request('from') }}" class="form-control" aria-label="Paid from" onchange="this.form.submit()"></label>
                <label class="date-field"><span>To</span><input type="date" name="to" value="{{ request('to') }}" class="form-control" aria-label="Paid until" onchange="this.form.submit()"></label>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="voided" value="1" id="voided" @checked(request()->boolean('voided')) onchange="this.form.submit()">
                    <label class="form-check-label small" for="voided">Show voided</label>
                </div>
                <button class="btn btn-outline-secondary btn-sm-sies">Search</button>
                @if ($filtered)<a href="{{ route('payments.index', ['term' => $termId]) }}" class="btn btn-link btn-sm p-0 small">Clear</a>@endif
            </form>
        </div>

        @if ($payments->isEmpty())
            <x-empty-state icon="wallet" :message="$filtered ? 'No payments match your filters.' : 'No payments recorded yet.'" />
        @else
            <div class="table-responsive">
                <table class="table table-sies table-hover align-middle mb-0 table-stack">
                    <thead>
                        <tr><th scope="col">OR number</th><th scope="col">Date</th><th scope="col">Student</th><th scope="col">For</th><th scope="col">Paid by</th><th scope="col" class="text-end">Amount</th><th scope="col">Recorded by</th><th scope="col" class="text-end">Actions</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($payments as $payment)
                            <tr @class(['text-secondary' => $payment->isVoided()])>
                                <td class="fw-semibold">{{ $payment->receipt_number }}
                                    @if ($payment->isVoided())<div><x-status-badge value="rejected" label="Voided" /></div>@endif</td>
                                <td data-label="Date">{{ $payment->paid_on->format('M j, Y') }}</td>
                                <td data-label="Student">
                                    <a href="{{ route('students.show', ['student' => $payment->student, 'tab' => 'fees', 'fee_term' => $payment->term_id]) }}" class="fw-semibold text-navy">{{ $payment->student->full_name }}</a>
                                    <div class="small text-secondary">{{ $payment->student->student_number }}{{ $payment->student->program ? ' · ' . $payment->student->program->code . ' ' . $payment->student->year_level : '' }}</div>
                                </td>
                                <td data-label="For">{{ $payment->purposeLabel() }}<div class="small text-secondary">{{ $payment->term->name }} · {{ $payment->term->academicYear->name }}</div></td>
                                <td data-label="Paid by">{{ $payment->methodLabel() }}@if ($payment->reference)<div class="small text-secondary">Ref. {{ $payment->reference }}</div>@endif</td>
                                <td data-label="Amount" @class(['text-end fw-semibold', 'text-decoration-line-through' => $payment->isVoided()])>{{ Num::peso($payment->amount) }}</td>
                                <td data-label="Recorded by" class="small">{{ $payment->recorder?->name ?? '—' }}
                                    @if ($payment->isVoided())<div class="small">Voided: {{ $payment->void_reason }}</div>@endif</td>
                                <td class="text-end">
                                    @unless ($payment->isVoided())
                                        <button type="button" class="btn btn-outline-danger btn-sm-sies" data-bs-toggle="modal" data-bs-target="#voidModal"
                                            data-void-action="{{ route('payments.void', $payment) }}" data-void-label="OR {{ $payment->receipt_number }} · {{ Num::peso($payment->amount) }} · {{ $payment->student->full_name }}">Void</button>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-table-footer :items="$payments" noun="payment" />
        @endif
    </div>

    @include('payments._modals', ['student' => null, 'termId' => $termId, 'terms' => $terms])
</x-app-layout>
