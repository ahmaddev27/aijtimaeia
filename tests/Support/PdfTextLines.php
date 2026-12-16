<?php

namespace Tests\Support;

final class PdfTextLines
{
    /**
     * The x position of every text run in the PDF, grouped by baseline, top line first.
     *
     * @return list<list<float>>
     */
    public static function of(string $pdf): array
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
        $lines = [];
        foreach ($streams[1] as $stream) {
            $content = @gzuncompress($stream);
            if ($content === false) {
                continue;
            }
            preg_match_all('/BT ([\d.]+) ([\d.]+) Td/', $content, $runs, PREG_SET_ORDER);
            foreach ($runs as [, $x, $y]) {
                $lines[sprintf('%.1f', $y)][] = (float) $x;
            }
        }

        return array_values($lines);
    }
}
