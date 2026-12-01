<?php

declare(strict_types=1);

namespace UniversalTrackManager\Models;

/**
 * A distinct user agent string.
 *
 * @property int $id
 * @property ?string $name
 */
class Browser extends TrackingModel
{
    protected const TABLE = 'browsers';

    protected $fillable = ['name'];
}
