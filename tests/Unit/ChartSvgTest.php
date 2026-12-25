<?php

// cspell:ignore Callusnow résumé

declare(strict_types=1);

use UAMSWeb\Aether\Flowchart\ChartSvg;
use UAMSWeb\Aether\Flowchart\Checker;
use UAMSWeb\Aether\Flowchart\Fingerprint;
use UAMSWeb\Aether\Flowchart\Model\Flowchart;
use UAMSWeb\Aether\Flowchart\Model\Step;
use UAMSWeb\Aether\Flowchart\Sanitizer;

/**
 * The chart drawn as an SVG from the steps.
 *
 * Whether each label fits its shape as a browser draws it is the browser
 * check's (`tests/browser/`); these tests read the SVG as XML.
 *
 * @command  vendor/bin/pest tests/Unit/ChartSvgTest.php
 */

/**
 * A fixture's sanitized flowchart.
 *
 * @param  string  $name  The fixture's file name without `.json`.
 * @return Flowchart The flowchart.
 */
function chartFlowchart(string $name): Flowchart
{
    return Sanitizer::sanitize(flowchartFixture($name))['flowchart'];
}

/**
 * An SVG parsed as XML, failing the test when it does not parse.
 *
 * @param  string  $svg  The SVG.
 * @return DOMDocument The document.
 */
function chartDocument(string $svg): DOMDocument
{
    $document = new DOMDocument;
    expect($svg)->not->toBe('')
        ->and($document->loadXML($svg === '' ? ' ' : $svg, LIBXML_NONET))->toBeTrue();

    return $document;
}

/**
 * Each step's text and each label's text in a drawn chart, with the line breaks taken out.
 *
 * @param  DOMDocument  $document  The chart.
 * @param  string  $class  `step` or `label`.
 * @return list<string> The texts, in drawing order, with all whitespace removed.
 */
function chartTexts(DOMDocument $document, string $class): array
{
    $texts = [];
    foreach (new DOMXPath($document)->query('//*[local-name()="g"][@class="'.$class.'"]/*[local-name()="text"]') ?: [] as $text) {
        if (! $text instanceof DOMElement) {
            continue;
        }

        $texts[] = (string) preg_replace('/\s+/u', '', $text->textContent);
    }

    return $texts;
}

/**
 * A flowchart made of steps, under a heading and with no intro.
 *
 * @param  array<array-key, mixed>  $steps  The stored steps, as the field would hold them.
 * @return Flowchart The flowchart.
 */
function chartOf(array $steps): Flowchart
{
    return Sanitizer::sanitize(['block_heading' => 'How to get care', 'steps' => $steps])['flowchart'];
}

/**
 * The valid fixtures: the ones a page draws.
 *
 * @return list<string> Their names.
 */
function chartValidFixtures(): array
{
    return ['decision', 'hostile', 'limits', 'long-text', 'loop', 'referral', 'simple'];
}

/**
 * A drawn chart's layout problems: a label ground outside the chart or over another label or a step,
 * a line through a step, or a line that runs along one row and back.
 *
 * Text is measured by its estimated box here; the browser check measures it as Chromium lays it out.
 *
 * @param  string  $svg  The chart.
 * @return list<string> Each problem found; none for a sound layout.
 */
