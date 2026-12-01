{{-- Units per course group, as at the end of the curriculum sheet. Needs: $summary, $num. --}}
@php($letters = range('A', 'Z'))
<table class="table table-sies mb-0 curriculum-summary-table">
    <tbody>
        @foreach ($summary['groups'] as $i => $group)
            <tr>
                <td>{{ $letters[$i] }}. {{ $group['label'] }}</td>
                <td class="text-end fw-semibold">{{ $group['non_credit'] ? '(' . $num($group['units']) . ')' : $num($group['units']) }}</td>
            </tr>
        @endforeach
        <tr class="curriculum-summary-total">
            <td class="text-end fw-bold">TOTAL UNITS</td>
            <td class="text-end fw-bold">{{ $num($summary['total']) }}</td>
        </tr>
    </tbody>
</table>
