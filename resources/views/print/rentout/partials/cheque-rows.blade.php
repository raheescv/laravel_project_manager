{{-- Cheque details under Payment Mode, only when the payment carries them. --}}
@if ($payment->cheque_no || $payment->bank_name)
<tr>
    <td class="f-label">Cheque No.</td>
    <td class="f-colon">:</td>
    <td class="f-value">{{ $payment->cheque_no ?: '—' }}</td>
</tr>
<tr>
    <td class="f-label">Bank</td>
    <td class="f-colon">:</td>
    <td class="f-value">{{ $payment->bank_name ?: '—' }}</td>
</tr>
@if ($payment->cheque_date)
<tr>
    <td class="f-label">Cheque Date</td>
    <td class="f-colon">:</td>
    <td class="f-value">{{ $payment->cheque_date->format('d-m-Y') }}</td>
</tr>
@endif
@endif