function chartLayoutProblems(string $svg): array
{
    $document = chartDocument($svg);
    $xpath = new DOMXPath($document);
    $root = $document->documentElement;
    if (! $root instanceof DOMElement) {
        return ['the chart has no root element'];
    }

    $width = (float) $root->getAttribute('width');
    $height = (float) $root->getAttribute('height');
    $points = static fn (string $list): array => array_map(static fn (string $point): array => array_map(floatval(...), explode(',', $point)), explode(' ', $list));

    // Read each label's ground and each step's outline
    $labels = [];
    foreach ($xpath->query('//*[local-name()="g"][@class="label"]/*[1]') ?: [] as $rect) {
        if (! $rect instanceof DOMElement) {
            continue;
        }

        $labels[] = [(float) $rect->getAttribute('x'), (float) $rect->getAttribute('y'), (float) $rect->getAttribute('width'), (float) $rect->getAttribute('height')];
    }

    $steps = [];
    foreach ($xpath->query('//*[local-name()="g"][@class="step"]/*[1]') ?: [] as $shape) {
        if (! $shape instanceof DOMElement) {
            continue;
        }

        if ($shape->localName === 'polygon') {
            $corners = $points($shape->getAttribute('points'));
            $xs = array_column($corners, 0);
            $ys = array_column($corners, 1);
            if ($ys === []) {
                continue;
            }

            $steps[] = [true, min($xs), min($ys), max($xs) - min($xs), max($ys) - min($ys)];
        } else {
            $steps[] = [false, (float) $shape->getAttribute('x'), (float) $shape->getAttribute('y'), (float) $shape->getAttribute('width'), (float) $shape->getAttribute('height')];
        }
    }

    // A point strictly inside a step: a diamond by its edges, a box by its sides less a pixel
    $inside = static function (array $step, float $x, float $y): bool {
        [$diamond, $left, $top, $w, $h] = $step;

        return $diamond
            ? abs($x - $left - $w / 2) / ($w / 2) + abs($y - $top - $h / 2) / ($h / 2) < 0.97
            : $x > $left + 1 && $x < $left + $w - 1 && $y > $top + 1 && $y < $top + $h - 1;
    };
    $overlap = static fn (array $a, array $b): bool => $a[0] < $b[0] + $b[2] && $b[0] < $a[0] + $a[2] && $a[1] < $b[1] + $b[3] && $b[1] < $a[1] + $a[3];

    $problems = [];
    foreach ($labels as $number => $label) {
        if ($label[0] < 0 || $label[1] < 0 || $width < $label[0] + $label[2] || $height < $label[1] + $label[3]) {
            $problems[] = "label $number leaves the chart";
        }

        foreach ($labels as $other => $second) {
            if ($other > $number && $overlap($label, $second)) {
                $problems[] = "labels $number and $other overlap";
            }
        }

        foreach ($steps as $index => $step) {
            if ($overlap($label, array_slice($step, 1))) {
                $problems[] = "label $number covers step $index";
            }
        }
    }

    // Walk each line in small steps, and note any line drawn along a single row
    foreach ($xpath->query('//*[local-name()="polyline"]') ?: [] as $number => $line) {
        if (! $line instanceof DOMElement) {
            continue;
        }

        $path = $points($line->getAttribute('points'));
        if (count(array_unique(array_column($path, 1))) === 1) {
            $problems[] = "line $number runs along one row";
        }

        for ($segment = 0; $segment < count($path) - 1; $segment++) {
            [$x1, $y1] = $path[$segment];
            [$x2, $y2] = $path[$segment + 1];
            foreach ($steps as $index => $step) {
                for ($t = 0; $t <= 50; $t++) {
                    if ($inside($step, $x1 + ($x2 - $x1) * $t / 50, $y1 + ($y2 - $y1) * $t / 50)) {
                        $problems[] = "line $number crosses step $index";

                        break;
                    }
                }
            }
        }
    }

    return $problems;
}

it('lists every fixture that passes the checks as valid, and no other', function (): void {
    $valid = [];
    foreach (glob(__DIR__.'/../Fixtures/flowcharts/*.json') ?: [] as $file) {
        $name = basename($file, '.json');
        if (Checker::check(chartFlowchart($name)) === []) {
            $valid[] = $name;
        }
    }

    expect($valid)->toBe(chartValidFixtures());
});

it('draws each valid fixture as an SVG that parses, with every title and label as text', function (string $name): void {
    $flowchart = chartFlowchart($name);
    $document = chartDocument(ChartSvg::draw($flowchart));

    // Expect an svg root in the SVG namespace
    expect($document->documentElement?->localName)->toBe('svg')
        ->and($document->documentElement?->namespaceURI)->toBe('http://www.w3.org/2000/svg');

    // Expect one text per step and per choice label, holding exactly that title or label
    $titles = array_map(static fn (Step $step): string => (string) preg_replace('/\s+/u', '', $step->title), $flowchart->steps);
    $labels = [];
    foreach ($flowchart->steps as $step) {
        foreach ($step->choices as $choice) {
            $labels[] = (string) preg_replace('/\s+/u', '', $choice->label);
        }
    }

    expect(chartTexts($document, 'step'))->toBe($titles);
    $drawn = chartTexts($document, 'label');
    sort($drawn);
    sort($labels);
    expect($drawn)->toBe($labels);
})->with(chartValidFixtures());

