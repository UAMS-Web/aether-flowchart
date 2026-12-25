<?php

declare(strict_types=1);

use UAMSWeb\Aether\Flowchart\Chart;
use UAMSWeb\Aether\Flowchart\Model\Problem;
use UAMSWeb\Aether\Flowchart\Sanitizer;

/**
 * The wiki in `docs/wiki/` quotes the limits and messages the code uses, and links every page it holds.
 *
 * Each expected line is built from the code, so a limit or a message changed
 * without its page fails here.
 *
 * @command  vendor/bin/pest tests/Unit/WikiTest.php
 */

/**
 * A wiki page's text.
 *
 * @param  string  $name  The page's file name without `.md`.
 * @return string The text.
 */
function wikiPage(string $name): string
{
    $text = file_get_contents(__DIR__.'/../../docs/wiki/'.$name.'.md');
    if ($text === false) {
        throw new RuntimeException('No wiki page '.$name);
    }

    return str_replace("\r\n", "\n", $text);
}

/**
 * The names of the wiki's pages, without `.md`, sorted.
 *
 * @return list<string> The names.
 */
function wikiPages(): array
{
    $names = array_map(static fn (string $file): string => basename($file, '.md'), glob(__DIR__.'/../../docs/wiki/*.md') ?: []);
    sort($names);

    return $names;
}

/**
 * The wiki pages a page links to, by name.
 *
 * @param  string  $name  The page.
 * @return list<string> The linked page names, in order, without `.md` or a heading.
 */
function wikiLinks(string $name): array
{
    preg_match_all('/\]\(([A-Za-z0-9_-]+)\.md(?:#[a-z0-9-]+)?\)/', wikiPage($name), $matches);

    return $matches[1];
}

/**
 * The intro's character limit, as the block fieldset validates it.
 *
 * @return int The limit.
 */
function wikiIntroLimit(): int
{
    $fieldset = (string) file_get_contents(__DIR__.'/../../resources/fieldsets/uamsweb_block_flowchart.yaml');
    if (preg_match("/handle: intro\n(?:.*\n)*?\\s+- 'max:(\\d+)'/", str_replace("\r\n", "\n", $fieldset), $match) !== 1) {
        throw new RuntimeException('The fieldset has no intro limit');
    }

    return (int) $match[1];
}

/**
 * The block width below which the stylesheet hides the chart, in pixels.
 *
 * @return int The width.
 */
function wikiChartWidth(): int
{
    if (preg_match('/@container aether-fc \(width < (\d+)px\)/', (string) file_get_contents(__DIR__.'/../../resources/front/flowchart.css'), $match) !== 1) {
        throw new RuntimeException('The stylesheet has no container rule for the chart');
    }

    return (int) $match[1];
}

/**
 * One problem of each code, naming the steps the Using the block page uses as its examples.
 *
 * @return array<string, Problem> The problems, by code.
 */
function wikiProblems(): array
{
    $question = 'Do you have a referral?';

    return [
        Problem::NO_TITLE => new Problem(Problem::NO_TITLE),
        Problem::NO_STEPS => new Problem(Problem::NO_STEPS),
        Problem::STEP_NO_TITLE => new Problem(Problem::STEP_NO_TITLE, 3),
        Problem::CHOICE_NO_LABEL => new Problem(Problem::CHOICE_NO_LABEL, 4, $question, 2),
        Problem::CHOICE_NO_TARGET => new Problem(Problem::CHOICE_NO_TARGET, 4, $question, 2),
        Problem::NEXT_NO_TARGET => new Problem(Problem::NEXT_NO_TARGET, 3, 'Ask for a referral'),
        Problem::TOO_FEW_CHOICES => new Problem(Problem::TOO_FEW_CHOICES, 4, $question),
        Problem::UNREACHABLE => new Problem(Problem::UNREACHABLE, 5, 'Call the clinic'),
        Problem::NO_END => new Problem(Problem::NO_END),
    ];
}

