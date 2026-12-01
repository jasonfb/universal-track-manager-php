<?php

declare(strict_types=1);

namespace UniversalTrackManager;

use Illuminate\Database\Eloquent\Builder;
use UniversalTrackManager\Models\Campaign;

/** Finds the campaign for a request, creating it the first time it is seen. */
final class Campaigns
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function findOrCreate(CampaignParameters $parameters): ?Campaign
    {
        if (!$this->settings->trackUtms) {
            return null;
        }

        return $this->find($parameters) ?? $this->create($parameters);
    }

    /**
     * Searches every Ruby hash format. The oldest match wins, so that history
     * split across formats stops growing.
     */
    public function find(CampaignParameters $parameters): ?Campaign
    {
        $query = Campaign::query()
            ->whereIn('sha1', CampaignHash::candidates($parameters->forCampaign()));

        if ($this->settings->trackClickId && $parameters->hasClickId()) {
            $query->where('gclid_present', true);
        } else {
            // The gem stores NULL when click tracking was never configured.
            $query->where(static fn (Builder $where) => $where
                ->where('gclid_present', false)
                ->orWhereNull('gclid_present'));
        }

        return $query->orderBy('id')->first();
    }

    private function create(CampaignParameters $parameters): Campaign
    {
        $values = $parameters->forCampaign();

        return Campaign::query()->create([
            // Values are cut to fit their columns; the hash covers them in full.
            ...array_map(Campaign::fit(...), $values),
            'sha1' => (new CampaignHash($this->settings->hashFormat))->hash($values),
            'gclid_present' => $this->settings->trackClickId ? $parameters->hasClickId() : null,
        ]);
    }
}
