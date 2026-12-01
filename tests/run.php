<?php

declare(strict_types=1);

require __DIR__ . '/../src/CampaignHash.php';

use UniversalTrackManager\CampaignHash;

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

echo 'PHP ', PHP_VERSION, $failures ? " FAIL\n" : " OK\n";
exit($failures ? 1 : 0);
