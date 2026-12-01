<?php

declare(strict_types=1);

namespace UniversalTrackManager;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use UniversalTrackManager\Models\Browser;
use UniversalTrackManager\Models\Campaign;
use UniversalTrackManager\Models\Visit;

/**
 * Gives each request its visit. A session keeps one visit until the campaign
 * parameters, IP address, browser or external referrer change; the visit is
 * then replaced by a new one linked to the first, which keeps the campaign
 * unless the request names another.
 */
final class Tracker
{
    /** Session key holding the current visit's ID. */
    public const SESSION_KEY = 'utm_visit_id';

    /** Request attribute holding the current visit. */
    public const ATTRIBUTE = 'utm.visit';

    private const IP_LENGTH = 45;

    private const REFERRER_LENGTH = 2048;

    public function __construct(
        private readonly Settings $settings,
        private readonly Campaigns $campaigns,
        private readonly Browsers $browsers,
        private readonly VisitColumns $columns,
    ) {
    }

    /** The request must have a session. */
    public function track(Request $request): Visit
    {
        $parameters = $this->settings->parameters($this->queryString($request), $this->formBody($request));
        $id = $request->session()->get(self::SESSION_KEY);
        $existing = $id === null ? null : Visit::query()->find($id);

        if ($existing === null) {
            $visit = $this->start($request, $parameters);
        } elseif ($this->hasChanged($existing, $request, $parameters)) {
            $visit = $this->start($request, $parameters, $existing);
        } else {
            $visit = $this->touch($existing);
        }

        $request->session()->put(self::SESSION_KEY, $visit->id);
        $request->attributes->set(self::ATTRIBUTE, $visit);

        $values = $this->columns->valuesFor($request, $this->settings->visitColumns);
        if ($values !== []) {
            $visit->fill($values)->save();
        }

        return $visit;
    }

    private function hasChanged(Visit $visit, Request $request, CampaignParameters $parameters): bool
    {
        if ($this->settings->trackUtms && $parameters->anyPresent() && !$visit->matchesCampaign($parameters)) {
            return true;
        }

        if ($visit->ip_v4_address !== $this->ip($request)) {
            return true;
        }

        if ($visit->browser !== null
            && Browser::fit($visit->browser->name) !== $this->userAgent($request)) {
            return true;
        }

        $referrer = $this->externalReferrer($request);

        return $referrer !== null && $referrer !== $visit->referer;
    }

    private function start(Request $request, CampaignParameters $parameters, ?Visit $previous = null): Visit
    {
        $now = Carbon::now();

        return Visit::query()->create([
            'first_pageload' => $now,
            'last_pageload' => $now,
            'original_visit_id' => $previous === null ? null : $previous->original_visit_id ?? $previous->id,
            'count' => $previous === null ? 1 : ($previous->count ?? 1) + 1,
            'ip_v4_address' => $this->ip($request),
            'campaign_id' => $this->campaignFor($parameters, $previous)?->id,
            'browser_id' => $this->browsers->findOrCreate($request->userAgent())?->id,
            'referer' => $this->externalReferrer($request),
        ]);
    }

    /**
     * A replacement visit keeps the previous campaign unless the request brings
     * parameters of its own, so that a change of network or browser does not
     * lose the attribution.
     */
    private function campaignFor(CampaignParameters $parameters, ?Visit $previous): ?Campaign
    {
        if ($this->settings->trackUtms && !$parameters->anyPresent() && $previous?->campaign !== null) {
            return $previous->campaign;
        }

        return $this->campaigns->findOrCreate($parameters);
    }

    /** Records the page load. As in the gem, updated_at is left alone. */
    private function touch(Visit $visit): Visit
    {
        $visit->timestamps = false;
        $visit->last_pageload = Carbon::now();
        $visit->save();
        $visit->timestamps = true;

        return $visit;
    }

    private function ip(Request $request): ?string
    {
        $ip = $this->settings->trackIps ? $request->ip() : null;

        return $ip === null ? null : Text::clean($ip, self::IP_LENGTH);
    }

    private function userAgent(Request $request): ?string
    {
        $agent = $this->settings->trackUserAgent ? $request->userAgent() : null;

        return $agent === null ? null : Browsers::normalize($agent);
    }

    /** The referrer, if referrers are tracked and it is on another host. */
    private function externalReferrer(Request $request): ?string
    {
        if (!$this->settings->trackHttpReferrer) {
            return null;
        }

        $referrer = (string) $request->headers->get('referer');
        if ($referrer === '') {
            return null;
        }

        $host = parse_url($referrer, PHP_URL_HOST);
        if (is_string($host) && strcasecmp($host, $request->getHost()) === 0) {
            return null;
        }

        return Text::clean($referrer, self::REFERRER_LENGTH);
    }

    /** Unaltered: Symfony's getQueryString() would reorder and re-encode it. */
    private function queryString(Request $request): string
    {
        return (string) $request->server->get('QUERY_STRING', '');
    }

    private function formBody(Request $request): string
    {
        $type = (string) $request->headers->get('content-type');

        return str_starts_with(strtolower($type), 'application/x-www-form-urlencoded')
            ? (string) $request->getContent()
            : '';
    }
}
