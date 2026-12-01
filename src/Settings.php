<?php

declare(strict_types=1);

namespace UniversalTrackManager;

use InvalidArgumentException;

/** The package configuration, validated. */
final class Settings
{
    private const NAME = '/\A[a-z_][a-z0-9_]*\z/';

    private const RESERVED_CAMPAIGN = ['id', 'sha1', 'gclid_present', 'created_at', 'updated_at'];

    private const RESERVED_VISIT = [
        'id', 'first_pageload', 'last_pageload', 'original_visit_id', 'campaign_id', 'browser_id',
        'ip_v4_address', 'referer', 'viewport_width', 'viewport_height', 'count', 'created_at', 'updated_at',
    ];

    /**
     * @param list<string> $campaignColumns
     * @param list<string> $visitColumns
     */
    public function __construct(
        public readonly bool $trackIps = true,
        public readonly bool $trackUtms = true,
        public readonly bool $trackUserAgent = true,
        public readonly bool $trackHttpReferrer = false,
        public readonly bool $trackClickId = false,
        public readonly array $campaignColumns = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'],
        public readonly array $visitColumns = [],
        public readonly string $tablePrefix = '',
        public readonly ?string $connection = null,
        public readonly string $hashFormat = '3.4',
    ) {
        self::validate('campaign_columns', $campaignColumns, self::RESERVED_CAMPAIGN);
        self::validate('visit_columns', $visitColumns, self::RESERVED_VISIT);

        if (!preg_match('/\A[a-z0-9_]*\z/', $tablePrefix)) {
            throw new InvalidArgumentException("Invalid table_prefix: {$tablePrefix}");
        }

        new CampaignHash($hashFormat); // rejects an unknown format

        if ($trackClickId && !in_array('gclid', $campaignColumns, true)) {
            throw new InvalidArgumentException('track_gclid_present needs "gclid" in campaign_columns');
        }
    }

    /** @param array<string, mixed> $config */
    public static function fromArray(array $config): self
    {
        $defaults = new self();

        return new self(
            trackIps: (bool) ($config['track_ips'] ?? $defaults->trackIps),
            trackUtms: (bool) ($config['track_utms'] ?? $defaults->trackUtms),
            trackUserAgent: (bool) ($config['track_user_agent'] ?? $defaults->trackUserAgent),
            trackHttpReferrer: (bool) ($config['track_http_referrer'] ?? $defaults->trackHttpReferrer),
            trackClickId: (bool) ($config['track_gclid_present'] ?? $defaults->trackClickId),
            campaignColumns: array_values($config['campaign_columns'] ?? $defaults->campaignColumns),
            visitColumns: array_values($config['visit_columns'] ?? $defaults->visitColumns),
            tablePrefix: (string) ($config['table_prefix'] ?? $defaults->tablePrefix),
            connection: $config['connection'] ?? $defaults->connection,
            hashFormat: (string) ($config['hash_format'] ?? $defaults->hashFormat),
        );
    }

    public function table(string $name): string
    {
        return $this->tablePrefix === '' ? $name : "{$this->tablePrefix}_{$name}";
    }

    /** @return list<string> Campaign columns that exist in the database */
    public function storedCampaignColumns(): array
    {
        return array_values(array_diff($this->campaignColumns, ['gclid']));
    }

    public function parameters(string $queryString, string $formBody = ''): CampaignParameters
    {
        return CampaignParameters::fromRequest($this->campaignColumns, $queryString, $formBody);
    }

    /**
     * @param array<mixed> $columns
     * @param list<string> $reserved
     */
    private static function validate(string $key, array $columns, array $reserved): void
    {
        foreach ($columns as $column) {
            if (!is_string($column) || !preg_match(self::NAME, $column) || in_array($column, $reserved, true)) {
                throw new InvalidArgumentException("Invalid name in {$key}: " . var_export($column, true));
            }
        }
    }
}
