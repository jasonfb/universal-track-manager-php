<?php

declare(strict_types=1);

namespace UniversalTrackManager;

/**
 * The campaign parameters on a request, selected the way the Ruby gem selects
 * them on Rails 8.1, so that the campaign hash comes out the same.
 *
 * Parse the raw query string. Do not use $_GET or a framework's input bag:
 * PHP renames "utm.source" to "utm_source", and Laravel turns "" into null.
 *
 *   utm_source=a   "a"
 *   utm_source=    ""
 *   utm_source     null (Ruby nil)
 *   utm_source[]=a left out (not a scalar)
 *
 * Rails answers 400 to a malformed query string. This class never fails: it
 * leaves out a campaign column it cannot read and keeps the others.
 */
final class CampaignParameters
{
    private const CLICK_ID = 'gclid';

    /** Ruby's [[:space:]], which decides what Rails treats as blank. */
    private const BLANK = '/\A[\x{09}-\x{0D}\x{20}\x{85}\x{A0}\x{1680}\x{2000}-\x{200A}'
        . '\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}]*\z/u';

    /** @param array<string, ?string> $values */
    private function __construct(private readonly array $values)
    {
    }

    /**
     * @param list<string> $columns     Configured campaign columns
     * @param string       $queryString Raw, still percent-encoded query string
     * @param string       $formBody    Raw application/x-www-form-urlencoded body
     */
    public static function fromRequest(array $columns, string $queryString, string $formBody = ''): self
    {
        // As in Rails, a key in the query string overrides the same key in the body.
        $found = array_replace(
            self::read($columns, $formBody),
            self::read($columns, $queryString),
        );

        return new self(array_filter($found, static fn (mixed $value): bool => $value !== false));
    }

    /** @return array<string, ?string> Every campaign parameter, gclid included */
    public function all(): array
    {
        return $this->values;
    }

    /**
     * What gets hashed and stored on a campaign. The click ID is never stored.
     *
     * @return array<string, ?string>
     */
    public function forCampaign(): array
    {
        return array_diff_key($this->values, [self::CLICK_ID => true]);
    }

    public function anyPresent(): bool
    {
        foreach ($this->values as $value) {
            if (self::isPresent($value)) {
                return true;
            }
        }

        return false;
    }

    /** True only when "gclid" is a configured column and the request has a value. */
    public function hasClickId(): bool
    {
        return self::isPresent($this->values[self::CLICK_ID] ?? null);
    }

    public static function isPresent(?string $value): bool
    {
        return $value !== null && preg_match(self::BLANK, $value) !== 1;
    }

    /**
     * @param  list<string> $columns
     * @return array<string, string|null|false> false marks a column that is in
     *         the input but unusable, so that it still overrides the body
     */
    private static function read(array $columns, string $encoded): array
    {
        $wanted = array_flip($columns);
        $found = [];

        // Rails splits on "&" only, and skips spaces that follow it.
        foreach (preg_split('/& */', $encoded) as $pair) {
            [$rawName, $rawValue] = explode('=', $pair, 2) + [1 => null];

            $name = self::decode($rawName);
            if ($name === null) {
                continue;
            }

            if (isset($wanted[$name])) {
                // The last occurrence wins.
                $found[$name] = $rawValue === null ? null : (self::decode($rawValue) ?? false);
                continue;
            }

            // "column[...]" turns the column into an array or hash. A lone
            // trailing "[" is just part of an unrelated name.
            $bracket = $name === '' ? false : strpos($name, '[', 1);
            if ($bracket !== false && substr($name, $bracket) !== '[') {
                $column = substr($name, 0, $bracket);
                if (isset($wanted[$column])) {
                    $found[$column] = false;
                }
            }
        }

        return $found;
    }

    /** Null for anything Rails or the database would reject. */
    private static function decode(string $encoded): ?string
    {
        if (preg_match('/%(?![0-9A-Fa-f]{2})/', $encoded)) {
            return null;
        }

        $decoded = urldecode($encoded);

        return mb_check_encoding($decoded, 'UTF-8') && !str_contains($decoded, "\0")
            ? $decoded
            : null;
    }
}
