<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\ServiceProvider as LaravelServiceProvider;
use Statamic\Facades\Antlers;
use Statamic\Fields\Fields;
use Statamic\View\Antlers\Language\Runtime\GlobalRuntimeState;
use UAMSWeb\Aether\Flowchart\ServiceProvider;

/**
 * The Flowchart block view prints the text version of a flowchart, every value escaped.
 *
 * Each test renders blocks the way a page does: stored values on a page builder
 * field, augmented, each block printed through `partial:page_builder/{type}`.
 * The markup is read by parsing it, never by matching strings.
 *
 * @command  vendor/bin/pest tests/Integration/FlowchartBlockViewTest.php
 */

/**
 * The markup of a page builder field holding the given Flowchart blocks.
 *
 * @param  array<string, array<string, mixed>>  $blocks  Each block's stored values, by block id.
 * @return string The markup.
 */
function flowchartPage(array $blocks): string
{
    // Store the blocks on a page builder field, as an entry would
    $stored = [];
    foreach ($blocks as $id => $values) {
        $stored[] = ['id' => $id, 'type' => 'uamsweb_block_flowchart', 'enabled' => true, ...$values];
    }

    $fields = new Fields([['handle' => 'page_builder', 'field' => ['type' => 'aether_page_builder']]]);
    $filled = $fields->addValues(['page_builder' => $stored]);
    $augmented = $filled instanceof Fields ? $filled->augment() : null;
    if (! $augmented instanceof Fields) {
        throw new RuntimeException('The page builder field did not augment');
    }

    $values = $augmented->values();
    if (! $values instanceof Collection) {
        throw new RuntimeException('The page builder field has no values');
    }

    // Start from a fresh request, as Statamic does for each one, so `{{ once }}` prints again
    GlobalRuntimeState::resetGlobalState();

    // Print each block as a page template does; a view file is trusted Antlers, so parse it as trusted
    return (string) Antlers::parse('{{ page_builder }}{{ partial src="page_builder/{type}" }}{{ /page_builder }}', $values->all(), true);
}

/**
 * Parse rendered markup, failing on any HTML the parser has to repair.
 *
 * @param  string  $html  The markup.
 * @return DOMXPath A query over the parsed document.
 */
function flowchartDom(string $html): DOMXPath
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    libxml_clear_errors();
    $document->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>');
    $errors = array_filter(
        libxml_get_errors(),
        // libxml's HTML parser predates HTML5 and reports `section` as unknown (code 801); any other repair fails
        static fn (LibXMLError $error): bool => $error->code !== 801 || trim($error->message) !== 'Tag section invalid',
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    expect(array_map(static fn (LibXMLError $error): string => trim($error->message), $errors))->toBe([]);

    return new DOMXPath($document);
}

/**
 * The text of the nodes a query finds, with runs of whitespace collapsed.
 *
 * @param  DOMXPath  $xpath  The parsed document.
 * @param  string  $query  The query.
 * @return list<string> The texts.
 */
function flowchartTexts(DOMXPath $xpath, string $query): array
{
    $list = $xpath->query($query);
    if ($list === false) {
        throw new RuntimeException('XPath rejected '.$query);
    }

    $texts = [];
    foreach ($list as $node) {
        if ($node instanceof DOMNode) {
            $texts[] = trim((string) preg_replace('/\s+/u', ' ', $node->textContent));
        }
    }

    return $texts;
}

it('labels the section by its heading and lists the steps in order (referral.json)', function (): void {
    $xpath = flowchartDom(flowchartPage(['b1' => flowchartFixture('referral')]));

    expect(flowchartTexts($xpath, '//section/@aria-labelledby'))->toBe(['module-b1-title'])
        ->and(flowchartTexts($xpath, '//section//h2[@id="module-b1-title"]'))->toBe(['Getting a referral to the Spine Clinic'])
        ->and(flowchartTexts($xpath, '//ol[@class="aether-fc__steps"]/li/@id'))->toBe(['module-b1-s1', 'module-b1-s2', 'module-b1-s3', 'module-b1-s4'])
        ->and(flowchartTexts($xpath, '//ol/li/p[@class="aether-fc__step-title"]'))->toBe([
            'Talk to your primary care provider', 'Do you have a referral?', 'Ask for a referral', 'Schedule your visit',
        ])
        ->and(flowchartTexts($xpath, '//li[@id="module-b1-s1"]/p[@class="aether-fc__details"]'))->toBe(['Ask whether a spine referral is right for you.'])
        ->and(flowchartTexts($xpath, '//p[@class="aether-fc__intro"]'))->toBe([]);
});

