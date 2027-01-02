<?php

namespace App\Support;

/**
 * Council membership is a role, but staff read it as «المهمة»: one place for the task's name and for putting the role
 * next to a person's own task.
 */
final class CouncilMembership
{
    public const TITLE = 'عضو مجلس تنظيمي';

    private const SEPARATOR = '، ';

    /** @param  array<int, string>  $tasks  the org task lookup map */
    public static function taskIdIn(array $tasks): ?int
    {
        $wanted = ArabicNormalizer::forSearch(self::TITLE);

        foreach ($tasks as $id => $name) {
            if (ArabicNormalizer::forSearch($name) === $wanted) {
                return $id;
            }
        }

        return null;
    }

    /**
     * The task with the council role titles after it; words that are already there are not repeated.
     *
     * @param  array<array-key, string|null>  $roleTitles
     */
    public static function label(?string $task, array $roleTitles): ?string
    {
        $parts = [];

        foreach ([$task, ...array_values($roleTitles)] as $text) {
            if (filled($text)) {
                $parts[ArabicNormalizer::forSearch($text)] ??= $text;
            }
        }

        return $parts === [] ? null : implode(self::SEPARATOR, $parts);
    }
}
