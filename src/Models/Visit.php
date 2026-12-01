<?php

declare(strict_types=1);

namespace UniversalTrackManager\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use UniversalTrackManager\CampaignParameters;

/**
 * @property int $id
 * @property ?\Carbon\CarbonInterface $first_pageload
 * @property ?\Carbon\CarbonInterface $last_pageload
 * @property ?int $original_visit_id
 * @property ?int $campaign_id
 * @property ?int $browser_id
 * @property ?string $ip_v4_address Holds IPv4 or IPv6; the name matches the gem
 * @property ?string $referer
 * @property ?int $count
 * @property-read ?Campaign $campaign
 * @property-read ?Browser $browser
 * @property-read ?Visit $originalVisit
 */
class Visit extends TrackingModel
{
    protected const TABLE = 'visits';

    protected $casts = [
        'first_pageload' => 'datetime',
        'last_pageload' => 'datetime',
        'original_visit_id' => 'integer',
        'campaign_id' => 'integer',
        'browser_id' => 'integer',
        'count' => 'integer',
    ];

    public function getFillable(): array
    {
        return [
            'first_pageload', 'last_pageload', 'original_visit_id', 'campaign_id', 'browser_id',
            'ip_v4_address', 'referer', 'viewport_width', 'viewport_height', 'count',
            ...self::settings()->visitColumns,
        ];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }

    /** @return BelongsTo<Browser, $this> */
    public function browser(): BelongsTo
    {
        return $this->belongsTo(Browser::class, 'browser_id');
    }

    /** @return BelongsTo<Visit, $this> */
    public function originalVisit(): BelongsTo
    {
        return $this->belongsTo(self::class, 'original_visit_id');
    }

    public function displayName(): string
    {
        return trim("{$this->ip_v4_address} {$this->browser?->name}");
    }

    /**
     * Whether a request's campaign parameters still describe this visit. Unlike
     * the gem, the click ID is compared only as present or absent, because it is
     * never stored.
     */
    public function matchesCampaign(CampaignParameters $parameters): bool
    {
        $campaign = $this->campaign;

        if ($campaign === null) {
            return !$parameters->anyPresent();
        }

        $settings = self::settings();
        $stored = $campaign->getAttributes();
        $incoming = $parameters->forCampaign();

        foreach ($settings->storedCampaignColumns() as $column) {
            if (self::fit($stored[$column] ?? null) !== self::fit($incoming[$column] ?? null)) {
                return false;
            }
        }

        return !$settings->trackClickId
            || $parameters->hasClickId() === (bool) $campaign->gclid_present;
    }
}