it('holds no script, foreignObject, event attribute or external reference', function (string $name): void {
    $svg = ChartSvg::draw(chartFlowchart($name));
    $document = chartDocument($svg);

    // Read every element and attribute name, and every attribute value
    $elements = [];
    $attributes = [];
    $values = [];
    foreach ($document->getElementsByTagName('*') as $element) {
        $elements[] = strtolower((string) $element->localName);
        foreach ($element->attributes ?? [] as $attribute) {
            $attributes[] = strtolower((string) $attribute->localName);
            $values[] = $attribute->value;
        }
    }

    expect($elements)->not->toContain('script')
        ->and($elements)->not->toContain('foreignobject')
        ->and($elements)->not->toContain('image')
        ->and($elements)->not->toContain('use')
        ->and($elements)->not->toContain('style')
        ->and(array_filter($attributes, static fn (string $attribute): bool => str_starts_with($attribute, 'on')))->toBe([])
        ->and($attributes)->not->toContain('href')
        ->and($attributes)->not->toContain('style')
        ->and(array_filter($values, static fn (string $value): bool => preg_match('/url\(|javascript:|@import/i', $value) === 1))->toBe([])
        ->and(substr_count($svg, 'http'))->toBe(1)
        ->and($svg)->toContain('xmlns="http://www.w3.org/2000/svg"');
})->with(chartValidFixtures());

it('escapes markup characters in titles and labels as XML', function (): void {
    $svg = ChartSvg::draw(chartFlowchart('hostile'));

    expect($svg)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->and($svg)->toContain('&quot;Step&quot;')
        ->and($svg)->toContain('&amp;')
        ->and($svg)->not->toContain('<script')
        ->and($svg)->not->toContain('<b>');
});

it('removes characters XML cannot hold', function (): void {
    $svg = ChartSvg::draw(chartOf([['id' => 'a', 'title' => "Call\u{1}us\u{FFFF} now", 'type' => 'next', 'next' => '', 'choices' => []]]));

    expect(chartTexts(chartDocument($svg), 'step'))->toBe(['Callusnow']);
});

it('draws a decision as a diamond, an end as a stadium and any other step as a rounded box', function (): void {
    // Step 1 leads on, step 2 decides, step 3 ends by its setting, and step 4 ends as the last step
    $document = chartDocument(ChartSvg::draw(chartOf([
        ['id' => 'a', 'title' => 'Start', 'type' => 'next', 'next' => '', 'choices' => []],
        ['id' => 'b', 'title' => 'Which way?', 'type' => 'decision', 'next' => '', 'choices' => [['label' => 'Left', 'target' => 'c'], ['label' => 'Right', 'target' => 'd']]],
        ['id' => 'c', 'title' => 'Stop here', 'type' => 'next', 'next' => 'end', 'choices' => []],
        ['id' => 'd', 'title' => 'Last one', 'type' => 'next', 'next' => '', 'choices' => []],
    ])));

    $shapes = [];
    foreach (new DOMXPath($document)->query('//*[local-name()="g"][@class="step"]/*[1]') ?: [] as $shape) {
        if (! $shape instanceof DOMElement) {
            continue;
        }

        $round = $shape->getAttribute('rx');
        $half = (float) $shape->getAttribute('height') / 2;
        $shapes[] = $shape->localName === 'polygon' ? 'diamond' : ((float) $round === $half ? 'stadium' : 'box '.$round);
    }

    expect($shapes)->toBe(['box 10', 'diamond', 'stadium', 'stadium']);
});

it('uses the contrast colors and two-pixel lines', function (): void {
    $svg = ChartSvg::draw(chartFlowchart('referral'));

    expect($svg)->toContain('stroke="#9D2235" stroke-width="2"')
        ->and($svg)->toContain('stroke="#5D5B5C" stroke-width="2"')
        ->and($svg)->toContain('fill="#212121"')
        ->and($svg)->toContain('font-family="Arial, Helvetica, sans-serif"')
        ->and($svg)->not->toMatch('/stroke-width="(?!2")/');
});

