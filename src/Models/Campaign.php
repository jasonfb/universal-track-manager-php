<?php

declare(strict_types=1);

namespace UniversalTrackManager\Models;

/**
 * A distinct combination of campaign parameters.
 *
 * @property int $id
 * @property ?string $sha1
 * @property ?bool $gclid_present
 */
class Campaign extends TrackingModel
{
    protected const TABLE = 'campaigns';

    protected $casts = ['gclid_present' => 'boolean'];

    public function getFillable(): array
    {
        return [...self::settings()->storedCampaignColumns(), 'sha1', 'gclid_present'];
    }
}