it('lists each limit in the Reference table at the value the code uses', function (): void {
    expect(wikiPage('Reference'))->toContain(...[
        sprintf('| Steps in a flowchart | %d | The page keeps the first %1$d, with a warning. |', Sanitizer::MAX_STEPS),
        sprintf('| Choices in a decision | %d | The page keeps the first %1$d, with a warning. |', Sanitizer::MAX_CHOICES),
        sprintf('| Characters in a step title | %d | The page shows the first %1$d, with a warning. |', Sanitizer::MAX_TITLE),
        sprintf("| Characters in a step's details | %d | The page shows the first %1\$d, with a warning. |", Sanitizer::MAX_DETAILS),
        sprintf('| Characters in a choice label | %d | The page shows the first %1$d, with a warning. |', Sanitizer::MAX_LABEL),
        sprintf('| Characters in the intro | %d | The save is refused. |', wikiIntroLimit()),
        sprintf('| Size of the chart | %d KB |', intdiv(Chart::MAX_BYTES, 1024)),
        sprintf('| Block width for the chart | %dpx |', wikiChartWidth()),
    ]);
});

it('states the limits in the editor guides as the code sets them', function (): void {
    expect(wikiPage('Using-the-block'))->toContain(...[
        sprintf('up to %d characters.', wikiIntroLimit()),
        sprintf('in a few words, up to %d characters.', Sanitizer::MAX_TITLE),
        sprintf('in plain text, up to %d characters.', Sanitizer::MAX_DETAILS),
        sprintf('such as "Yes" or "No", up to %d characters', Sanitizer::MAX_LABEL),
        sprintf('"%d of %d characters: the page shows the first %2$d"', Sanitizer::MAX_TITLE + 12, Sanitizer::MAX_TITLE),
        sprintf('up to %d steps, and moves focus', Sanitizer::MAX_STEPS),
        sprintf('"A flowchart can have up to %d steps. Remove one to add another."', Sanitizer::MAX_STEPS),
        sprintf('up to %d ("A decision can have up to %1$d choices.")', Sanitizer::MAX_CHOICES),
    ])->and(wikiPage('Writing-good-steps'))->toContain(...[
        sprintf('The block holds up to %d steps', Sanitizer::MAX_STEPS),
        sprintf('Up to %d characters.', Sanitizer::MAX_TITLE),
        sprintf('Labels hold up to %d characters.', Sanitizer::MAX_LABEL),
        sprintf('up to %d characters. Details show', Sanitizer::MAX_DETAILS),
    ])->and(wikiPage('Accessibility'))->toContain(sprintf('narrower than %d pixels', wikiChartWidth()));
});

it('quotes every message the checks give, as the code words it', function (): void {
    $codes = array_values(new ReflectionClass(Problem::class)->getConstants());
    $problems = wikiProblems();

    // Every code has an example, so a new check fails here until the page explains it
    expect(array_keys($problems))->toEqualCanonicalizing($codes);

    foreach ($problems as $problem) {
        expect(wikiPage('Using-the-block'))->toContain('| '.$problem->message().' |');
    }
});

it("quotes the editor's own words as its component and templates use them", function (): void {
    $vue = (string) file_get_contents(__DIR__.'/../../resources/js/components/fieldtypes/FlowchartFieldtype.vue');
    $templates = json_decode((string) file_get_contents(__DIR__.'/../../resources/js/flowchart/templates.json'), true, flags: JSON_THROW_ON_ERROR);
    $page = wikiPage('Using-the-block');

    foreach (['No problems found.', 'Replace with a template', 'Start from a template', 'Keep my steps', 'Add a choice', 'Remove choice', 'Then go to', 'Details (optional)'] as $words) {
        expect($vue)->toContain("'".$words."'")
            ->and($page)->toContain($words);
    }

    foreach (is_array($templates) ? $templates : [] as $template) {
        $title = is_array($template) && is_string($template['title'] ?? null) ? $template['title'] : '';
        $description = is_array($template) && is_string($template['description'] ?? null) ? $template['description'] : '';
        expect($page)->toContain('- **'.$title.'**: '.lcfirst($description));
    }
});

it('links every page from the sidebar and Home, and every link between pages names a page that exists', function (): void {
    $pages = wikiPages();
    $content = array_values(array_filter($pages, static fn (string $name): bool => ! str_starts_with($name, '_') && $name !== 'Home'));

    expect($pages)->toContain('Home', 'Using-the-block', 'Writing-good-steps', 'Accessibility', 'Reference', 'Troubleshooting', 'Project', '_Sidebar', '_Footer')
        ->and(wikiLinks('_Sidebar'))->toContain(...$content)
        ->and(wikiLinks('Home'))->toContain(...$content);

    foreach ($pages as $page) {
        expect(wikiLinks($page))->each->toBeIn($pages);
    }
});