it('runs an arrow back up the list in a lane left of the steps, and a long arrow down it in a lane on the right', function (string $name, string $side): void {
    $document = chartDocument(ChartSvg::draw(chartFlowchart($name)));
    $xpath = new DOMXPath($document);

    // The steps' left and right edges
    $left = INF;
    $right = -INF;
    foreach ($xpath->query('//*[local-name()="g"][@class="step"]/*[1]') ?: [] as $shape) {
        if (! $shape instanceof DOMElement) {
            continue;
        }

        $xs = $shape->localName === 'polygon'
            ? array_map(static fn (string $point): float => (float) explode(',', $point)[0], explode(' ', $shape->getAttribute('points')))
            : [(float) $shape->getAttribute('x'), (float) $shape->getAttribute('x') + (float) $shape->getAttribute('width')];
        $left = min($left, ...$xs);
        $right = max($right, ...$xs);
    }

    // The arrows that run outside them
    $outside = [];
    foreach ($xpath->query('//*[local-name()="polyline"]') ?: [] as $line) {
        if (! $line instanceof DOMElement) {
            continue;
        }

        $xs = array_map(static fn (string $point): float => (float) explode(',', $point)[0], explode(' ', $line->getAttribute('points')));
        if (min($xs) < $left) {
            $outside[] = 'left';
        }

        if (max($xs) > $right) {
            $outside[] = 'right';
        }
    }

    expect($outside)->toContain($side);
})->with([
    ['loop', 'left'],
    ['referral', 'left'],
    ['limits', 'right'],
]);

it('keeps the arrows of a chart with no loop or long arrow between the steps', function (): void {
    $svg = ChartSvg::draw(chartFlowchart('simple'));

    expect(substr_count($svg, '<polyline'))->toBe(2)
        ->and(substr_count($svg, '<polygon'))->toBe(2);
});

it('lays out each valid fixture with no label outside the chart or over another, and no line through a step', function (string $name): void {
    expect(chartLayoutProblems(ChartSvg::draw(chartFlowchart($name))))->toBe([]);
})->with(chartValidFixtures());

it('lays out the shapes that broke an earlier layout', function (array $steps): void {
    expect(chartLayoutProblems(ChartSvg::draw(chartOf($steps))))->toBe([]);
})->with([
    // An arrow to a later layer used to run under the step beside its source
    'a step beside the arrow' => [[
        ['id' => 'a', 'title' => 'A', 'type' => 'decision', 'next' => '', 'choices' => [['label' => '1', 'target' => 'b'], ['label' => '2', 'target' => 'c']]],
        ['id' => 'b', 'title' => 'B', 'type' => 'next', 'next' => 'e', 'choices' => []],
        ['id' => 'c', 'title' => 'C', 'type' => 'next', 'next' => '', 'choices' => []],
        ['id' => 'd', 'title' => 'D', 'type' => 'next', 'next' => '', 'choices' => []],
        ['id' => 'e', 'title' => 'E', 'type' => 'next', 'next' => '', 'choices' => []],
    ]],
    // Two labels into one step used to overlap
    'two choices to one step' => [[
        ['id' => 'a', 'title' => 'A', 'type' => 'decision', 'next' => '', 'choices' => [['label' => 'Yes please', 'target' => 'b'], ['label' => 'No thanks', 'target' => 'b']]],
        ['id' => 'b', 'title' => 'B', 'type' => 'next', 'next' => '', 'choices' => []],
    ]],
    // The label on an arrow back up the list used to leave the chart
    'a labeled arrow back up' => [[
        ['id' => 'a', 'title' => 'Start', 'type' => 'next', 'next' => '', 'choices' => []],
        ['id' => 'b', 'title' => 'Ask', 'type' => 'decision', 'next' => '', 'choices' => [['label' => 'Not yet, try again', 'target' => 'a'], ['label' => 'Done', 'target' => 'c']]],
        ['id' => 'c', 'title' => 'End', 'type' => 'next', 'next' => '', 'choices' => []],
    ]],
    // A step leading to itself used to draw a flat stub
    'a step that leads to itself' => [[
        ['id' => 'a', 'title' => 'A', 'type' => 'decision', 'next' => '', 'choices' => [['label' => 'again', 'target' => 'a'], ['label' => 'go', 'target' => 'b']]],
        ['id' => 'b', 'title' => 'B', 'type' => 'next', 'next' => '', 'choices' => []],
    ]],
]);

