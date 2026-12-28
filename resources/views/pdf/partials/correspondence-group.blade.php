<table class="meta" align="left">
    <tr>
        <td class="label" nowrap>اليوم</td>
        <td class="colon" nowrap>:</td>
        <td class="value" nowrap>{{ $day }}</td>
    </tr>
    <tr>
        <td class="label" nowrap>التاريخ</td>
        <td class="colon" nowrap>:</td>
        <td class="value" nowrap>{!! $ltr->ltr($date) !!}</td>
    </tr>
    <tr>
        <td class="label" nowrap>رقم الصادر</td>
        <td class="colon" nowrap>:</td>
        <td class="value" nowrap>{!! $ltr->ltr($data->outgoingNumber) !!}</td>
    </tr>
</table>

{{-- Two columns, so the recipient's title starts under the first letter of the name. --}}
<table class="recipient" align="right">
    <tr>
        <td class="salutation" nowrap>{{ $phrases->addresseeSalutation() }}</td>
        <td nowrap>{{ $phrases->addresseeName($data->recipientName) }}</td>
    </tr>
@if (trim($data->recipientTitle) !== '')
    <tr>
        <td class="salutation"></td>
        <td nowrap>{{ $data->recipientTitle }}</td>
    </tr>
@endif
</table>

<div class="greeting">{{ $phrases::GROUP_GREETING }}</div>
<div class="subject">{{ $phrases::GROUP_SUBJECT }}</div>
<div class="body">{!! $phrases->groupRequest($data) !!}</div>

<table class="lines">
    <thead>
        <tr><th>م</th><th>الاسم</th><th>الصفة</th>@if ($data->showGovernorate)<th>المحافظة</th>@endif<th>رقم الهوية</th><th>رقم الجوال</th><th>المبلغ</th></tr>
    </thead>
    <tbody>
    @foreach ($data->lines as $index => $line)
        <tr>
            <td nowrap>{!! $ltr->ltr((string) ($index + 1)) !!}</td>
            <td class="name">{{ $line->name }}</td>
            <td>{{ $line->task }}</td>
        @if ($data->showGovernorate)
            <td>{{ $line->governorate ?? '—' }}</td>
        @endif
            <td nowrap>{!! $ltr->ltr($line->nationalId) !!}</td>
            <td nowrap>{!! $ltr->ltr($line->phone) !!}</td>
            <td class="amount" nowrap>{!! $ltr->money(\App\Support\Money::exact($line->amount, $line->currency)) !!}</td>
        </tr>
    @endforeach
        <tr class="total">
            <td colspan="{{ $data->showGovernorate ? 6 : 5 }}">الإجمالي</td>
            <td nowrap>{!! $ltr->money(\App\Support\Money::exact($data->totalAmount, $data->currency)) !!}</td>
        </tr>
    </tbody>
</table>

<div class="closing">{{ $phrases::CLOSING }}</div>
