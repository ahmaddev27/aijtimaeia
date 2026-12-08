<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: {{ $fontFamily }}; font-size: {{ $fontSize }}pt; direction: rtl; text-align: right; }
        .report-title { font-size: {{ $fontSize + 6 }}pt; font-weight: bold; text-align: center; margin-bottom: 6px; }
        table.report { width: 100%; border-collapse: collapse; border: 1px solid #000; }
        table.report th { background-color: #ffff00; font-weight: bold; border: 1px solid #000; padding: 3px 4px; text-align: center; }
        table.report td { border: 1px solid #000; padding: 3px 4px; text-align: center; }
        table.report tr.total td { font-weight: bold; background-color: #f0f0f0; }
    </style>
</head>
<body dir="rtl">
@php
    // A number (with its minus sign) keeps its order inside the right-to-left table.
    $format = fn ($cell): string => preg_match('/^-?[\d.,]+$/', (string) $cell) === 1
        ? '<span dir="ltr">'.e((string) $cell).'</span>'
        : nl2br(e((string) $cell));
@endphp
<div class="report-title">{{ $title }}</div>

<table class="report" border="1" cellpadding="3">
    <thead>
        <tr>
            @foreach ($columns as $heading)
                <th>{{ $heading }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $row)
            <tr>
                @foreach ($row as $cell)
                    <td>{!! $format($cell) !!}</td>
                @endforeach
            </tr>
        @endforeach
        @foreach ($totalRows as $row)
            <tr class="total">
                @foreach ($row as $cell)
                    <td>{!! $format($cell) !!}</td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
</body>
</html>
