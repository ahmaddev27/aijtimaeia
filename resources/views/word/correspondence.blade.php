<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">
<w:body>
@if ($letterhead->image)
<w:p><w:pPr><w:bidi/><w:spacing w:after="120" w:line="240" w:lineRule="auto"/><w:jc w:val="center"/></w:pPr><w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="{{ $pictureWidth }}" cy="{{ $pictureHeight }}"/><wp:docPr id="1" name="Letterhead"/><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="1" name="Letterhead"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="rIdPicture"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="{{ $pictureWidth }}" cy="{{ $pictureHeight }}"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>
@else
{!! $word->space($letterheadTwips) !!}
@endif
@if ($isGroup)
@include('word.partials.correspondence-group')
@else
@include('word.partials.correspondence-individual')
@endif
@foreach ([$data->signatoryName, $data->signatoryTitle] as $index => $line)
{!! $word->paragraph($line, bold: true, align: 'center', indent: (int) round($textWidth * 0.5), before: $index === 0 ? 600 : 0, keepNext: $index === 0) !!}
@endforeach
<w:sectPr><w:pgSz w:w="{{ $pageWidth }}" w:h="{{ $pageHeight }}"/><w:pgMar w:top="850" w:right="{{ $sideMargin }}" w:bottom="850" w:left="{{ $sideMargin }}" w:header="425" w:footer="425" w:gutter="0"/><w:bidi/></w:sectPr>
</w:body>
</w:document>
