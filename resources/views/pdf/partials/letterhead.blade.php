@if ($letterhead->image)
    <div class="letterhead" style="text-align: center; margin-bottom: 4mm;"><img src="{{ $letterhead->image }}" style="width: {{ $letterhead->widthMm }}mm; height: {{ $letterhead->heightMm }}mm;"></div>
@else
    <div class="letterhead" style="height: {{ $letterhead->heightMm }}mm;"></div>
@endif
