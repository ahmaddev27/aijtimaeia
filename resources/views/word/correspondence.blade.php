<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">
<w:body>
@include('word.partials.letterhead')
@if ($isGroup)
@include('word.partials.correspondence-group')
@else
@include('word.partials.correspondence-individual')
@endif
@foreach ([$data->signatoryName, $data->signatoryTitle] as $index => $line)
{!! $word->paragraph($line, bold: true, align: 'center', indent: (int) round($textWidth * 0.5), before: $index === 0 ? 600 : 0, keepNext: $index === 0) !!}
@endforeach
@include('word.partials.section')
</w:body>
</w:document>
