{{-- Relative widths; the table still fits its columns to the text, and ids, phones and amounts never wrap. --}}
@php($columns = ['serial' => 5, 'name' => 20, 'national_id' => 14, 'phone' => 14, 'region' => 13, 'summary' => 22] + ($document->hasProposals() ? ['proposed' => 12] : []))
<w:tbl><w:tblPr><w:bidiVisual/><w:tblW w:w="{{ $textWidth }}" w:type="dxa"/><w:tblBorders>@foreach (['top' => 12, 'left' => 12, 'bottom' => 12, 'right' => 12, 'insideH' => 4, 'insideV' => 4] as $side => $size)<w:{{ $side }} w:val="single" w:sz="{{ $size }}" w:space="0" w:color="000000"/>@endforeach</w:tblBorders><w:tblLayout w:type="autofit"/><w:tblCellMar><w:left w:w="70" w:type="dxa"/><w:right w:w="70" w:type="dxa"/></w:tblCellMar></w:tblPr>
<w:tblGrid>@foreach ($columns as $share)<w:gridCol w:w="{{ intdiv($textWidth * $share, array_sum($columns)) }}"/>@endforeach</w:tblGrid>
<w:tr><w:trPr><w:cantSplit/><w:tblHeader/></w:trPr>
@foreach (array_keys($columns) as $column)
<w:tc><w:tcPr><w:tcW w:w="0" w:type="auto"/><w:shd w:val="clear" w:color="auto" w:fill="92D050"/><w:vAlign w:val="center"/></w:tcPr>{!! $word->paragraph(__('governorate_letters.pdf.columns.'.$column), bold: true, align: 'center', style: 'LetterCell') !!}</w:tc>
@endforeach
</w:tr>
@foreach ($document->rows as $row)
<w:tr><w:trPr><w:cantSplit/></w:trPr>
@foreach (array_filter([
    [new \Illuminate\Support\HtmlString($ltr->ltr((string) $row['serial'])), true],
    [$row['name'], false],
    [new \Illuminate\Support\HtmlString($ltr->ltr($row['nationalId'])), true],
    [new \Illuminate\Support\HtmlString($ltr->ltr($row['phone'])), true],
    [$row['region'], false],
    [$row['summary'], false],
    $document->hasProposals() ? [$row['proposed'] ?? '', true] : null,
]) as [$text, $nowrap])
<w:tc><w:tcPr><w:tcW w:w="0" w:type="auto"/>@if ($nowrap)<w:noWrap/>@endif<w:vAlign w:val="center"/></w:tcPr>{!! $word->paragraph($text, bold: true, align: 'center', style: 'LetterCell') !!}</w:tc>
@endforeach
</w:tr>
@endforeach
</w:tbl>