it('links each choice to a step in the same block, and rejoins with "Then go to step 2" (referral.json)', function (): void {
    $xpath = flowchartDom(flowchartPage(['b1' => flowchartFixture('referral')]));
    $ids = flowchartTexts($xpath, '//ol/li/@id');

    expect(array_map(static fn (string $href): string => substr($href, 1), flowchartTexts($xpath, '//a/@href')))->each->toBeIn($ids)
        ->and(flowchartTexts($xpath, '//li[@id="module-b1-s2"]//ul[@class="aether-fc__choices"]/li'))->toBe([
            'If yes, go to step 4: Schedule your visit.',
            'If no, go to step 3: Ask for a referral.',
        ])
        ->and(flowchartTexts($xpath, '//li[@id="module-b1-s3"]/p[@class="aether-fc__then"]'))->toBe(['Then go to step 2: Do you have a referral?'])
        ->and(flowchartTexts($xpath, '//li[@id="module-b1-s3"]/p[@class="aether-fc__then"]/a/@href'))->toBe(['#module-b1-s2'])
        ->and(flowchartTexts($xpath, '//li[@id="module-b1-s4"]/p[@class="aether-fc__then"]'))->toBe(['This is the last step.'])
        ->and(flowchartTexts($xpath, '//li[@id="module-b1-s1"]/p[@class="aether-fc__then"]'))->toBe([]);
});

it('uses the heading level and the intro, and builds the wrapper from the background and width', function (): void {
    $xpath = flowchartDom(flowchartPage(['b1' => [...flowchartFixture('simple'), 'heading_level' => '4', 'background_color' => 'bg-gray', 'content_width' => 'content']]));

    expect(flowchartTexts($xpath, '//h4[@id="module-b1-title"]/span[@class="title"]'))->toBe(['Getting a flu shot'])
        ->and(flowchartTexts($xpath, '//h2'))->toBe([])
        ->and(flowchartTexts($xpath, '//p[@class="aether-fc__intro"]'))->toBe(['Flu shots are free for employees.'])
        ->and(flowchartTexts($xpath, '//section/@class'))->toBe(['uams-module alignfull bg-gray aether-fc aether-fc--content']);
});

it('keeps element ids unique to each block, and links the stylesheet once, with two flowcharts on a page', function (): void {
    $xpath = flowchartDom(flowchartPage(['b1' => flowchartFixture('referral'), 'b2' => flowchartFixture('referral')]));
    $ids = flowchartTexts($xpath, '//@id');

    expect($ids)->toHaveCount(12)
        ->and(array_unique($ids))->toHaveCount(12)
        ->and(flowchartTexts($xpath, '//section/@class'))->toBe([
            'uams-module alignfull bg-auto aether-fc aether-fc--wide',
            'uams-module alignfull bg-auto aether-fc aether-fc--wide',
        ])
        ->and(flowchartTexts($xpath, '//link[@rel="stylesheet"]/@href'))->toBe(['/vendor/aether-flowchart/css/flowchart.css']);
});

