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
        .report-date { text-align: right; font-size: {{ $fontSize }}pt; margin-bottom: 4px; }
    </style>
</head>
<body dir="rtl">
@php
    // A number (with its minus sign) keeps its order inside the right-to-left table.
    $format = fn ($cell): string => preg_match('/^-?[\d.,]+$/', (string) $cell) === 1
        ? '<span dir="ltr">'.e((string) $cell).'</span>'
        : nl2br(e((string) $cell));

@endphp
@if ($dateLine)
<div class="report-date">{{ $dateLine }}</div>
@endif
<div class="report-title">{{ $title }}</div>

{{-- Only a coloured report (App\Services\Export\HasTableStyle) gets inline colours; the others keep the stylesheet above. --}}
<table class="report" border="1" cellpadding="3"{!! $style === null || $style->borderColor === null ? '' : ' style="border: 1px solid #'.$style->borderColor.'"' !!}>
    <thead>
        <tr>
            @foreach ($columns as $heading)
                <th{!! $style?->headerAttribute() !!}>{{ $heading }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $row)
            <tr>
                @foreach ($row as $index => $cell)
                    <td{!! $style?->dataAttribute($index, $cell) !!}>{!! $format($cell) !!}</td>
                @endforeach
            </tr>
        @endforeach
        @foreach ($totalRows as $row)
            <tr class="total">
                @foreach ($row as $index => $cell)
                    <td{!! $style?->totalAttribute($index) !!}>{!! $format($cell) !!}</td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
</body>
</html>
