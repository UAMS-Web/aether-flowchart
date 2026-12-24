<?php

declare(strict_types=1);

use UAMSWeb\Aether\Flowchart\Renderer;
use UAMSWeb\Aether\Flowchart\Sanitizer;

/**
 * The Renderer works out every sentence, link and id the block view prints.
 *
 * Ported from the sentence tests of `tests/Unit/RendererTest.php` in
 * `UAMS-Web/uamswp-flowchart`; the markup itself is tested by
 * `tests/Integration/FlowchartBlockViewTest.php`.
 *
 * @command  vendor/bin/pest tests/Unit/RendererTest.php
 */

/**
 * The view of stored block data, under the prefix `fc`, whether or not it passes the checks.
 *
 * @param  array<string, mixed>  $data  The block's values by field handle.
 * @return array<string, mixed> The view.
 */
function rendererView(array $data): array
{
    return Renderer::view(Sanitizer::sanitize($data)['flowchart'], 'fc');
}

/**
 * A sentence of the view as the page reads it, with the link text in brackets and its target after.
 *
 * @param  mixed  $sentence  A sentence of the view, or null.
 * @return ?string The sentence, such as `Then go to [step 2: Title](#fc-s2).`, or null.
 */
function rendererSentence(mixed $sentence): ?string
{
    if (! is_array($sentence)) {
        return null;
    }

    $before = is_string($sentence['before'] ?? null) ? $sentence['before'] : '';
    $href = is_string($sentence['href'] ?? null) ? $sentence['href'] : '';
    $link = is_string($sentence['link'] ?? null) ? $sentence['link'] : '';
    $after = is_string($sentence['after'] ?? null) ? $sentence['after'] : '';

    return $before.($href === '' ? $link : '['.$link.']('.$href.')').$after;
}

/**
 * The view's steps, each as its id, title, details, choice sentences and next line.
 *
 * @param  array<string, mixed>  $view  The view.
 * @return list<array{id: mixed, title: mixed, details: mixed, choices: list<?string>, next_line: ?string}> The steps.
 */
function rendererSteps(array $view): array
{
    $items = is_array($view['items'] ?? null) ? $view['items'] : [];
    $steps = [];
    foreach ($items as $item) {
        if (! is_array($item)) {
            continue;
        }

        $choices = is_array($item['choices'] ?? null) ? $item['choices'] : [];
        $steps[] = [
            'id' => $item['id'] ?? null,
            'title' => $item['title'] ?? null,
            'details' => $item['details'] ?? null,
            'choices' => array_values(array_map(rendererSentence(...), $choices)),
            'next_line' => rendererSentence($item['next_line'] ?? null),
        ];
    }

    return $steps;
}

/**
 * The sentences a decision's choices print: one step "Pick" with the given choices, and two more steps.
 *
 * @param  list<array{label: string, target: string}>  $choices  The stored choices.
 * @return list<?string> The sentences.
 */
function rendererChoices(array $choices): array
{
    $view = rendererView(['block_heading' => 'T', 'steps' => [
        ['id' => 'a', 'title' => 'Pick', 'type' => 'decision', 'choices' => $choices],
        ['id' => 'b', 'title' => 'Call the clinic'],
        ['id' => 'c', 'title' => '', 'next' => 'end'],
    ]]);

    return rendererSteps($view)[0]['choices'];
}

it('gives the heading, its id and level, the intro, and each step under an id unique to the block', function (): void {
    $view = rendererView([...flowchartFixture('simple'), 'heading_level' => 4]);

    expect($view['heading'])->toBe('Getting a flu shot')
        ->and($view['heading_id'])->toBe('fc-title')
        ->and($view['heading_tag'])->toBe('h4')
        ->and($view['intro'])->toBe('Flu shots are free for employees.')
        ->and(array_column(rendererSteps($view), 'id'))->toBe(['fc-s1', 'fc-s2', 'fc-s3']);
});

it('links each choice to its step, and rejoins with "Then go to step 2" (referral.json)', function (): void {
    expect(rendererSteps(rendererView(flowchartFixture('referral'))))->toBe([
        [
            'id' => 'fc-s1',
            'title' => 'Talk to your primary care provider',
            'details' => 'Ask whether a spine referral is right for you.',
            'choices' => [],
            'next_line' => null,
        ],
        [
            'id' => 'fc-s2',
            'title' => 'Do you have a referral?',
            'details' => '',
            'choices' => [
                'If yes, go to [step 4: Schedule your visit](#fc-s4).',
                'If no, go to [step 3: Ask for a referral](#fc-s3).',
            ],
            'next_line' => null,
        ],
        [
            'id' => 'fc-s3',
            'title' => 'Ask for a referral',
            'details' => '',
            'choices' => [],
            'next_line' => 'Then go to [step 2: Do you have a referral?](#fc-s2)',
        ],
        [
            'id' => 'fc-s4',
            'title' => 'Schedule your visit',
            'details' => '',
            'choices' => [],
            'next_line' => 'This is the last step.',
        ],
    ]);
});

