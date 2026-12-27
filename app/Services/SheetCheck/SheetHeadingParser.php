<?php

namespace App\Services\SheetCheck;

use App\Services\Import\CaseStudies\CaseImportConverter;
use App\Support\ArabicNormalizer;

/**
 * Reads the words of a heading. Every comparison is between whole words after ArabicNormalizer::forSearch, so «ام» never
 * matches inside «الكامل».
 */
final class SheetHeadingParser
{
    private const NAME_WORDS = ['اسم', 'الاسم', 'أسماء', 'الأسماء'];

    /** @var array<string, string> phrase => its search form: the same lists are compared with every row of the sheet */
    private array $forms = [];

    public function shown(mixed $cell): string
    {
        return trim(CaseImportConverter::shown($cell) ?? '');
    }

    public function key(mixed $cell): string
    {
        return ArabicNormalizer::forSearch($this->shown($cell));
    }

    /** @param  array<int, string>  $phrases */
    public function isOneOf(string $key, array $phrases): bool
    {
        return $key !== '' && in_array($key, $this->forms($phrases), true);
    }

    /** @param  array<int, string>  $phrases */
    public function holds(string $key, array $phrases): bool
    {
        return array_any($this->forms($phrases), fn (string $form): bool => str_contains(" {$key} ", " {$form} "));
    }

    /** @param  array<int, string>  $phrases */
    public function beginsWith(string $key, array $phrases): bool
    {
        return array_any($this->forms($phrases), fn (string $form): bool => str_starts_with("{$key} ", "{$form} "));
    }

    public function saysName(string $key): bool
    {
        return $this->holds($key, self::NAME_WORDS);
    }

    /** @param  array<int, string>  $words */
    public function saysOnly(string $key, array $words): bool
    {
        return $key !== '' && $this->unknown($key, $words) === [];
    }

    /**
     * @param  array<int, string>  $known
     * @return list<string> the words of the heading that are none of these, in their order
     */
    public function unknown(string $key, array $known): array
    {
        return $key === '' ? [] : array_values(array_diff(explode(' ', $key), $this->forms($known)));
    }

    /**
     * @param  array<int, string>  $phrases
     * @return array<int, string>
     */
    public function forms(array $phrases): array
    {
        return array_map(fn (string $phrase): string => $this->forms[$phrase] ??= ArabicNormalizer::forSearch($phrase), $phrases);
    }

    /**
     * @param  array<int, string>  $words
     * @return list<string> each word with «ال» and without it
     */
    public function bothForms(array $words): array
    {
        $forms = [];
        foreach ($this->forms($words) as $word) {
            $bare = (string) preg_replace('/^ال(?=\p{L}{2})/u', '', $word);
            array_push($forms, $bare, "ال{$bare}");
        }

        return $forms;
    }
}
