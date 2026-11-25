<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $header->title }}</title>
    <style>
        body { font-family: {{ $fontFamily }}; font-size: {{ $fontSize }}pt; direction: rtl; text-align: right; }
        .report-title { font-size: {{ $fontSize + 6 }}pt; font-weight: bold; text-align: center; margin-bottom: 6px; }
        .report-meta { width: 100%; margin-bottom: 10px; }
        .report-meta td { padding: 1px 4px; text-align: right; }
        table.report { width: 100%; border-collapse: collapse; }
        table.report th { background-color: #ffff00; font-weight: bold; border: 1px solid #000; padding: 3px 4px; text-align: center; }
        table.report td { border: 1px solid #000; padding: 3px 4px; text-align: center; }
        table.report tr.total td { font-weight: bold; background-color: #f0f0f0; }
    </style>
</head>
<body dir="rtl">
<div class="report-title">{{ $header->title }}</div>
<table class="report-meta">
    <tr><td>{{ __('export.filters') }}: {{ $header->filtersText() }}</td></tr>
    <tr><td>{{ __('export.exported_by') }}: {{ $header->exporter }}</td></tr>
    <tr><td>{{ __('export.exported_at') }}: {{ $header->at->format('Y-m-d H:i') }}</td></tr>
</table>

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
                    <td>{!! nl2br(e((string) $cell)) !!}</td>
                @endforeach
            </tr>
        @endforeach
        @foreach ($totalRows as $row)
            <tr class="total">
                @foreach ($row as $cell)
                    <td>{!! nl2br(e((string) $cell)) !!}</td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
</body>
</html>
