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
        .recipient { font-weight: bold; margin: 2px 0; }
        .greeting { margin: 10px 0 2px 0; font-weight: bold; }
        .subject { font-weight: bold; font-size: {{ $fontSize + 2 }}pt; text-align: center; margin: 10px 0; }
        .body { margin: 8px 0; text-align: justify; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: {{ $fontSize - 3 }}pt; border: 2px solid #000; }
        table.lines th, table.lines td { border: 1px solid #000; padding: 5px 4px; text-align: center; color: #000; background-color: #FFFFFF; }
        table.lines th { font-weight: bold; background-color: #D9D9D9; }
        table.lines tr.total td { font-weight: bold; }
        .closing { margin-top: 18px; text-align: center; font-weight: bold; }
        table.signatures { width: 100%; margin-top: 40px; border-collapse: collapse; }
        table.signatures td { text-align: center; font-weight: bold; vertical-align: top; padding: 0 6px; }
    </style>
</head>
<body dir="rtl">
@if ($letterheadImage)
    <div class="letterhead"><img src="{{ $letterheadImage }}" style="width: 100%; height: {{ $letterheadHeight }}mm;"></div>
@else
    <div class="letterhead" style="height: {{ $letterheadHeight }}mm;"></div>
@endif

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

<div class="recipient">{{ $phrases->addressee($data->recipientName) }}</div>
@if (trim($data->recipientTitle) !== '')
    <div class="recipient">{{ $data->recipientTitle }}</div>
@endif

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

<table class="signatures">
    <tr>
    @foreach ($data->signatories as $signatory)
        <td @if (count($data->signatories) === 1) style="text-align: left;" @endif>
            <div>{{ $signatory['name'] }}</div>
            <div>{{ $signatory['title'] }}</div>
        </td>
    @endforeach
    </tr>
</table>
</body>
</html>
