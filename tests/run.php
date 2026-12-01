<?php

declare(strict_types=1);

require __DIR__ . '/../src/CampaignHash.php';
require __DIR__ . '/../src/CampaignParameters.php';

use UniversalTrackManager\CampaignHash;
use UniversalTrackManager\CampaignParameters;

$failures = 0;

foreach (['3.4', '3.2', '3.0'] as $family) {
    $fixture = json_decode(file_get_contents(__DIR__ . "/fixtures/ruby-{$family}.json"), true, 512, JSON_THROW_ON_ERROR);
    $hasher = new CampaignHash($family);

    $bad = 0;
    foreach ($fixture['cases'] as $case) {
        $params = array_column($case['params'], 1, 0);
        $bad += $hasher->hash($params) === $case['sha1'] ? 0 : 1;
        $bad += in_array($case['sha1'], CampaignHash::candidates($params), true) ? 0 : 1;
    }

    $all = hash_init('sha256');
    for ($cp = 0; $cp <= 0x10FFFF; $cp++) {
        if ($cp < 0xD800 || $cp > 0xDFFF) {
            hash_update($all, $hasher->inspect(mb_chr($cp, 'UTF-8')) . "\n");
        }
    }
    $exhaustive = hash_final($all) === $fixture['inspect_sha256'];

    printf(
        "Ruby %s: %d cases, %d failures; all code points %s\n",
        $fixture['ruby'], count($fixture['cases']), $bad, $exhaustive ? 'match' : 'DIFFER',
    );
    $failures += $bad + ($exhaustive ? 0 : 1);
}

$fixture = json_decode(file_get_contents(__DIR__ . '/fixtures/rails-params.json'), true, 512, JSON_THROW_ON_ERROR);
$compared = $lenient = $bad = 0;

foreach ($fixture['cases'] as $case) {
    $actual = CampaignParameters::fromRequest($fixture['columns'], $case['query'], $case['body'] ?? '');
    $got = $actual->all();

    if (isset($case['rejected'])) {
        // Rails stored nothing, so there is nothing to match. Output must still be storable.
        $lenient++;
        foreach ($got as $value) {
            $bad += $value === null || (mb_check_encoding($value, 'UTF-8') && !str_contains($value, "\0")) ? 0 : 1;
        }
        continue;
    }

    $compared++;
    // The database cannot store NUL, so those columns are left out on purpose.
    $expected = array_filter($case['params'], static fn (?string $v): bool => !str_contains($v ?? '', "\0"));
    $dropped = count($expected) !== count($case['params']);
    ksort($expected);
    ksort($got);

    $ok = $got === $expected && ($dropped || (
        (new CampaignHash('3.4'))->hash($actual->forCampaign()) === $case['sha1']
        && $actual->anyPresent() === $case['any']
        && $actual->hasClickId() === $case['click_id']
    ));

    if (!$ok && $bad++ < 5) {
        echo 'mismatch: ', json_encode([$case['query'], $case['body'], 'rails' => $expected, 'php' => $got]), "\n";
    }
}

$blank = array_flip($fixture['blank']);
$blankBad = 0;
for ($cp = 1; $cp <= 0x10FFFF; $cp++) {
    if ($cp < 0xD800 || $cp > 0xDFFF) {
        $blankBad += CampaignParameters::isPresent(mb_chr($cp, 'UTF-8')) === isset($blank[$cp]) ? 1 : 0;
    }
}

printf(
    "Rails %s: %d requests compared, %d rejected by Rails, %d failures; blank characters %s\n",
    $fixture['rails'], $compared, $lenient, $bad, $blankBad ? 'DIFFER' : 'match',
);
$failures += $bad + $blankBad;

echo 'PHP ', PHP_VERSION, $failures ? " FAIL\n" : " OK\n";
exit($failures ? 1 : 0);
