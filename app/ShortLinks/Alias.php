<?php

namespace App\ShortLinks;

/**
 * Aliases are 4–40 lowercase letters, digits and dashes. They do not start or
 * end with a dash. Generated aliases avoid characters that are easy to misread.
 */
class Alias
{
    public const PATTERN = '/^[a-z0-9][a-z0-9-]{2,38}[a-z0-9]$/';

    public const GENERATED_LENGTH = 7;

    public const GENERATE_ATTEMPTS = 5;

    /** Tests replace the generator to force collisions. */
    public static ?\Closure $generator = null;

    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    public static function normalize(?string $alias): string
    {
        return strtolower(trim((string) $alias));
    }

    public static function isValid(string $alias): bool
    {
        return (bool) preg_match(self::PATTERN, $alias);
    }

    public static function random(): string
    {
        if (self::$generator) {
            return (self::$generator)();
        }

        $alias = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < self::GENERATED_LENGTH; $i++) {
            $alias .= self::ALPHABET[random_int(0, $max)];
        }

        return $alias;
    }
}
