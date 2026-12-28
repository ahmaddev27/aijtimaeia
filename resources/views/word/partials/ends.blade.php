{{-- One line with a text at each end; a table, because a tab stop of a right-to-left line is measured differently by each program. --}}
<w:tbl><w:tblPr><w:bidiVisual/><w:tblW w:w="{{ $textWidth }}" w:type="dxa"/><w:tblLayout w:type="fixed"/><w:tblCellMar><w:left w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid><w:gridCol w:w="{{ (int) round($textWidth * 0.62) }}"/><w:gridCol w:w="{{ $textWidth - (int) round($textWidth * 0.62) }}"/></w:tblGrid><w:tr>
<w:tc><w:tcPr><w:tcW w:w="{{ (int) round($textWidth * 0.62) }}" w:type="dxa"/></w:tcPr>{!! $word->paragraph($start, bold: true) !!}</w:tc>
<w:tc><w:tcPr><w:tcW w:w="{{ $textWidth - (int) round($textWidth * 0.62) }}" w:type="dxa"/></w:tcPr>{!! $word->paragraph($end, bold: true, align: 'right', endIndent: $endIndent) !!}</w:tc>
</w:tr></w:tbl>
