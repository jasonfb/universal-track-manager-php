<?php

declare(strict_types=1);

namespace UniversalTrackManager;

use UniversalTrackManager\Models\Browser;

/** Finds the browser row for a user agent, creating it the first time. */
final class Browsers
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function findOrCreate(?string $userAgent): ?Browser
    {
        if (!$this->settings->trackUserAgent || $userAgent === null) {
            return null;
        }

        $name = self::normalize($userAgent);

        return Browser::query()->where('name', $name)->orderBy('id')->first()
            ?? Browser::query()->create(['name' => $name]);
    }

    /** A request header as it is stored: valid UTF-8 that fits the column. */
    public static function normalize(string $userAgent): string
    {
        return Browser::fit(str_replace("\0", '', mb_scrub($userAgent, 'UTF-8')));
    }
}
