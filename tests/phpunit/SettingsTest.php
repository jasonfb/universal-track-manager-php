<?php

namespace UniversalTrackManager\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use UniversalTrackManager\Settings;

class SettingsTest extends TestCase
{
    public function test_defaults_match_the_gem(): void
    {
        $settings = $this->settings();

        $this->assertTrue($settings->trackIps);
        $this->assertTrue($settings->trackUtms);
        $this->assertTrue($settings->trackUserAgent);
        $this->assertFalse($settings->trackHttpReferrer);
        $this->assertFalse($settings->trackClickId);
        $this->assertSame('visits', $settings->table('visits'));
    }

    public function test_table_prefix(): void
    {
        $this->configure(['table_prefix' => 'utm']);

        $this->assertSame('utm_visits', $this->settings()->table('visits'));
    }

    public function test_gclid_is_never_a_stored_column(): void
    {
        $settings = new Settings(campaignColumns: ['utm_source', 'gclid']);

        $this->assertSame(['utm_source'], $settings->storedCampaignColumns());
    }

    #[DataProvider('invalid')]
    public function test_rejects_invalid_config(array $config): void
    {
        $this->expectException(InvalidArgumentException::class);

        Settings::fromArray($config);
    }

    public static function invalid(): array
    {
        return [
            'reserved campaign column' => [['campaign_columns' => ['sha1']]],
            'reserved visit column' => [['visit_columns' => ['campaign_id']]],
            'unsafe column name' => [['campaign_columns' => ['utm-source']]],
            'unsafe prefix' => [['table_prefix' => 'a b']],
            'unknown hash format' => [['hash_format' => '2.7']],
            'click tracking without gclid' => [['track_gclid_present' => true]],
        ];
    }
}
