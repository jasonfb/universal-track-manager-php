<?php

declare(strict_types=1);

namespace UniversalTrackManager\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use UniversalTrackManager\Settings;

/**
 * Shared behaviour: configurable table names, and timestamps kept in UTC as
 * Rails stores them, whatever the application's time zone is.
 */
abstract class TrackingModel extends Model
{
    protected const TABLE = '';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    public function getTable(): string
    {
        return self::settings()->table(static::TABLE);
    }

    public function getConnectionName()
    {
        return self::settings()->connection ?? parent::getConnectionName();
    }

    public function fromDateTime($value)
    {
        return empty($value)
            ? $value
            : $this->asDateTime($value)->copy()->setTimezone('UTC')->format($this->getDateFormat());
    }

    protected function asDateTime($value): CarbonInterface
    {
        // A bare database value carries no zone: it is UTC.
        if (is_string($value) && preg_match('/\A\d{4}-\d\d-\d\d \d\d:\d\d:\d\d(\.\d+)?\z/', $value)) {
            return Date::parse($value, 'UTC');
        }

        return parent::asDateTime($value);
    }

    protected static function settings(): Settings
    {
        return app(Settings::class);
    }

    /** Cuts a string to what a string column holds. */
    public static function fit(?string $value): ?string
    {
        return $value === null ? null : mb_substr($value, 0, 255, 'UTF-8');
    }
}
