<?php

namespace App\Services\Pdf;

use Mpdf\Mpdf;

/**
 * An Mpdf that remembers the asked style when the font has no file for it.
 *
 * Without a bold file mPDF thickens the regular one, but it then notes the style of the file it found, not the asked one,
 * and the next nested tag starts from that note. It wraps every Arabic run in such a tag itself (autoScriptToLang),
 * so a bold Arabic name would print as plain text.
 */
final class StyleKeepingMpdf extends Mpdf
{
    /**
     * @param  string  $family
     * @param  string  $style
     * @param  float  $size
     * @param  bool  $write
     * @param  bool  $forcewrite
     */
    public function SetFont($family, $style = '', $size = 0, $write = true, $forcewrite = false): string
    {
        $chosenFamily = parent::SetFont($family, $style, $size, $write, $forcewrite);
        $this->currentfontstyle = strtoupper((string) $style);

        return (string) $chosenFamily;
    }
}
