<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>مراسلة</title>
    <style>
        body { font-family: {{ $fontFamily }}; font-size: {{ $fontSize }}pt; direction: rtl; text-align: right; line-height: 1.6; }
        {{-- Like the case-study letter: the meta table shrinks to its text and align="left" pins it to the left margin. --}}
        .meta { margin-bottom: 8px; font-weight: bold; border-collapse: collapse; }
        .meta td { vertical-align: top; padding: 0; white-space: nowrap; }
        .meta .label { text-align: right; }
        .meta .colon { text-align: center; padding: 0 3px; }
        .meta .value { text-align: left; }
        .recipient { font-weight: bold; margin: 2px 0; border-collapse: collapse; }
        .recipient td { text-align: right; vertical-align: top; white-space: nowrap; padding: 0; }
        .recipient .salutation { padding-left: 5px; }
        .greeting { margin: 14px 0 2px 0; text-align: center; font-weight: bold; }
        .subject { font-weight: bold; font-size: {{ $fontSize + 2 }}pt; text-align: center; margin: 10px 0; }
        .body { margin: 8px 0; text-align: justify; }
        table.blank { width: 100%; border-collapse: collapse; margin: 0 0 8px 0; }
        table.blank td { height: 9mm; border-bottom: 1px dotted #000; padding: 0; }
        {{-- No widths, like the recipient: mPDF wraps the digits of a cell with a fixed or a percentage width. --}}
        .person { margin: 10px 0; border-collapse: collapse; }
        .person td { text-align: right; vertical-align: top; padding: 0 0 0 22px; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: {{ $fontSize - 3 }}pt; border: 2px solid #000; }
        table.lines th, table.lines td { border: 1px solid #000; padding: 5px 4px; text-align: center; color: #000; background-color: #FFFFFF; }
        table.lines th { font-weight: bold; background-color: #D9D9D9; }
        table.lines tr.total td, table.lines td.name, table.lines td.amount { font-weight: bold; }
        .closing { margin-top: 18px; text-align: center; font-weight: bold; }
        .signature { margin-top: 40px; border-collapse: collapse; font-weight: bold; }
        .signature td { text-align: center; white-space: nowrap; padding: 0; }
    </style>
</head>
<body dir="rtl">
@include('pdf.partials.letterhead')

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

<div class="greeting">تحية الوطن وبعد،،</div>

@if ($isGroup)
    <div class="subject">الموضوع: مساعدات مالية</div>
    <div class="body">{!! $phrases->groupRequest(count($data->lines), $data->governorateName, $data->totalAmount, $data->currency) !!}</div>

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
@else
    <div class="subject">الموضوع: مساعدة عاجلة.</div>
    <div class="body">{!! $phrases->individualRequest($person, $reason) !!}</div>
@if ($reason === '')
    <table class="blank">
        <tr><td>&nbsp;</td></tr>
        <tr><td>&nbsp;</td></tr>
        <tr><td>&nbsp;</td></tr>
    </table>
    <div class="body">{{ $phrases->closingOf($person) }}</div>
@endif

    <table class="person" align="right">
        <tr>
            <td>الاسم: <strong>{{ $person->name }}</strong></td>
            <td nowrap>رقم الهوية: {!! $phrases->numberOrDots($person->nationalId) !!}</td>
            <td nowrap>رقم الجوال: {!! $phrases->numberOrDots($person->phone) !!}</td>
        </tr>
    </table>
@endif

<div class="closing">وتفضلوا بقبول فائق الاحترام</div>

@include('pdf.partials.signature', ['lines' => [$data->signatoryName, $data->signatoryTitle]])
</body>
</html>
