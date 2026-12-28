@foreach (['اليوم' => $day, 'التاريخ' => $date, 'رقم الصادر' => $data->outgoingNumber] as $label => $value)
{!! $word->paragraph(new \Illuminate\Support\HtmlString($label.' : '.($label === 'اليوم' ? e($value) : $ltr->ltr($value))), bold: true, indent: (int) round($textWidth * 0.66)) !!}
@endforeach
<w:tbl><w:tblPr><w:bidiVisual/><w:tblW w:w="{{ $textWidth }}" w:type="dxa"/><w:tblLayout w:type="fixed"/><w:tblCellMar><w:left w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid><w:gridCol w:w="1560"/><w:gridCol w:w="{{ $textWidth - 1560 }}"/></w:tblGrid>
@foreach (array_filter([[$phrases->addresseeSalutation(), $phrases->addresseeName($data->recipientName)], ['', trim($data->recipientTitle)]], fn (array $row): bool => $row[1] !== '') as $row)
<w:tr><w:tc><w:tcPr><w:tcW w:w="1560" w:type="dxa"/></w:tcPr>{!! $word->paragraph($row[0], bold: true) !!}</w:tc><w:tc><w:tcPr><w:tcW w:w="{{ $textWidth - 1560 }}" w:type="dxa"/></w:tcPr>{!! $word->paragraph($row[1], bold: true) !!}</w:tc></w:tr>
@endforeach
</w:tbl>
{!! $word->paragraph($phrases::GROUP_GREETING, bold: true, align: 'center', before: 240) !!}
{!! $word->paragraph($phrases::GROUP_SUBJECT, bold: true, align: 'center', style: 'LetterSubject', before: 120) !!}
{!! $word->paragraph($phrases->groupRequest($data), align: 'both', before: 120) !!}
<w:tbl><w:tblPr><w:bidiVisual/><w:tblW w:w="{{ $textWidth }}" w:type="dxa"/><w:tblBorders>@foreach (['top' => 12, 'left' => 12, 'bottom' => 12, 'right' => 12, 'insideH' => 4, 'insideV' => 4] as $side => $size)<w:{{ $side }} w:val="single" w:sz="{{ $size }}" w:space="0" w:color="000000"/>@endforeach</w:tblBorders><w:tblLayout w:type="autofit"/><w:tblCellMar><w:left w:w="70" w:type="dxa"/><w:right w:w="70" w:type="dxa"/></w:tblCellMar></w:tblPr>
<w:tblGrid>@for ($column = 0; $column < ($data->showGovernorate ? 7 : 6); $column++)<w:gridCol w:w="{{ intdiv($textWidth, $data->showGovernorate ? 7 : 6) }}"/>@endfor</w:tblGrid>
<w:tr><w:trPr><w:cantSplit/><w:tblHeader/></w:trPr>
@foreach (array_filter(['م', 'الاسم', 'الصفة', $data->showGovernorate ? 'المحافظة' : null, 'رقم الهوية', 'رقم الجوال', 'المبلغ']) as $heading)
<w:tc><w:tcPr><w:tcW w:w="0" w:type="auto"/><w:shd w:val="clear" w:color="auto" w:fill="D9D9D9"/><w:vAlign w:val="center"/></w:tcPr>{!! $word->paragraph($heading, bold: true, align: 'center', style: 'LetterCell') !!}</w:tc>
@endforeach
</w:tr>
@foreach ($data->lines as $index => $line)
<w:tr><w:trPr><w:cantSplit/></w:trPr>
@foreach (array_filter([
    [new \Illuminate\Support\HtmlString($ltr->ltr((string) ($index + 1))), false, true],
    [$line->name, true, false],
    [$line->task, false, false],
    $data->showGovernorate ? [$line->governorate ?? '—', false, false] : null,
    [new \Illuminate\Support\HtmlString($ltr->ltr($line->nationalId)), false, true],
    [new \Illuminate\Support\HtmlString($ltr->ltr($line->phone)), false, true],
    [new \Illuminate\Support\HtmlString($ltr->money(\App\Support\Money::exact($line->amount, $line->currency))), true, true],
]) as [$text, $bold, $nowrap])
<w:tc><w:tcPr><w:tcW w:w="0" w:type="auto"/>@if ($nowrap)<w:noWrap/>@endif<w:vAlign w:val="center"/></w:tcPr>{!! $word->paragraph($text, bold: $bold, align: 'center', style: 'LetterCell') !!}</w:tc>
@endforeach
</w:tr>
@endforeach
<w:tr><w:trPr><w:cantSplit/></w:trPr>
<w:tc><w:tcPr><w:tcW w:w="0" w:type="auto"/><w:gridSpan w:val="{{ $data->showGovernorate ? 6 : 5 }}"/></w:tcPr>{!! $word->paragraph('الإجمالي', bold: true, align: 'center', style: 'LetterCell') !!}</w:tc>
<w:tc><w:tcPr><w:tcW w:w="0" w:type="auto"/><w:noWrap/></w:tcPr>{!! $word->paragraph(new \Illuminate\Support\HtmlString($ltr->money(\App\Support\Money::exact($data->totalAmount, $data->currency))), bold: true, align: 'center', style: 'LetterCell') !!}</w:tc>
</w:tr></w:tbl>
{!! $word->paragraph($phrases::CLOSING, bold: true, align: 'center', before: 360, keepNext: true) !!}
