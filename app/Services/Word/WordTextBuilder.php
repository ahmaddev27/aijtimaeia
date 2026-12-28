<?php

namespace App\Services\Word;

use Illuminate\Support\HtmlString;

/**
 * The right-to-left paragraphs of a Word file. It takes the sentences of the PDF letters as they are, so both files
 * always say the same: of their markup only bold, underline and the left-to-right numbers are known.
 *
 * In a right-to-left paragraph Word reads «left» as the start of the line, which is the right side of the page.
 */
final class WordTextBuilder
{
    /** Characters that XML does not allow, whatever their escaping. */
    private const NOT_XML = '/[\x{0}-\x{8}\x{B}\x{C}\x{E}-\x{1F}\x{FFFE}\x{FFFF}]/u';

    /**
     * @param  'left'|'right'|'center'|'both'  $align
     * @param  int  $indent  twips from the start of the line
     * @param  int  $endIndent  twips from its end
     */
    public function paragraph(
        HtmlString|string $text,
        bool $bold = false,
        string $align = 'left',
        string $style = 'Normal',
        int $indent = 0,
        int $before = 0,
        bool $keepNext = false,
        int $endIndent = 0,
    ): HtmlString {
        return new HtmlString(sprintf(
            '<w:p><w:pPr><w:pStyle w:val="%s"/>%s<w:bidi/><w:spacing w:before="%d"/><w:ind w:left="%d" w:right="%d"/><w:jc w:val="%s"/></w:pPr>%s</w:p>',
            $style,
            $keepNext ? '<w:keepNext/>' : '',
            $before,
            $indent,
            $endIndent,
            $align,
            $this->runs($text, $bold),
        ));
    }

    /** An empty line to be filled by pen. */
    public function dottedLine(): HtmlString
    {
        return new HtmlString('<w:p><w:pPr><w:pBdr><w:bottom w:val="dotted" w:sz="6" w:space="1" w:color="000000"/><w:between w:val="dotted" w:sz="6" w:space="1" w:color="000000"/></w:pBdr><w:bidi/></w:pPr></w:p>');
    }

    /** Space of an exact height, for the pre-printed letterhead. */
    public function space(int $twips): HtmlString
    {
        return new HtmlString(sprintf('<w:p><w:pPr><w:bidi/><w:spacing w:before="0" w:after="0" w:line="%d" w:lineRule="exact"/></w:pPr></w:p>', $twips));
    }

    private function runs(HtmlString|string $text, bool $bold): string
    {
        $html = $text instanceof HtmlString ? $text->toHtml() : e($text);
        $depth = ['strong' => $bold ? 1 : 0, 'u' => 0, 'span' => 0];
        $runs = '';

        foreach (preg_split('/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $piece) {
            if (preg_match('/^<(\/?)(strong|u|span)\b/', $piece, $tag) === 1) {
                $depth[$tag[2]] += $tag[1] === '/' ? -1 : 1;

                continue;
            }

            $runs .= $this->run($piece, $depth['strong'] > 0, $depth['u'] > 0, $depth['span'] > 0);
        }

        return $runs;
    }

    private function run(string $escaped, bool $bold, bool $underlined, bool $leftToRight): string
    {
        $text = html_entity_decode($escaped, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return sprintf(
            '<w:r><w:rPr>%s%s%s</w:rPr><w:t xml:space="preserve">%s</w:t></w:r>',
            $bold ? '<w:b/><w:bCs/>' : '',
            $underlined ? '<w:u w:val="single"/>' : '',
            $leftToRight ? '' : '<w:rtl/>',
            htmlspecialchars((string) preg_replace(self::NOT_XML, '', $text), ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8'),
        );
    }
}
