{{-- The name over the title, centred on each other in one block at the left margin. Like the meta table: no width, align="left", nowrap. One cell, so a page break never parts the two lines. --}}
<table class="signature" align="left">
    <tr>
        <td nowrap>
        @foreach ($lines as $line)
            <div>{{ $line }}</div>
        @endforeach
        </td>
    </tr>
</table>