it('prints hostile text only as text (hostile.json)', function (): void {
    $data = flowchartFixture('hostile');
    $html = flowchartPage(['b1' => $data]);
    $xpath = flowchartDom($html);
    $steps = is_array($data['steps']) ? $data['steps'] : [];

    expect($html)->not->toContain('<script')
        ->and($html)->not->toContain('<b>')
        ->and(flowchartTexts($xpath, '//script|//b|//text'))->toBe([])
        ->and(flowchartTexts($xpath, '//h2'))->toBe([$data['block_heading']])
        ->and(flowchartTexts($xpath, '//p[@class="aether-fc__intro"]'))->toBe([$data['intro']])
        ->and(flowchartTexts($xpath, '//ol/li/p[@class="aether-fc__step-title"]'))->toBe(array_column($steps, 'title'))
        ->and(flowchartTexts($xpath, '//ol/li/p[@class="aether-fc__details"]'))->toBe(array_column($steps, 'details'))
        ->and(flowchartTexts($xpath, '//li[@id="module-b1-s2"]//ul/li'))->toBe([
            '"Yes" <b> {{ x }}: go to step 3: click h1 "javascript:alert(1)" & style h1 fill:#f00.',
            '[No] --> `x` #35;: go to step 4: %%{init: {"theme":"dark"}}%% </text><text> {{ title }}.',
        ]);
});

it('writes only the attributes the markup needs, and links only within the block (hostile.json)', function (): void {
    $xpath = flowchartDom(flowchartPage(['b1' => flowchartFixture('hostile')]));
    $list = $xpath->query('//body//@*');
    $names = [];
    foreach ($list === false ? [] : $list as $attribute) {
        if ($attribute instanceof DOMAttr) {
            $names[$attribute->nodeName] = true;
        }
    }

    expect(array_keys($names))->each->toBeIn(['class', 'aria-labelledby', 'id', 'href', 'rel'])
        ->and(flowchartTexts($xpath, '//a/@href'))->each->toMatch('/^#module-b1-s\d+$/');
});

it('prints nothing for a block that fails its checks or has no steps, and leaves the other blocks on the page alone', function (): void {
    $html = flowchartPage([
        'bad' => flowchartFixture('invalid'),
        'good' => flowchartFixture('referral'),
        'empty' => ['block_heading' => 'Nothing yet', 'steps' => []],
    ]);
    $xpath = flowchartDom($html);

    expect(flowchartTexts($xpath, '//section/@id'))->toBe(['module-good'])
        ->and(flowchartTexts($xpath, '//ol/li/@id'))->toBe(['module-good-s1', 'module-good-s2', 'module-good-s3', 'module-good-s4'])
        ->and(trim(flowchartPage(['bad' => flowchartFixture('invalid'), 'empty' => ['block_heading' => 'Nothing yet', 'steps' => []]])))->toBe('');
});

it('publishes the stylesheet the view links', function (): void {
    $paths = LaravelServiceProvider::pathsToPublish(ServiceProvider::class, 'aether-flowchart');
    $source = (string) realpath(__DIR__.'/../../resources/front/flowchart.css');
    $published = [];
    foreach ($paths as $from => $to) {
        $published[(string) realpath($from)] = $to;
    }

    expect($source)->not->toBe('')
        ->and($published[$source] ?? null)->toBe(public_path('vendor/aether-flowchart/css/flowchart.css'));
});

it('names the ids after the block, or after the add-on when the view passes no id', function (string $parameter, string $expected): void {
    $template = '{{ aether_flowchart'.$parameter.' }}{{ items }}{{ id }} {{ /items }}{{ /aether_flowchart }}';

    expect(trim((string) Antlers::parse($template, flowchartFixture('simple'), true)))->toBe($expected);
})->with([
    'an id' => [' id="module-x"', 'module-x-s1 module-x-s2 module-x-s3'],
    'no id' => ['', 'aether-flowchart-s1 aether-flowchart-s2 aether-flowchart-s3'],
    'an empty id' => [' id=""', 'aether-flowchart-s1 aether-flowchart-s2 aether-flowchart-s3'],
]);

it('gives a flowchart that fails its checks only a false `valid`', function (): void {
    $template = '{{ aether_flowchart id="x" }}{{ valid === false ? "hidden" : "shown" }}|{{ heading }}|{{ wrapper_class }}{{ /aether_flowchart }}';

    expect((string) Antlers::parse($template, flowchartFixture('invalid'), true))->toBe('hidden||');
});
