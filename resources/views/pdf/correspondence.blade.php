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
        .greeting { margin: 10px 0 2px 0; font-weight: bold; }
        .subject { font-weight: bold; font-size: {{ $fontSize + 2 }}pt; text-align: center; margin: 10px 0; }
        .body { margin: 8px 0; text-align: justify; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: {{ $fontSize - 3 }}pt; border: 2px solid #000; }
        table.lines th, table.lines td { border: 1px solid #000; padding: 5px 4px; text-align: center; color: #000; background-color: #FFFFFF; }
        table.lines th { font-weight: bold; background-color: #D9D9D9; }
        table.lines tr.total td { font-weight: bold; }
        .closing { margin-top: 18px; text-align: center; font-weight: bold; }
        .signature { margin-top: 40px; border-collapse: collapse; font-weight: bold; }
        .signature td { text-align: center; white-space: nowrap; padding: 0; }
        table.signatures { width: 100%; margin-top: 40px; border-collapse: collapse; }
        table.signatures td { text-align: center; font-weight: bold; vertical-align: top; padding: 0 6px; }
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
            <tr><th>م</th><th>الاسم</th><th>رقم الهوية</th><th>رقم الجوال</th><th>المبلغ</th></tr>
        </thead>
        <tbody>
        @foreach ($data->lines as $index => $line)
            <tr>
                <td>{!! $ltr->ltr((string) ($index + 1)) !!}</td>
                <td>{{ $line->name }}</td>
                <td>{!! $ltr->ltr($line->nationalId) !!}</td>
                <td>{!! $ltr->ltr($line->phone) !!}</td>
                <td>{!! $ltr->money(\App\Support\Money::exact($line->amount, $line->currency)) !!}</td>
            </tr>
        @endforeach
            <tr class="total">
                <td colspan="4">الإجمالي</td>
                <td>{!! $ltr->money(\App\Support\Money::exact($data->totalAmount, $data->currency)) !!}</td>
            </tr>
        </tbody>
    </table>
@else
    <div class="subject">الموضوع: مساعدة عاجلة.</div>
    <div class="body">{!! $phrases->individualRequest($data->lines[0], (string) $data->reason) !!}</div>
@endif

<div class="closing">وتفضلوا بقبول فائق الاحترام</div>

@if (count($data->signatories) === 1)
@include('pdf.partials.signature', ['lines' => [$data->signatories[0]['name'], $data->signatories[0]['title']]])
@else
<table class="signatures">
    <tr>
    @foreach ($data->signatories as $signatory)
        <td>
            <div>{{ $signatory['name'] }}</div>
            <div>{{ $signatory['title'] }}</div>
        </td>
    @endforeach
    </tr>
</table>
@endif
</body>
</html>
