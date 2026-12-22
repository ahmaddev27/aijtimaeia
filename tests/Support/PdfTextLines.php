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
        // Only the single "\n" mPDF writes before endstream may be dropped: a "\r?" here also ate a compressed
        // stream's last byte whenever it was 0x0D (about 1 in 256, varying with the random fake ids), so the
        // stream no longer inflated and the page text vanished.
        preg_match_all('/stream\r?\n(.*?)\nendstream/s', $pdf, $streams);

        return array_values(array_filter(array_map(fn (string $stream): string|false => @gzuncompress($stream), $streams[1]), is_string(...)));
    }
}
