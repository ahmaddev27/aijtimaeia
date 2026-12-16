<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ __('governorate_letters.pdf.title') }}</title>
    <style>
        body { font-family: {{ $fontFamily }}; font-size: {{ $fontSize }}pt; direction: rtl; text-align: right; line-height: 1.6; }
        {{-- Same header block as the case-study letter: no width, align="left", nowrap. Fixed or percentage widths made mPDF wrap the digits. --}}
        .meta { margin-bottom: 8px; font-weight: bold; border-collapse: collapse; }
        .meta td { vertical-align: top; padding: 0; white-space: nowrap; }
        .meta .label { text-align: right; }
        .meta .colon { text-align: center; padding: 0 3px; }
        .meta .value { text-align: left; }
        .parties { font-weight: bold; margin: 6px 0; }
        .parties div { margin: 2px 0; }
        .subject { font-weight: bold; font-size: {{ $fontSize + 2 }}pt; text-align: center; margin: 10px 0; }
        .note { margin: 8px 0; }
        table.names { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: {{ $fontSize - 3 }}pt; border: 2px solid #000; }
        table.names th, table.names td { border: 1px solid #000; padding: 6px 5px; text-align: center; font-weight: bold; color: #000; background-color: #FFFFFF; }
        table.names th { background-color: #92D050; }
        table.names td.amount { white-space: nowrap; }
        .totals { margin-top: 8px; font-weight: bold; }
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
        <td class="label" nowrap>{{ __('governorate_letters.pdf.date') }}</td>
        <td class="colon" nowrap>:</td>
        <td class="value" nowrap>{!! $phrases->ltr($date) !!}</td>
    </tr>
    <tr>
        <td class="label" nowrap>{{ __('governorate_letters.pdf.number') }}</td>
        <td class="colon" nowrap>:</td>
        <td class="value" nowrap>{!! $phrases->ltr($document->letterNumber) !!}</td>
    </tr>
</table>

<div class="parties">
    <div>{{ __('governorate_letters.pdf.from', ['governorate' => $document->governorate]) }}</div>
    <div>{{ __('governorate_letters.pdf.to') }}</div>
</div>

<div class="subject">{{ __('governorate_letters.pdf.subject') }}</div>

@if ($document->note)
<div class="note">{{ __('governorate_letters.pdf.note') }} : {{ $document->note }}</div>
@endif

<table class="names">
    <thead>
        <tr>
@foreach (['serial', 'name', 'national_id', 'phone', 'region', 'summary', ...($document->hasProposals() ? ['proposed'] : [])] as $column)
            <th>{{ __('governorate_letters.pdf.columns.'.$column) }}</th>
@endforeach
        </tr>
    </thead>
    <tbody>
    @foreach ($document->rows as $row)
        <tr>
            <td>{!! $phrases->ltr((string) $row['serial']) !!}</td>
            <td>{{ $row['name'] }}</td>
            <td>{!! $phrases->ltr($row['nationalId']) !!}</td>
            <td>{!! $phrases->ltr($row['phone']) !!}</td>
            <td>{{ $row['region'] }}</td>
            <td>{{ $row['summary'] }}</td>
        @if ($document->hasProposals())
            <td class="amount">{{ $row['proposed'] ?? '' }}</td>
        @endif
        </tr>
    @endforeach
    </tbody>
</table>

@if ($document->hasProposals())
<div class="totals">{{ __('governorate_letters.proposal.total') }} : {{ implode(' - ', $document->proposedTotals) }}</div>
@endif

<div class="signature">
    <div>{{ $document->accountName }}</div>
</div>
</body>
</html>
