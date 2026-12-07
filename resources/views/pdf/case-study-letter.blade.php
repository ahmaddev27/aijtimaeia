<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>كتاب دراسة حالة</title>
    <style>
        body { font-family: {{ $fontFamily }}; font-size: {{ $fontSize }}pt; direction: rtl; text-align: right; line-height: 1.6; }
        .meta { width: 100%; margin-bottom: 8px; font-weight: bold; }
        .meta td { vertical-align: top; }
        .meta .spacer { width: 60%; }
        {{-- The block sits on the left of the page; its lines stay right-aligned so the labels line up. --}}
        .meta .details { width: 40%; text-align: right; }
        .subject { font-weight: bold; font-size: {{ $fontSize + 2 }}pt; text-align: center; margin: 10px 0; }
        ul.points { margin: 6px 0; padding: 0; }
        ul.points li { margin: 4px 0; text-align: justify; }
        .description { margin: 2px 0; text-align: justify; }
        table.previous { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: {{ $fontSize - 3 }}pt; border: 2px solid #000; }
        table.previous th, table.previous td { border: 1px solid #000; padding: 6px 5px; text-align: center; font-weight: bold; color: #000; background-color: #FFFFFF; }
        table.previous th.previous-title { background-color: #FFFFFF; color: #000000; }
        table.previous th { background-color: #92D050; color: #000000; }
        .closing { margin-top: 18px; text-align: center; font-weight: bold; }
        .signature { margin-top: 40px; text-align: left; }
    </style>
</head>
<body dir="rtl">
@if ($letterheadImage)
    <div class="letterhead"><img src="{{ $letterheadImage }}" style="width: 100%; height: {{ $letterheadHeight }}mm;"></div>
@else
    <div class="letterhead" style="height: {{ $letterheadHeight }}mm;"></div>
@endif

<table class="meta">
    <tr>
        <td class="spacer"></td>
        <td class="details">
            <div>التاريخ : {!! $phrases->ltr($date) !!}</div>
            <div>رقم الصادر : {!! $phrases->ltr($data->outgoingNumber) !!}</div>
        </td>
    </tr>
</table>

<div class="subject">الموضوع : دراسة حالة لــ {{ $data->personName }}</div>

<ul class="points">
    <li>{!! $phrases->identity($data->personName, $data->gender, $data->familySize, $data->birthDate, $data->nationalId, $data->governorate, $data->sector) !!}</li>
    <li>{!! $phrases->residence($data->gender, $data->maritalStatus, $data->housingLabel, $data->rentWithCurrency, $data->housingCondition) !!}</li>
    <li>
@foreach (preg_split('/\R+/u', trim($data->description)) ?: [] as $paragraph)
    @if (trim($paragraph) !== '')
        <div class="description">{{ trim($paragraph) }}</div>
    @endif
@endforeach
    </li>
@if (trim($data->task) !== '')
    <li>المهمة : {{ $data->task }}</li>
@endif
</ul>

<table class="previous">
@if ($data->previousLetters === [])
    <tr><td colspan="6" class="no-previous">لم يسجل طرفنا أي مساعدة اجتماعية</td></tr>
@else
    <thead>
        <tr><th colspan="6" class="previous-title">المساعدات الاجتماعية السابقة المسجلة طرفنا</th></tr>
        <tr><th>الاسم</th><th>رقم الهوية</th><th>المبلغ</th><th>اليوم</th><th>التاريخ</th><th>حالة الكتاب</th></tr>
    </thead>
    <tbody>
    @foreach ($data->previousLetters as $row)
        <tr>
            <td>{{ $row->name }}</td>
            <td>{!! $phrases->ltr($row->nationalId) !!}</td>
            <td>{!! $phrases->money($row->amountWithCurrency) !!}</td>
            <td>{{ \App\Support\ArabicDate::dayName($row->issuedAt) }}</td>
            <td>{!! $phrases->ltr(\App\Support\ArabicDate::date($row->issuedAt)) !!}</td>
            <td>{{ $row->statusLabel }}</td>
        </tr>
    @endforeach
    </tbody>
@endif
</table>

<div class="closing">وتفضلوا بقبول فائق الاحترام</div>

<div class="signature">
    <div>{{ $data->signatoryName }}</div>
    <div>أمين سر اللجنة الاجتماعية</div>
</div>
</body>
</html>
