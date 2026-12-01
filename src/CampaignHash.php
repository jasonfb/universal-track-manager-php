<?php

declare(strict_types=1);

namespace UniversalTrackManager;

use InvalidArgumentException;

/**
 * Reproduces the campaigns.sha1 value written by the Ruby gem, which is the
 * SHA1 of Ruby's Array#to_s over one-key hashes sorted by parameter name.
 *
 * The output depends on the Ruby version that wrote the row:
 *   - 3.4+  prints {utm_source: "x"}; older versions print {:utm_source=>"x"}
 *   - 3.2+  uses Unicode 15; 3.0 and 3.1 use Unicode 13
 *
 * Printability comes from tables generated from Ruby, not from PCRE, so the
 * result does not change with the host's PHP or PCRE build.
 */
final class CampaignHash
{
    /** Ruby version family => [legacy hash syntax, Unicode table] */
    private const FORMATS = [
        '3.4' => [false, '15.0.0'],
        '3.2' => [true, '15.0.0'],
        '3.0' => [true, '13.0.0'],
    ];

    private const ESCAPES = [
        '"' => '\\"', '\\' => '\\\\', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t',
        "\f" => '\\f', "\v" => '\\v', "\x08" => '\\b', "\x07" => '\\a', "\x1B" => '\\e',
    ];

    /** @var array<string, list<array{int, int}>> */
    private static array $tables = [];

    private readonly bool $legacy;
    private readonly string $unicode;

    public function __construct(public readonly string $ruby = '3.4')
    {
        if (!isset(self::FORMATS[$ruby])) {
            throw new InvalidArgumentException("Unknown Ruby format: {$ruby}");
        }
        [$this->legacy, $this->unicode] = self::FORMATS[$ruby];
    }

    /**
     * Every hash a given parameter set could be stored under, newest format
     * first. Use for lookups against tables with a mixed Ruby history, e.g.
     * WHERE sha1 IN (...) AND gclid_present = ?
     *
     * @param array<string, ?string> $params
     * @return list<string>
     */
    public static function candidates(array $params): array
    {
        $hashes = array_map(
            static fn (string $ruby): string => (new self($ruby))->hash($params),
            array_keys(self::FORMATS),
        );

        return array_values(array_unique($hashes));
    }

    /**
     * @param array<string, ?string> $params Only the campaign parameters present
     *        on the request, without gclid. null means Ruby nil.
     */
    public function hash(array $params): string
    {
        return sha1($this->serialize($params));
    }

    /** @param array<string, ?string> $params */
    public function serialize(array $params): string
    {
        ksort($params, SORT_STRING);

        $items = [];
        foreach ($params as $key => $value) {
            // Other names would be quoted by Ruby, or downcased by the gem.
            if (!preg_match('/\A[a-z_][a-z0-9_]*\z/', (string) $key)) {
                throw new InvalidArgumentException("Unsupported campaign column: {$key}");
            }
            $ruby = $value === null ? 'nil' : $this->inspect($value);
            $items[] = $this->legacy ? "{:{$key}=>{$ruby}}" : "{{$key}: {$ruby}}";
        }

        return '[' . implode(', ', $items) . ']';
    }

    /** Ruby's String#inspect for a UTF-8 string. */
    public function inspect(string $string): string
    {
        if (!mb_check_encoding($string, 'UTF-8')) {
            throw new InvalidArgumentException('Campaign values must be valid UTF-8');
        }

        $chars = mb_str_split($string, 1, 'UTF-8');
        $out = '';

        foreach ($chars as $i => $char) {
            if (isset(self::ESCAPES[$char])) {
                $out .= self::ESCAPES[$char];
            } elseif ($char === '#' && in_array($chars[$i + 1] ?? '', ['{', '$', '@'], true)) {
                $out .= '\\#';
            } else {
                $codepoint = mb_ord($char, 'UTF-8');
                $out .= $this->isPrintable($codepoint)
                    ? $char
                    : sprintf($codepoint <= 0xFFFF ? '\\u%04X' : '\\u{%X}', $codepoint);
            }
        }

        return '"' . $out . '"';
    }

    private function isPrintable(int $codepoint): bool
    {
        $ranges = self::$tables[$this->unicode]
            ??= require __DIR__ . "/unicode/unprintable-{$this->unicode}.php";

        $low = 0;
        $high = count($ranges) - 1;
        while ($low <= $high) {
            $mid = ($low + $high) >> 1;
            [$first, $last] = $ranges[$mid];
            if ($codepoint < $first) {
                $high = $mid - 1;
            } elseif ($codepoint > $last) {
                $low = $mid + 1;
            } else {
                return false;
            }
        }

        return true;
    }
}
