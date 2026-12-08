<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ __('external_cases.batch.document_title') }}</title>
    <style>
        body { font-family: {{ $fontFamily }}; font-size: {{ $fontSize }}pt; direction: rtl; text-align: right; line-height: 1.6; }
        {{-- Same header block as the case-study letter: no width, align="left", nowrap. Fixed or percentage widths made mPDF wrap the digits. --}}
        .meta { margin-bottom: 8px; font-weight: bold; border-collapse: collapse; }
        .meta td { vertical-align: top; padding: 0; white-space: nowrap; }
        .meta .label { text-align: right; }
        .meta .colon { text-align: center; padding: 0 3px; }
        .meta .value { text-align: left; }
        .subject { font-weight: bold; font-size: {{ $fontSize + 2 }}pt; text-align: center; margin: 10px 0; }
        table.batch { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: {{ $fontSize - 3 }}pt; border: 2px solid #000; }
        table.batch th, table.batch td { border: 1px solid #000; padding: 6px 5px; text-align: center; font-weight: bold; color: #000; background-color: #FFFFFF; }
        table.batch th { background-color: #92D050; }
        .totals { margin-top: 12px; font-weight: bold; }
        .totals div { margin: 2px 0; }
        .signature { margin-top: 40px; text-align: left; font-weight: bold; }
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
        <td class="label" nowrap>{{ __('external_cases.batch.date') }}</td>
        <td class="colon" nowrap>:</td>
        <td class="value" nowrap>{!! $phrases->ltr($date) !!}</td>
    </tr>
    <tr>
        <td class="label" nowrap>{{ __('external_cases.batch.number') }}</td>
        <td class="colon" nowrap>:</td>
        <td class="value" nowrap>{!! $phrases->ltr($document->batchNumber) !!}</td>
    </tr>
</table>

<div class="subject">{{ __('external_cases.batch.subject', ['governorate' => $document->governorate]) }}</div>

<table class="batch">
    <thead>
        <tr>
@foreach (['serial', 'full_name', 'national_id', 'family_size', 'amount', 'outgoing_number'] as $column)
            <th>{{ __('external_cases.batch.columns.'.$column) }}</th>
@endforeach
        </tr>
    </thead>
    <tbody>
    @foreach ($document->rows as $row)
        <tr>
            <td>{!! $phrases->ltr((string) $row['serial']) !!}</td>
            <td>{{ $row['name'] }}</td>
            <td>{!! $phrases->ltr($row['nationalId']) !!}</td>
            <td>{!! $phrases->ltr((string) $row['familySize']) !!}</td>
            <td>{!! $phrases->money($row['amountText']) !!}</td>
            <td>{!! $phrases->ltr($row['outgoing']) !!}</td>
        </tr>
    @endforeach
    </tbody>
</table>

@if ($document->totals !== [])
<div class="totals">
    @foreach ($document->totals as $total)
        <div>{{ __('external_cases.batch.total') }} : {!! $phrases->money($total) !!}</div>
    @endforeach
</div>
@endif

<div class="signature">
    <div>{{ $document->issuerName }}</div>
    <div>{{ __('external_cases.batch.governorate_label', ['governorate' => $document->governorate]) }}</div>
</div>
</body>
</html>
