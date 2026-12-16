<?php

namespace Tests\Support;

final class PdfTextLines
{
    /** What mPDF writes before a run it thickens itself: fill and stroke, with round ends and corners. */
    private const BOLD_RUN = ' 2 Tr 1 J 1 j ';

    /**
     * The x position of every text run in the PDF, grouped by baseline, top line first.
     *
     * @return list<list<float>>
     */
    public static function of(string $pdf): array
    {
        $lines = [];
        foreach (self::contents($pdf) as $content) {
            preg_match_all('/BT ([\d.]+) ([\d.]+) Td/', $content, $runs, PREG_SET_ORDER);
            foreach ($runs as [, $x, $y]) {
                $lines[sprintf('%.1f', $y)][] = (float) $x;
            }
        }

        return array_values($lines);
    }

    /** How many text runs of the PDF are drawn in bold. */
    public static function boldRuns(string $pdf): int
    {
        return substr_count(implode('', self::contents($pdf)), self::BOLD_RUN);
    }

    /** @return list<string> the uncompressed streams of the PDF */
    private static function contents(string $pdf): array
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);

        return array_values(array_filter(array_map(fn (string $stream): string|false => @gzuncompress($stream), $streams[1]), is_string(...)));
    }
}
