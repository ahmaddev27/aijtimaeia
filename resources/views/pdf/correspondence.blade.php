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
        .ends { width: 100%; border-collapse: collapse; margin: 0 0 6px 0; font-weight: bold; }
        .ends td { vertical-align: top; padding: 0; }
        .ends .start { text-align: right; }
        .ends .end { text-align: left; }
        .ends .blessing { padding-left: 20mm; }
        .recipient-title { text-align: center; font-weight: bold; margin: 2px 0; }
        .opening { text-align: right; margin: 12px 0 2px 0; }
        .request { padding-right: 5mm; line-height: 1.9; }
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

@if ($isGroup)
@include('pdf.partials.correspondence-group')
@else
@include('pdf.partials.correspondence-individual')
@endif

@include('pdf.partials.signature', ['lines' => [$data->signatoryName, $data->signatoryTitle]])
</body>
</html>
