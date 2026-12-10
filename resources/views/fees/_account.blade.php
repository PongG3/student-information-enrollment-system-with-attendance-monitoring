{{-- One student's fees for a term: the assessment, the two dues, and the payments. $manage adds the registrar's
     actions (void a payment, remove a discount). --}}
@php
    use App\Support\Num;
    $a = $account;
@endphp
<div class="row g-3 mb-3">
    @foreach ([['Total fees', Num::peso($a['assessed']), null], ['Paid', Num::peso($a['paid']), null],
               [$a['balance'] < 0 ? 'Paid in advance' : 'Balance', Num::peso(abs($a['balance'])), $a['balance'] > 0 ? 'text-danger' : 'text-success']] as [$label, $value, $tone])
        <div class="col-4">
            <div class="card-sies p-3 text-center h-100">
                <div class="h5 fw-bold mb-0 {{ $tone }}">{{ $value }}</div>
                <div class="small text-secondary">{{ $label }}</div>
            </div>
        </div>
    @endforeach
</div>

@if ($a['dues'])
    <div class="row g-3 mb-3">
        @foreach ($a['dues'] as $due)
            <div class="col-sm-6">
                <div class="card-sies p-3 h-100 d-flex justify-content-between align-items-center gap-2">
                    <div>
                        <div class="fw-semibold">{{ $due['label'] }} payment · {{ Num::peso($due['amount']) }}</div>
                        <div class="small text-secondary">{{ $due['due_on'] ? 'Due ' . $due['due_on']->format('M j, Y') : 'Due date not set yet' }}</div>
                    </div>
                    @if ($due['left'] <= 0)
                        <x-status-badge value="enrolled" label="Paid" />
                    @elseif ($due['overdue'])
                        <x-status-badge value="rejected" :label="'Overdue · ' . Num::peso($due['left'])" />
                    @else
                        <x-status-badge value="pending" :label="Num::peso($due['left']) . ' left'" />
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endif

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card-sies h-100">
            <div class="card-header-sies"><h3 class="h6 fw-bold mb-0">Assessment</h3>
                <span class="small text-secondary">{{ $a['classes']->count() }} {{ \Illuminate\Support\Str::plural('class', $a['classes']->count()) }} · {{ Num::number($a['units']) }} units</span></div>
            @if ($a['classes']->isEmpty() && $a['adjustments']->isEmpty())
                <x-empty-state icon="tag" message="No fees yet: fees are charged once the student is enrolled in a class this term." />
            @else
                <table class="table table-sies mb-0">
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
                                        <button type="button" class="btn btn-link btn-sm p-0 ms-1 text-danger" title="Remove" aria-label="Remove {{ $adjustment->label }}"
                                            data-bs-toggle="modal" data-bs-target="#confirmModal" data-confirm-title="Remove {{ $adjustment->label }}?"
                                            data-confirm-message="The balance changes by {{ Num::peso(-$adjustment->amount) }}."
                                            data-confirm-action="{{ route('fee-adjustments.destroy', $adjustment) }}" data-confirm-method="DELETE"
                                            data-confirm-variant="danger" data-confirm-button="Remove">×</button>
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
        <div class="card-sies h-100">
            <div class="card-header-sies"><h3 class="h6 fw-bold mb-0">Payments</h3></div>
            @if ($a['payments']->isEmpty())
                <x-empty-state icon="wallet" message="No payments yet." />
            @else
                <table class="table table-sies mb-0 align-middle">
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
                                        <div><button type="button" class="btn btn-link btn-sm p-0 small text-danger" data-bs-toggle="modal" data-bs-target="#voidModal"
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