it('lays out generated charts of up to 20 steps with no label or line out of place', function (): void {
    $problems = [];
    foreach (chartGeneratedSteps() as $chart => $steps) {
        foreach (chartLayoutProblems(ChartSvg::draw(chartOf($steps))) as $problem) {
            $problems[] = "chart $chart: $problem";
        }
    }

    expect($problems)->toBe([]);
});

it('keeps a 20-step chart with 80-character titles and 40-character labels under 200 KB', function (): void {
    $flowchart = chartOf(chartStressSteps());
    $svg = ChartSvg::draw($flowchart);

    expect($flowchart->steps)->toHaveCount(20)
        ->and(mb_strlen($flowchart->steps[0]->title))->toBe(80)
        ->and(Checker::check($flowchart))->toBe([])
        ->and(strlen($svg))->toBeLessThan(200 * 1024)
        ->and(chartTexts(chartDocument($svg), 'label'))->toHaveCount(36);
});

it('draws each valid fixture exactly as the reviewed drawing in tests/Fixtures/charts', function (string $name): void {
    // Each file was checked by eye and in Chromium by the browser check; a change to the layout changes it
    expect(ChartSvg::draw(chartFlowchart($name)))->toBe(file_get_contents(__DIR__.'/../Fixtures/charts/'.$name.'.svg'));
})->with(chartValidFixtures());

it('draws the generated and 20-step charts exactly as when they were reviewed', function (): void {
    // One hash over every drawing, so a change to any coordinate, size or path of any of them changes it
    $svgs = array_map(static fn (array $steps): string => ChartSvg::draw(chartOf($steps)), [...chartGeneratedSteps(), chartStressSteps()]);

    expect($svgs)->toHaveCount(61)
        ->and(hash('sha256', implode("\n", $svgs)))->toBe('0690851b2d1218c2901289ee33c2b7baf364dc6aacb8935297df0f2c8d74acf8');
});

/**
 * Sixty generated step lists of 1 to 20 steps, the same every run.
 *
 * Titles, labels, decisions and targets are random, from a fixed seed, so a
 * failure names a chart that can be drawn again. The seed is reset after.
 *
 * @return list<list<array<string, mixed>>> The step lists.
 */
function chartGeneratedSteps(): array
{
    mt_srand(12);
    $charts = [];
    for ($chart = 0; $chart < 60; $chart++) {
        $count = mt_rand(1, 20);
        $steps = [];
        foreach (range(1, $count) as $number) {
            $decision = mt_rand(0, 2) === 0;
            $choices = [];
            for ($left = $decision ? mt_rand(1, 4) : 0; $left > 0; $left--) {
                $choices[] = ['label' => substr(str_repeat('Wide label m ', 4), 0, mt_rand(1, 40)), 'target' => 's'.mt_rand(1, $count)];
            }

            $next = mt_rand(0, 3);
            $steps[] = [
                'id' => 's'.$number,
                'title' => substr(str_repeat('Check the form W ', 6), 0, mt_rand(1, 80)),
                'type' => $decision ? 'decision' : 'next',
                'next' => match ($next) {
                    0 => 'end', 1 => 's'.mt_rand(1, $count), default => ''
                },
                'choices' => $choices,
            ];
        }

        $charts[] = $steps;
    }

    mt_srand();

    return $charts;
}

/**
 * Twenty steps of 80-character titles: every other one a decision with four
 * 40-character choices, one of them looping back to the start.
 *
 * @return list<array<string, mixed>> The steps.
 */
