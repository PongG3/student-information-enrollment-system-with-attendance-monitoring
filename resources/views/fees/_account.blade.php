{{-- One student's fees for a term: the assessment, the two dues, and the payments. $manage adds the registrar's
     actions (void a payment, remove a discount). --}}
@php
    use App\Support\Num;
    $a = $account;
@endphp
{{-- One row of compact cards, like the other pages: the three totals, then each instalment with what is left. --}}
<div class="row g-2 mb-3">
    @foreach ([['Total fees', Num::peso($a['assessed']), null, 'navy'], ['Paid', Num::peso($a['paid']), null, 'green'],
               [$a['balance'] < 0 ? 'Paid in advance' : 'Balance', Num::peso(abs($a['balance'])), $a['balance'] > 0 ? 'text-danger' : 'text-success', $a['balance'] > 0 ? 'red' : 'green']] as [$label, $value, $tone, $color])
        <div class="col-6 col-md-4 col-xl">
            <div class="stat-card stat-tone stat-tone-{{ $color }}">
                <div class="stat-label">{{ $label }}</div>
                <div class="stat-value {{ $tone }}">{{ $value }}</div>
            </div>
        </div>
    @endforeach
    @foreach ($a['dues'] as $due)
        <div class="col-6 col-md-4 col-xl">
            <div class="stat-card stat-tone stat-tone-{{ $due['left'] <= 0 ? 'green' : ($due['overdue'] ? 'red' : 'amber') }}">
                <div class="stat-label d-flex justify-content-between gap-2">
                    <span>{{ $due['label'] }} left</span>
                    @if ($due['left'] <= 0)
                        <x-status-badge value="enrolled" label="Paid" />
                    @elseif ($due['overdue'])
                        <x-status-badge value="rejected" label="Overdue" />
                    @endif
                </div>
                <div @class(['stat-value', 'text-success' => $due['left'] <= 0, 'text-danger' => $due['left'] > 0 && $due['overdue']])>
                    {{ Num::peso(max(0, $due['left'])) }}
                </div>
                <div class="stat-note">of {{ Num::peso($due['amount']) }} · {{ $due['due_on'] ? 'due ' . $due['due_on']->format('M j, Y') : 'due date not set' }}</div>
            </div>
        </div>
    @endforeach
</div>
<div class="row g-3">
    <div class="col-lg-6">
        <div class="card-sies">
            <div class="card-header-sies"><h3 class="h6 fw-bold mb-0">Assessment</h3>
                <span class="small text-secondary">{{ $a['classes']->count() }} {{ \Illuminate\Support\Str::plural('class', $a['classes']->count()) }} · {{ Num::number($a['units']) }} units</span></div>
            @if ($a['classes']->isEmpty() && $a['adjustments']->isEmpty())
                <x-empty-state icon="tag" message="No fees yet: fees are charged once the student is enrolled in a class this term." />
            @else
                <table class="table table-sies table-sm-sies mb-0">
                    <tbody>
                        @forelse ($a['lines'] as $line)
                            <tr><td>{{ $line['label'] }}@if ($line['detail'])<div class="small text-secondary">{{ $line['detail'] }}</div>@endif</td><td class="text-end">{{ Num::peso($line['amount']) }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="small text-secondary">No fees are set for this term yet.</td></tr>
                        @endforelse
                        @foreach ($a['adjustments'] as $adjustment)
                            <tr>
                                <td>{{ $adjustment->label }}
                                    <div class="small text-secondary">{{ $adjustment->amount < 0 ? 'Discount' : 'Added charge' }}@if ($manage && $adjustment->recorder) · by {{ $adjustment->recorder->name }}@endif</div></td>
                                <td class="text-end text-nowrap {{ $adjustment->amount < 0 ? 'text-success' : '' }}">{{ Num::peso($adjustment->amount) }}
                                    @if ($manage)
                                        <button type="button" class="btn btn-outline-danger btn-sm-sies ms-2" aria-label="Remove {{ $adjustment->label }}"
                                            data-bs-toggle="modal" data-bs-target="#confirmModal" data-confirm-title="Remove {{ $adjustment->label }}?"
                                            data-confirm-message="The balance changes by {{ Num::peso(-$adjustment->amount) }}."
                                            data-confirm-action="{{ route('fee-adjustments.destroy', $adjustment) }}" data-confirm-method="DELETE"
                                            data-confirm-variant="danger" data-confirm-button="Remove">Remove</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        <tr class="fw-bold"><td>Total fees</td><td class="text-end">{{ Num::peso($a['assessed']) }}</td></tr>
                    </tbody>
                </table>
            @endif
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card-sies">
            <div class="card-header-sies"><h3 class="h6 fw-bold mb-0">Payments</h3></div>
            @if ($a['payments']->isEmpty())
                <div class="px-4 py-3 small text-secondary">No payments yet.</div>
            @else
                <table class="table table-sies table-sm-sies mb-0 align-middle">
                    <tbody>
                        @foreach ($a['payments'] as $payment)
                            <tr @class(['text-secondary' => $payment->isVoided()])>
                                <td>
                                    <span class="fw-semibold">{{ $payment->purposeLabel() }}</span> <span class="small text-secondary">· OR {{ $payment->receipt_number }}</span>
                                    @if ($payment->isVoided())<x-status-badge value="rejected" label="Voided" />@endif
                                    <div class="small text-secondary">{{ $payment->paid_on->format('M j, Y') }} · {{ $payment->methodLabel() }}{{ $payment->reference ? ' · Ref. ' . $payment->reference : '' }}</div>
                                    @if ($payment->isVoided() && $manage)<div class="small">Voided: {{ $payment->void_reason }}</div>@endif
                                </td>
                                <td class="text-end text-nowrap">
                                    <span @class(['fw-semibold', 'text-decoration-line-through' => $payment->isVoided()])>{{ Num::peso($payment->amount) }}</span>
                                    @if ($manage && ! $payment->isVoided())
                                        <div><button type="button" class="btn btn-outline-danger btn-sm-sies" data-bs-toggle="modal" data-bs-target="#voidModal"
                                            data-void-action="{{ route('payments.void', $payment) }}" data-void-label="OR {{ $payment->receipt_number }} · {{ Num::peso($payment->amount) }}">Void</button></div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        <tr class="fw-bold"><td>Total paid</td><td class="text-end">{{ Num::peso($a['paid']) }}</td></tr>
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</div>
