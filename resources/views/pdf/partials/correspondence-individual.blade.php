{{-- The office's own form (decision of 2026-12-28): its lines, their order and their places. --}}
<table class="ends">
    <tr>
        <td class="start" nowrap>اليوم : {{ $day }}</td>
        <td class="end" nowrap>التاريخ : {!! $ltr->ltr($date) !!}</td>
    </tr>
</table>
<table class="ends">
    <tr>
        <td class="start">{{ $phrases->addresseeSalutation() }} {{ $data->recipientName }}</td>
        <td class="end blessing" nowrap>{{ $phrases::BLESSING }}</td>
    </tr>
</table>
@if (trim($data->recipientTitle) !== '')
<div class="recipient-title">{{ $data->recipientTitle }}</div>
@endif

<div class="opening">{{ $phrases::INDIVIDUAL_GREETING }}</div>
<div class="subject">{{ $phrases::INDIVIDUAL_SUBJECT }}</div>
<div class="body request">{!! $phrases->amountRequest($person) !!}</div>
<div class="body request">{!! $phrases->personRequest($person, $reason) !!}</div>
@if ($reason === '')
<table class="blank">
    <tr><td>&nbsp;</td></tr>
    <tr><td>&nbsp;</td></tr>
    <tr><td>&nbsp;</td></tr>
</table>
@endif

<div class="closing">{{ $phrases::CLOSING }} .</div>
