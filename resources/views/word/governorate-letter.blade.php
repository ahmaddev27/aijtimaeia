<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">
<w:body>
@include('word.partials.letterhead')
@foreach (['date' => $date, 'number' => $document->letterNumber] as $label => $value)
{!! $word->paragraph(new \Illuminate\Support\HtmlString(e(__('governorate_letters.pdf.'.$label)).' : '.$ltr->ltr($value)), bold: true, indent: (int) round($textWidth * 0.66)) !!}
@endforeach
{!! $word->paragraph(__('governorate_letters.pdf.from', ['governorate' => $document->governorate]), bold: true, before: 120) !!}
{!! $word->paragraph(__('governorate_letters.pdf.to'), bold: true) !!}
{!! $word->paragraph(__('governorate_letters.pdf.subject'), bold: true, align: 'center', style: 'LetterSubject', before: 120) !!}
{!! $word->paragraph($request, align: 'both', before: 120) !!}
@if ($document->note)
{!! $word->paragraph(__('governorate_letters.pdf.note').' : '.$document->note, before: 120) !!}
@endif
@include('word.partials.governorate-letter-names')
@if ($document->hasProposals())
{!! $word->paragraph(__('governorate_letters.proposal.total').' : '.$document->totalLine(), bold: true, before: 120) !!}
@endif
{!! $word->paragraph($document->accountName, bold: true, align: 'right', before: 600) !!}
@include('word.partials.section')
</w:body>
</w:document>