function chartStressSteps(): array
{
    $title = str_repeat('Wide W', 13).'WW';
    $steps = [];
    foreach (range(1, 20) as $number) {
        $decision = $number % 2 === 0 && $number < 20;
        $steps[] = [
            'id' => 's'.$number,
            'title' => $title,
            'type' => $decision ? 'decision' : 'next',
            'next' => '',
            'choices' => $decision ? [
                ['label' => str_repeat('M', 40), 'target' => 's'.($number + 1)],
                ['label' => str_repeat('W', 40), 'target' => 's20'],
                ['label' => str_repeat('m', 40), 'target' => 's1'],
                ['label' => str_repeat('w', 40), 'target' => 's'.($number + 1)],
            ] : [],
        ];
    }

    return $steps;
}

it('draws the same SVG every time for the same steps', function (): void {
    expect(ChartSvg::draw(chartFlowchart('limits')))->toBe(ChartSvg::draw(chartFlowchart('limits')));
});

it('draws an empty chart for a flowchart with no steps', function (): void {
    $document = chartDocument(ChartSvg::draw(chartOf([])));

    expect($document->documentElement?->getAttribute('width'))->toBe('32')
        ->and($document->documentElement?->getAttribute('height'))->toBe('32')
        ->and(chartTexts($document, 'step'))->toBe([])
        ->and(ChartSvg::draw(chartOf([])))->toBe('<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 32 32"><rect width="100%" height="100%" fill="#FFFFFF"/></svg>');
});

it('draws a step with no title as its shape alone', function (): void {
    $svg = ChartSvg::draw(chartOf([['id' => 'a', 'title' => '', 'type' => 'next', 'next' => '', 'choices' => []]]));

    expect($svg)->toContain('<g class="step"><rect ')
        ->and($svg)->not->toContain('<tspan');
});

it('wraps a title just wider than a box or a diamond holds', function (string $type, string $title, int $spans): void {
    // Each title is under a pixel wider than the box's 200 pixels or the diamond's 150, so it takes a second line:
    // its two lines, the next step's title, and the diamond's choice label
    $svg = ChartSvg::draw(chartOf([['id' => 'a', 'title' => $title, 'type' => $type, 'next' => '', 'choices' => $type === 'decision' ? [['label' => 'Yes', 'target' => 'b']] : []], ['id' => 'b', 'title' => 'B', 'type' => 'next', 'next' => '', 'choices' => []]]));

    expect(ChartSvg::width($title, 14))->toBeGreaterThan(match ($type) {
        'decision' => 150.0, default => 200.0,
    })
        ->and(ChartSvg::width($title, 14))->toBeLessThan(match ($type) {
            'decision' => 151.0, default => 201.0,
        })
        ->and(substr_count($svg, '<tspan'))->toBe($spans);
})->with([
    'a box' => ['next', str_repeat('a', 5).' '.str_repeat('r', 30), 3],
    'a diamond' => ['decision', 'c '.str_repeat('y', 18), 4],
]);

it('changes the cache key, and not the fingerprint, when the layout version is raised', function (): void {
    // The fingerprint is pinned, so a fingerprint that took in the layout version would fail here once it is raised
    $fingerprint = Fingerprint::of(flowchartFixture('referral')['steps']);

    expect($fingerprint)->toBe('9582b42a91f651d38a2c2d76bf73a4cacc435f190fa37084e444bd7122669033')
        // The drawings in tests/Fixtures/charts are layout version 1: a change that redraws them raises it
        ->and(ChartSvg::LAYOUT_VERSION)->toBe(1)
        ->and(ChartSvg::cacheKey($fingerprint))->toBe('aether-flowchart:chart:v1:'.$fingerprint)
        ->and(ChartSvg::cacheKey($fingerprint, ChartSvg::LAYOUT_VERSION + 1))->toBe('aether-flowchart:chart:v'.(ChartSvg::LAYOUT_VERSION + 1).':'.$fingerprint)
        ->and(ChartSvg::cacheKey($fingerprint, ChartSvg::LAYOUT_VERSION + 1))->not->toBe(ChartSvg::cacheKey($fingerprint));
});

