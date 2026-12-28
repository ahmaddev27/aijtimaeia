@include('word.partials.ends', ['start' => 'اليوم : '.$day, 'end' => new \Illuminate\Support\HtmlString('التاريخ : '.$ltr->ltr($date)), 'endIndent' => 0])
{{-- Without a paragraph between them Word joins two tables into one. --}}
{!! $word->space(120) !!}
@include('word.partials.ends', ['start' => $phrases->addresseeSalutation().' '.$data->recipientName, 'end' => $phrases::BLESSING, 'endIndent' => 1134])
@if (trim($data->recipientTitle) !== '')
{!! $word->paragraph($data->recipientTitle, bold: true, align: 'center') !!}
@endif
{!! $word->paragraph($phrases::INDIVIDUAL_GREETING, before: 120) !!}
{!! $word->paragraph($phrases::INDIVIDUAL_SUBJECT, bold: true, align: 'center', style: 'LetterSubject', before: 120) !!}
{!! $word->paragraph($phrases->amountRequest($person), indent: 284, before: 120) !!}
{!! $word->paragraph($phrases->personRequest($person, $reason), align: 'both', indent: 284) !!}
@if ($reason === '')
{!! $word->dottedLine() !!}
{!! $word->dottedLine() !!}
{!! $word->dottedLine() !!}
@endif
{!! $word->paragraph($phrases::CLOSING.' .', bold: true, align: 'center', before: 360, keepNext: true) !!}
