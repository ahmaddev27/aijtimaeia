<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>كتاب دراسة حالة</title>
    <style>
        body { font-family: {{ $fontFamily }}; font-size: {{ $fontSize }}pt; direction: rtl; text-align: right; line-height: 1.6; }
        .meta { width: 100%; margin-bottom: 8px; }
        .meta td { width: 33%; }
        .subject { font-weight: bold; text-align: center; margin: 10px 0; }
        .point { margin: 4px 0; text-align: justify; }
        table.previous { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: {{ $fontSize - 3 }}pt; }
        table.previous th, table.previous td { border: 1px solid #000; padding: 3px 5px; text-align: center; }
        .closing { margin-top: 18px; text-align: center; }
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
        <td>اليوم: {{ $dayName }}</td>
        <td style="text-align: center;">التاريخ: {{ $date }}</td>
        <td style="text-align: left;">رقم الصادر: {{ $data->outgoingNumber }}</td>
    </tr>
</table>

<div class="recipient">الأخ المناضل / {{ $data->recipientName }} حفظه الله</div>
<div class="recipient-title">{{ $data->recipientTitle }}</div>

<p>تحية الوطن وبعد،،،</p>
<div class="subject">الموضوع: دراسة حالة</div>

<div class="point">1. {{ $phrases->identity($data->personName, $data->nationalId, $data->gender, $data->maritalStatus, $data->familySize) }}</div>
<div class="point">2. {{ $phrases->housing($data->gender, $data->housingLabel, $data->housingCondition) }}@if ($data->rentWithCurrency) {{ $phrases->rent($data->gender, $data->rentWithCurrency) }}@endif</div>
<div class="point">3. {{ $phrases->descriptionLead($data->gender) }}</div>
@foreach (preg_split('/\R+/u', trim($data->description)) ?: [] as $paragraph)
    @if (trim($paragraph) !== '')
        <div class="point description">{{ trim($paragraph) }}</div>
    @endif
@endforeach
@if (trim($data->task) !== '')
    <div class="point">المهمة: {{ $data->task }}</div>
@endif

@if ($data->previousLetters === [])
    <p class="no-previous">لم يسجل طرفنا أي مساعدة اجتماعية</p>
@else
    <table class="previous">
        <thead>
            <tr><th>الاسم</th><th>الهوية</th><th>المبلغ</th><th>اليوم</th><th>التاريخ</th><th>حالة الكتاب</th></tr>
        </thead>
        <tbody>
        @foreach ($data->previousLetters as $row)
            <tr>
                <td>{{ $row->name }}</td>
                <td>{{ $row->nationalId }}</td>
                <td>{{ $row->amountWithCurrency }}</td>
                <td>{{ \App\Support\ArabicDate::dayName($row->issuedAt) }}</td>
                <td>{{ \App\Support\ArabicDate::date($row->issuedAt) }}</td>
                <td>{{ $row->statusLabel }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

<div class="closing">
    <div>وتفضلوا بقبول فائق الاحترام</div>
    <div>{{ $data->signatoryName }}</div>
    <div>أمين سر اللجنة الاجتماعية</div>
</div>
</body>
</html>