it('breaks lines between words, and inside a word too long for a line', function (): void {
    expect(ChartSvg::lines('Call the clinic', 1000, 14))->toBe(['Call the clinic'])
        ->and(ChartSvg::lines('Call the clinic', ChartSvg::width('Call the', 14), 14))->toBe(['Call the', 'clinic'])
        ->and(ChartSvg::lines('  spaced   out  ', 1000, 14))->toBe(['spaced out'])
        ->and(ChartSvg::lines('', 100, 14))->toBe([''])
        ->and(ChartSvg::lines('Go '.str_repeat('W', 20), ChartSvg::width('WWWWW', 14), 14))->toBe(['Go', 'WWWWW', 'WWWWW', 'WWWWW', 'WWWWW'])
        // One letter a line, in order, when no two fit
        ->and(ChartSvg::lines('WMW', 15, 14))->toBe(['W', 'M', 'W'])
        // A letter wider than the line still takes one, and a word too long for the first line leaves no empty one
        ->and(ChartSvg::lines('W', 10, 14))->toBe(['W'])
        ->and(ChartSvg::lines('WWWW', ChartSvg::width('WW', 14), 14))->toBe(['WW', 'WW']);
});

it('keeps every line it breaks within the width', function (string $text): void {
    foreach (ChartSvg::lines($text, 150, 14) as $line) {
        expect(ChartSvg::width($line, 14))->toBeLessThanOrEqual(150.0);
    }
})->with([
    'words' => ['Is your procedure covered by Arkansas Medicaid or by another insurance plan'],
    'one long word' => [str_repeat('Supercalifragilistic', 4)],
    'wide letters' => [str_repeat('WM', 40)],
    'accents and CJK' => ['Café résumé 東京都の病院へようこそ 👋 naïve'],
]);

it('estimates widths from Arial with a margin, wider for letters it does not know', function (): void {
    // At 1000 pixels, the width is the character's advance in thousandths of an em, times the margin
    expect(ChartSvg::width(' ', 1000))->toEqualWithDelta(278 * 1.1, 0.001)
        ->and(ChartSvg::width('~', 1000))->toEqualWithDelta(584 * 1.1, 0.001)
        ->and(ChartSvg::width('W', 1000))->toEqualWithDelta(944 * 1.1, 0.001)
        ->and(ChartSvg::width('i', 1000))->toEqualWithDelta(222 * 1.1, 0.001)
        ->and(ChartSvg::width('é', 1000))->toEqualWithDelta(722 * 1.1, 0.001)
        ->and(ChartSvg::width('東', 1000))->toEqualWithDelta(1000 * 1.1, 0.001)
        ->and(ChartSvg::width('한', 1000))->toEqualWithDelta(1000 * 1.1, 0.001)
        ->and(ChartSvg::width('👋', 1000))->toEqualWithDelta(1250 * 1.1, 0.001)
        ->and(ChartSvg::width('Call', 14))->toEqualWithDelta((722 + 556 + 222 + 222) * 14 / 1000 * 1.1, 0.001)
        // Every printable ASCII character: Arial's advances, from the space to the tilde, sum to 50058
        ->and(ChartSvg::width(implode('', array_map(chr(...), range(32, 126))), 1000))->toBe(50058 * 1.1);
});

it("counts each character by the range it falls in, up to and including each range's ends", function (int $code, int $units): void {
    expect(ChartSvg::width(mb_chr($code), 1000))->toBe($units * 1.1);
})->with([
    [0x1F, 722], [0x20, 278], [0x7E, 584], [0x7F, 722],
    [0x10FF, 722], [0x1100, 1000], [0x115F, 1000], [0x1160, 722],
    [0x2E7F, 722], [0x2E80, 1000], [0xA4CF, 1000], [0xA4D0, 722],
    [0xABFF, 722], [0xAC00, 1000], [0xD7A3, 1000], [0xD7A4, 722],
    [0xF8FF, 722], [0xF900, 1000], [0xFAFF, 1000], [0xFB00, 722],
    [0xFE2F, 722], [0xFE30, 1000], [0xFE4F, 1000], [0xFE50, 722],
    [0xFEFF, 722], [0xFF00, 1000], [0xFF60, 1000], [0xFF61, 722],
    [0xFFDF, 722], [0xFFE0, 1000], [0xFFE6, 1000], [0xFFE7, 722],
    [0x1EFFF, 722], [0x1F000, 1250],
]);