it('writes a choice as "If" and one lowercase word, or as its label and a colon', function (): void {
    expect(rendererChoices([
        ['label' => 'YES', 'target' => 'b'],
        ['label' => 'Insured through Arkansas Medicaid', 'target' => 'b'],
        ['label' => "Not\tsure", 'target' => 'c'],
        ['label' => 'Émigré', 'target' => 'a'],
    ]))->toBe([
        'If yes, go to [step 2: Call the clinic](#fc-s2).',
        'Insured through Arkansas Medicaid: go to [step 2: Call the clinic](#fc-s2).',
        'Not sure: go to [step 3](#fc-s3).',
        'If émigré, go to [step 1: Pick](#fc-s1).',
    ]);
});

it('says when a choice has no step, and reads a choice with no label as "Go to"', function (): void {
    expect(rendererChoices([
        ['label' => 'Yes', 'target' => ''],
        ['label' => 'Not yet', 'target' => 'gone'],
        ['label' => '', 'target' => 'b'],
        ['label' => '', 'target' => ''],
    ]))->toBe([
        'If yes, no step is chosen yet.',
        'Not yet: no step is chosen yet.',
        'Go to [step 2: Call the clinic](#fc-s2).',
        'No step is chosen yet.',
    ]);
});

it('ends a link with a period only when the title does not end a sentence', function (string $title, string $expected): void {
    $view = rendererView(['block_heading' => 'T', 'steps' => [
        ['id' => 'a', 'title' => 'Start', 'next' => 'b'],
        ['id' => 'b', 'title' => 'Skip', 'next' => 'd'],
        ['id' => 'c', 'title' => 'Unused'],
        ['id' => 'd', 'title' => $title, 'next' => 'end'],
    ]]);

    expect(rendererSteps($view)[1]['next_line'])->toBe($expected);
})->with([
    ['Done', 'Then go to [step 4: Done](#fc-s4).'],
    ['Done?', 'Then go to [step 4: Done?](#fc-s4)'],
    ['Done!', 'Then go to [step 4: Done!](#fc-s4)'],
    ['Done.', 'Then go to [step 4: Done.](#fc-s4)'],
    ['Done:', 'Then go to [step 4: Done:](#fc-s4).'],
]);

it('prints no "Then" line for the step below, for a next target that is not a step, or for a decision', function (): void {
    $steps = rendererSteps(rendererView(['block_heading' => 'T', 'steps' => [
        ['id' => 'a', 'title' => 'Start', 'next' => 'b'],
        ['id' => 'b', 'title' => 'Next', 'next' => 'gone'],
        ['id' => 'c', 'title' => 'Pick', 'type' => 'decision', 'next' => 'a', 'choices' => [['label' => 'Yes', 'target' => 'a']]],
    ]]));

    expect(array_column($steps, 'next_line'))->toBe([null, null, null]);
});

it('names a step with no title by its number alone', function (): void {
    $steps = rendererSteps(rendererView(['block_heading' => 'T', 'steps' => [
        ['id' => 'a', 'title' => 'Start', 'next' => 'c'],
        ['id' => 'b', 'title' => 'Skipped'],
        ['id' => 'c', 'title' => '', 'next' => 'end'],
    ]]));

    expect($steps[0]['next_line'])->toBe('Then go to [step 3](#fc-s3).');
});

it('renders a flowchart that passes the checks, and nothing for one that fails them or has no steps', function (): void {
    $render = static fn (array $data): ?array => Renderer::render(Sanitizer::sanitize($data)['flowchart'], 'fc');

    expect($render(flowchartFixture('referral')))->toBe(rendererView(flowchartFixture('referral')))
        ->and($render(flowchartFixture('invalid')))->toBeNull()
        ->and($render(['block_heading' => 'T', 'steps' => []]))->toBeNull();
});

it('gives each sentence its text before the link, the link and its target, and its text after', function (): void {
    $items = rendererView(flowchartFixture('referral'))['items'];

    expect(is_array($items) ? array_column($items, 'next_line') : null)->toBe([
        null,
        null,
        ['before' => 'Then go to ', 'href' => '#fc-s2', 'link' => 'step 2: Do you have a referral?', 'after' => ''],
        ['before' => '', 'href' => '', 'link' => 'This is the last step.', 'after' => ''],
    ]);
});
