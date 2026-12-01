<?php

declare(strict_types=1);

namespace UniversalTrackManager;

/** Makes untrusted request data safe to store. */
final class Text
{
    /** Valid UTF-8 without NUL, cut to a number of characters. */
    public static function clean(string $value, int $length): string
    {
        return mb_substr(str_replace("\0", '', mb_scrub($value, 'UTF-8')), 0, $length, 'UTF-8');
    }
}
