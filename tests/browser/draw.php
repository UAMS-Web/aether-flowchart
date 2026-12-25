<?php

declare(strict_types=1);

/**
 * Draws the charts the browser check measures, one SVG file each, into a directory.
 *
 * Every fixture that passes the checks, a 20-step chart of the widest letters,
 * and a chart of accented words. Run by `tests/browser/chart.spec.js`.
 *
 * @command  php tests/browser/draw.php <directory>
 */

use UAMSWeb\Aether\Flowchart\ChartSvg;
use UAMSWeb\Aether\Flowchart\Checker;
use UAMSWeb\Aether\Flowchart\Sanitizer;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$arguments = $_SERVER['argv'] ?? [];
$out = is_array($arguments) && is_string($arguments[1] ?? null) ? $arguments[1] : '';
if ($out === '' || ! is_dir($out)) {
    fwrite(STDERR, "Pass an existing directory to write the charts into.\n");
    exit(2);
}

// Every fixture a page would draw
$charts = [];
foreach (glob(dirname(__DIR__).'/Fixtures/flowcharts/*.json') ?: [] as $file) {
    $flowchart = Sanitizer::sanitize((array) json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR))['flowchart'];
    if (Checker::check($flowchart) === []) {
        $charts[basename($file, '.json')] = $flowchart;
    }
}

// Twenty steps of the widest letters at the longest titles and labels the sanitizer keeps
$steps = [];
foreach (range(1, 20) as $number) {
    $decision = $number % 2 === 0 && $number < 20;
    $steps[] = [
        'id' => 's'.$number,
        'title' => str_repeat('WMW ', 20),
        'type' => $decision ? 'decision' : 'next',
        'next' => '',
        'choices' => $decision ? [
            ['label' => str_repeat('W', 40), 'target' => 's'.($number + 1)],
            ['label' => str_repeat('MW ', 13).'M', 'target' => 's20'],
            ['label' => str_repeat('m', 40), 'target' => 's1'],
            ['label' => 'Yes', 'target' => 's'.($number + 1)],
        ] : [],
    ];
}

$charts['stress-wide'] = Sanitizer::sanitize(['steps' => $steps])['flowchart'];

// Accented words, which the estimate counts as wide letters: test data in French, Spanish and German
// cspell:disable
$charts['accents'] = Sanitizer::sanitize(['steps' => [
    ['id' => 'a', 'title' => 'Évaluez vos symptômes à la clinique', 'type' => 'decision', 'next' => '', 'choices' => [
        ['label' => 'Sí, ahora mismo', 'target' => 'b'],
        ['label' => 'Ñandú über Größe', 'target' => 'c'],
    ]],
    ['id' => 'b', 'title' => 'Zögern Sie nicht, uns anzurufen', 'type' => 'next', 'next' => 'end', 'choices' => []],
    ['id' => 'c', 'title' => 'Ça dépend: réessayez demain', 'type' => 'next', 'next' => '', 'choices' => []],
]])['flowchart'];
// cspell:enable

foreach ($charts as $name => $flowchart) {
    file_put_contents($out.'/'.$name.'.svg', ChartSvg::draw($flowchart));
}

echo count($charts), " charts\n";
