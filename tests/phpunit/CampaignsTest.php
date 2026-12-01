<?php

namespace UniversalTrackManager\Tests;

use UniversalTrackManager\CampaignHash;
use UniversalTrackManager\Campaigns;
use UniversalTrackManager\Models\Campaign;

class CampaignsTest extends TestCase
{
    private function campaign(string $query): ?Campaign
    {
        return $this->app->make(Campaigns::class)->findOrCreate($this->settings()->parameters($query));
    }

    public function test_creates_once_and_reuses(): void
    {
        $this->install();

        $first = $this->campaign('utm_source=google&utm_medium=cpc');
        $again = $this->campaign('utm_medium=cpc&utm_source=google&page=2');

        $this->assertSame($first->id, $again->id);
        $this->assertSame('google', $first->utm_source);
        $this->assertNull($first->fresh()->gclid_present);
        $this->assertSame(1, Campaign::query()->count());
    }

    public function test_no_parameters_is_its_own_campaign(): void
    {
        $this->install();

        $this->assertSame($this->campaign('')->id, $this->campaign('page=2')->id);
    }

    public function test_empty_and_bare_parameters_are_distinct(): void
    {
        $this->install();

        $ids = [
            $this->campaign('')->id,
            $this->campaign('utm_source=')->id,
            $this->campaign('utm_source')->id,
        ];

        $this->assertCount(3, array_unique($ids));
    }

    public function test_finds_rows_written_by_every_ruby_format(): void
    {
        $this->createRailsTables();
        $this->install();

        foreach (['3.0', '3.2', '3.4'] as $ruby) {
            $fixture = json_decode(file_get_contents(__DIR__ . "/../fixtures/ruby-{$ruby}.json"), true);
            // Real Ruby hashes, for cases that use only the default columns.
            $cases = array_slice(array_filter(
                $fixture['cases'],
                fn (array $case): bool => $case['params'] !== []
                    && !in_array('fbclid', array_column($case['params'], 0), true),
            ), 0, 25);

            foreach ($cases as $case) {
                $pairs = array_map(
                    fn (array $p): string => $p[1] === null ? $p[0] : $p[0] . '=' . rawurlencode($p[1]),
                    $case['params'],
                );
                $query = implode('&', $pairs);
                if (str_contains($query, '%00')) {
                    continue; // the database cannot hold NUL
                }
                $existing = Campaign::query()->create(['sha1' => $case['sha1']]);

                $this->assertSame($existing->id, $this->campaign($query)->id, "Ruby {$ruby}: {$query}");
                $existing->delete();
            }
        }
    }

    public function test_the_oldest_of_two_formats_wins(): void
    {
        $this->install();
        $values = ['utm_source' => 'x'];
        $old = Campaign::query()->create(['utm_source' => 'x', 'sha1' => (new CampaignHash('3.2'))->hash($values)]);
        Campaign::query()->create(['utm_source' => 'x', 'sha1' => (new CampaignHash('3.4'))->hash($values)]);

        $this->assertSame($old->id, $this->campaign('utm_source=x')->id);
    }

    public function test_writes_the_configured_format(): void
    {
        $this->configure(['hash_format' => '3.2']);
        $this->install();

        $this->assertSame(sha1('[{:utm_source=>"x"}]'), $this->campaign('utm_source=x')->sha1);
    }

    public function test_click_tracking_separates_campaigns_without_storing_the_id(): void
    {
        $this->configure(['track_gclid_present' => true, 'campaign_columns' => ['utm_source', 'gclid']]);
        $this->install();

        $plain = $this->campaign('utm_source=x');
        $clicked = $this->campaign('utm_source=x&gclid=abc');

        $this->assertNotSame($plain->id, $clicked->id);
        $this->assertSame($clicked->id, $this->campaign('utm_source=x&gclid=other')->id);
        $this->assertFalse($plain->fresh()->gclid_present);
        $this->assertTrue($clicked->fresh()->gclid_present);
        $this->assertSame($plain->sha1, $clicked->sha1);
    }

    public function test_click_tracking_still_matches_legacy_null(): void
    {
        $this->install();
        $legacy = $this->campaign('utm_source=x');
        $this->configure(['track_gclid_present' => true, 'campaign_columns' => ['utm_source', 'gclid']]);

        $this->assertSame($legacy->id, $this->campaign('utm_source=x')->id);
    }

    public function test_long_values_are_cut_but_hashed_in_full(): void
    {
        $this->install();
        $prefix = str_repeat('é', 300);

        $a = $this->campaign('utm_source=' . rawurlencode($prefix . 'a'));
        $b = $this->campaign('utm_source=' . rawurlencode($prefix . 'b'));

        $this->assertSame(255, mb_strlen($a->fresh()->utm_source));
        $this->assertNotSame($a->id, $b->id);
        $this->assertSame($a->id, $this->campaign('utm_source=' . rawurlencode($prefix . 'a'))->id);
    }

    public function test_custom_campaign_column(): void
    {
        $this->configure(['campaign_columns' => ['utm_source', 'fbclid']]);
        $this->install();

        $this->assertSame('f1', $this->campaign('fbclid=f1')->fresh()->getAttribute('fbclid'));
    }

    public function test_returns_nothing_when_utm_tracking_is_off(): void
    {
        $this->configure(['track_utms' => false]);
        $this->install();

        $this->assertNull($this->campaign('utm_source=x'));
        $this->assertSame(0, Campaign::query()->count());
    }
}
