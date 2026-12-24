<?php

declare(strict_types=1);

use UAMSWeb\Aether\Flowchart\Model\Choice;
use UAMSWeb\Aether\Flowchart\Model\Flowchart;
use UAMSWeb\Aether\Flowchart\Model\Step;
use UAMSWeb\Aether\Flowchart\Model\Warning;
use UAMSWeb\Aether\Flowchart\Sanitizer;

/**
 * The Sanitizer turns stored block data into the model, applying the limits.
 *
 * Ported from `tests/Unit/SanitizerTest.php` in `UAMS-Web/uamswp-flowchart`,
 * with the fixtures in `tests/Fixtures/flowcharts/` keyed by this block's
 * field handles.
 *
 * @command  vendor/bin/pest tests/Unit/SanitizerTest.php
 */

/**
 * A fixture's stored block data.
 *
 * @param  string  $name  The fixture's file name without `.json`.
 * @return array<string, mixed> The block's values by field handle.
 */
function flowchartFixture(string $name): array
{
    /** @var array<string, mixed> */
    return json_decode((string) file_get_contents(__DIR__.'/../Fixtures/flowcharts/'.$name.'.json'), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * A step as stored, with every field set.
 *
 * @param  array<mixed>  $choices  As stored, so a test can plant entries that are not choices, or key them.
 * @return array<string, mixed> The stored step.
 */
function storedStep(string $id, string $title, string $type = 'next', string $next = '', array $choices = [], string $details = ''): array
{
    return ['id' => $id, 'title' => $title, 'details' => $details, 'type' => $type, 'next' => $next, 'choices' => $choices];
}

/**
 * The warning codes, in order.
 *
 * @param  list<Warning>  $warnings  The warnings.
 * @return list<string> Their codes.
 */
function warningCodes(array $warnings): array
{
    return array_map(static fn (Warning $warning): string => $warning->code, $warnings);
}

/**
 * Every string the model holds: the title, the intro, and each step's and choice's text.
 *
 * @param  Flowchart  $flowchart  The model.
 * @return list<string> The strings, in order.
 */
function modelStrings(Flowchart $flowchart): array
{
    // Collect the flowchart's own text, then each step's and each choice's
    $strings = [$flowchart->title, $flowchart->intro];
    foreach ($flowchart->steps as $step) {
        $strings[] = $step->id;
        $strings[] = $step->title;
        $strings[] = $step->details;
        $strings[] = $step->type;
        $strings[] = $step->next;
        foreach ($step->choices as $choice) {
            $strings[] = $choice->label;
            $strings[] = $choice->target;
        }
    }

    return $strings;
}

it('holds the limits the ticket sets', function (): void {
    expect([Sanitizer::MAX_STEPS, Sanitizer::MAX_CHOICES, Sanitizer::MAX_TITLE, Sanitizer::MAX_DETAILS, Sanitizer::MAX_LABEL])
        ->toBe([20, 4, 80, 300, 40]);
});

it('keeps 20 steps and 4 choices of the limits fixture, with a warning per drop', function (): void {
    // Sanitize the fixture with 22 steps and a decision of 5 choices
    $result = Sanitizer::sanitize(flowchartFixture('limits'));
    $steps = $result['flowchart']->steps;

    // Expect the first 20 steps and 4 choices, and one warning for each of the three drops
    expect($steps)->toHaveCount(20)
        ->and($steps[19]->id)->toBe('m20')
        ->and($steps[1]->choices)->toHaveCount(4)
        ->and($steps[1]->choices[3]->label)->toBe('Jonesboro')
        ->and(warningCodes($result['warnings']))->toBe([Warning::TOO_MANY_CHOICES, Warning::TOO_MANY_STEPS, Warning::TOO_MANY_STEPS])
        ->and($result['warnings'][0]->args)->toBe([2, 'Which campus are you visiting?', 5, 'Fort Smith', 4])
        ->and($result['warnings'][1]->args)->toBe([21, 'Step number 21', 20])
        ->and($result['warnings'][2]->args)->toBe([22, 'Step number 22', 20]);
});

it('keeps every fixture within the limits whole, with no warning', function (string $name): void {
    // Sanitize a fixture that breaks no limit
    $data = flowchartFixture($name);
    /** @var list<mixed> $stored */
    $stored = $data['steps'];
    $result = Sanitizer::sanitize($data);

    // Expect every step and the title kept, and nothing reported
    expect($result['warnings'])->toBe([])
        ->and($result['flowchart']->steps)->toHaveCount(count($stored))
        ->and($result['flowchart']->title)->toBe($data['block_heading']);
})->with(['simple', 'decision', 'referral', 'loop', 'long-text', 'hostile', 'invalid', 'only-loop']);

it('reads the title, heading level and intro by the block field handles', function (): void {
    // Sanitize the simple fixture
    $flowchart = Sanitizer::sanitize(flowchartFixture('simple'))['flowchart'];

    // Expect each value under the handle the fieldset gives it
    expect([$flowchart->title, $flowchart->level, $flowchart->intro])->toBe(['Getting a flu shot', 2, 'Flu shots are free for employees.']);
});

it('reads every field of a step', function (): void {
    // Sanitize a decision and a next step, each carrying the field the other type ignores
    $result = Sanitizer::sanitize(['steps' => [
        storedStep('a', 'Ask', 'decision', 'ignored', [['label' => 'Yes', 'target' => 'b'], ['label' => 'No', 'target' => 'c']], 'Some details'),
        storedStep('b', 'Go on', 'next', 'end', [['label' => 'Ignored', 'target' => 'a']]),
    ]]);
    [$ask, $go] = $result['flowchart']->steps;

    // Expect the decision to keep its choices and drop its next, and the next step the reverse
    expect([$ask->id, $ask->title, $ask->details, $ask->type, $ask->next])->toBe(['a', 'Ask', 'Some details', Step::TYPE_DECISION, ''])
        ->and(array_map(static fn (Choice $choice): array => [$choice->label, $choice->target], $ask->choices))->toBe([['Yes', 'b'], ['No', 'c']])
        ->and([$ask->isDecision(), $go->isDecision()])->toBe([true, false])
        ->and([$go->type, $go->next, $go->choices])->toBe([Step::TYPE_NEXT, Step::END, []]);
});

it('makes any type other than decision a next step', function (mixed $type): void {
    // Sanitize a step with a type that is not decision, carrying a choice
    $step = Sanitizer::sanitize(['steps' => [['title' => 'x', 'type' => $type, 'choices' => [['label' => 'a', 'target' => 'b']]]]])['flowchart']->steps[0];

    // Expect a next step with no choices
    expect([$step->type, $step->choices])->toBe([Step::TYPE_NEXT, []]);
})->with(['next', 'Decision', 'other', null, 1]);

it('keeps text as typed, apart from control characters and runs of whitespace', function (): void {
    // Sanitize text with markup, quotes, tabs, newlines and a bell character
    $title = "  Call <b>\"the\"</b>\tclinic\n\x07now  ";
    $step = Sanitizer::sanitize(['steps' => [['title' => $title, 'details' => "a\r\n\r\nb"]]])['flowchart']->steps[0];

    // Expect the markup and quotes kept, and each run of whitespace or control characters made one space
    expect($step->title)->toBe('Call <b>"the"</b> clinic now')
        ->and($step->details)->toBe('a b');
});

it('makes a value that is not a string, or not UTF-8, empty text', function (mixed $value): void {
    // Sanitize the value in every text field
    $flowchart = Sanitizer::sanitize(['block_heading' => $value, 'intro' => $value, 'steps' => [
        ['id' => $value, 'title' => $value, 'details' => $value, 'next' => $value],
        ['type' => 'decision', 'choices' => [['label' => $value, 'target' => $value], ['label' => 'b', 'target' => 'c']]],
    ]])['flowchart'];
    [$step, $decision] = $flowchart->steps;

    // Expect every one empty, and no exception
    expect([$flowchart->title, $flowchart->intro, $step->id, $step->title, $step->details, $step->next, $decision->choices[0]->label, $decision->choices[0]->target])
        ->toBe(['', '', '', '', '', '', '', '']);
})->with(['a number' => [42], 'an array' => [['x']], 'an object' => [new stdClass], 'true' => [true], 'null' => [null], 'not UTF-8' => ["\xC3\x28"]]);

it('cuts a long title, details or label to its limit from the start, with a warning', function (): void {
    // Sanitize a decision whose title, details and first label are one character past their limits
    $result = Sanitizer::sanitize(['steps' => [
        storedStep('a', 'T'.str_repeat('t', 80), 'decision', '', [['label' => 'L'.str_repeat('l', 40), 'target' => 'a'], ['label' => str_repeat('k', 40), 'target' => 'a']], 'D'.str_repeat('d', 300)),
    ]]);
    $step = $result['flowchart']->steps[0];
    $title = 'T'.str_repeat('t', 79);

    // Expect each cut to its limit, the label at the limit kept whole, and one warning per cut
    expect([$step->title, $step->details, $step->choices[0]->label, $step->choices[1]->label])
        ->toBe([$title, 'D'.str_repeat('d', 299), 'L'.str_repeat('l', 39), str_repeat('k', 40)])
        ->and(warningCodes($result['warnings']))->toBe([Warning::TITLE_TOO_LONG, Warning::DETAILS_TOO_LONG, Warning::LABEL_TOO_LONG])
        ->and($result['warnings'][0]->args)->toBe([1, 80])
        ->and($result['warnings'][1]->args)->toBe([1, $title, 300])
        ->and($result['warnings'][2]->args)->toBe([1, $title, 1, 40]);
});

it('keeps text at its limit whole', function (): void {
    // Sanitize a title, details and label exactly at their limits
    $result = Sanitizer::sanitize(['steps' => [
        storedStep('a', str_repeat('t', 80), 'decision', '', [['label' => str_repeat('l', 40), 'target' => 'a'], ['label' => 'b', 'target' => 'a']], str_repeat('d', 300)),
    ]]);
    $step = $result['flowchart']->steps[0];

    // Expect nothing cut and nothing reported
    expect([mb_strlen($step->title), mb_strlen($step->details), mb_strlen($step->choices[0]->label)])->toBe([80, 300, 40])
        ->and($result['warnings'])->toBe([]);
});

it('reads steps and choices stored under keys rather than as a list', function (): void {
    // Sanitize steps and choices keyed by name, one of each not an object
    $result = Sanitizer::sanitize(['steps' => [
        'first' => storedStep('a', 'Pick', 'decision', '', ['yes' => ['label' => 'Yes', 'target' => 'b'], 'no' => 'not a choice']),
        'second' => 'not a step',
        'third' => storedStep('b', 'Done'),
    ]]);

    // Expect the objects kept in order, and the others reported by position
    expect(array_map(static fn (Step $step): string => $step->id, $result['flowchart']->steps))->toBe(['a', 'b'])
        ->and(array_map(static fn (Warning $warning): array => $warning->args, $result['warnings']))->toBe([[1, 'Pick', 2], [2]]);
});

it('counts characters, not bytes, against a limit', function (): void {
    // Sanitize a title of 80 two-byte characters
    $result = Sanitizer::sanitize(['steps' => [storedStep('a', str_repeat('é', 80))]]);

    // Expect it kept whole
    expect($result['warnings'])->toBe([])
        ->and($result['flowchart']->steps[0]->title)->toBe(str_repeat('é', 80));
});

it('drops a step or choice that is not an object, with a warning, before applying the limits', function (): void {
    // Store two steps and two choices that are not objects among 20 steps and 2 choices that are
    $steps = [
        'not a step',
        storedStep('a', 'Pick', 'decision', '', [['label' => 'x', 'target' => 'a'], ['not', 'a', 'choice'], 7, ['label' => 'y', 'target' => 'a']]),
        ['a', 'list'],
    ];
    foreach (range(1, 19) as $n) {
        $steps[] = storedStep('s'.$n, 'Step '.$n);
    }

    $result = Sanitizer::sanitize(['steps' => $steps]);
    $kept = $result['flowchart']->steps;

    // Expect the 20 objects kept, the others dropped without using a place, and a warning for each
    expect($kept)->toHaveCount(20)
        ->and($kept[0]->id)->toBe('a')
        ->and(array_map(static fn (Choice $choice): string => $choice->label, $kept[0]->choices))->toBe(['x', 'y'])
        ->and(warningCodes($result['warnings']))->toBe([Warning::STEP_INVALID, Warning::CHOICE_INVALID, Warning::CHOICE_INVALID, Warning::STEP_INVALID])
        ->and(array_map(static fn (Warning $warning): array => $warning->args, $result['warnings']))->toBe([[1], [1, 'Pick', 2], [1, 'Pick', 3], [3]]);
});

it('reads no steps or choices from a value that is not an array', function (mixed $value): void {
    // Sanitize the value as the steps, and as a decision's choices
    $result = Sanitizer::sanitize(['steps' => $value]);
    $decision = Sanitizer::sanitize(['steps' => [['type' => 'decision', 'choices' => $value]]]);

    // Expect no steps and no choices, and nothing reported
    expect([$result['flowchart']->steps, $result['warnings']])->toBe([[], []])
        ->and([$decision['flowchart']->steps[0]->choices, $decision['warnings']])->toBe([[], []]);
})->with(['missing' => [null], 'a string' => ['steps'], 'a number' => [3]]);

it('reads the heading level from 2 to 5, else 2', function (mixed $level, int $expected): void {
    expect(Sanitizer::sanitize(['heading_level' => $level])['flowchart']->level)->toBe($expected);
})->with([
    [3, 3], [4, 4], [5, 5], ['4', 4], [2, 2], [1, 2], [6, 2], ['four', 2], ['', 2], [null, 2], [4.0, 2], [' 4', 2], ['4a', 2],
]);

it('returns the hostile fixture text unchanged, and adds no markup of its own', function (): void {
    // Sanitize the fixture whose text carries script tags, quotes, entities and Antlers delimiters
    $data = flowchartFixture('hostile');
    $flowchart = Sanitizer::sanitize($data)['flowchart'];
    /** @var list<array{title: string, details: string, choices: list<array{label: string}>}> $stored */
    $stored = $data['steps'];

    // Expect each value exactly as stored, so escaping stays the view's job
    expect($flowchart->title)->toBe($data['block_heading'])
        ->and($flowchart->intro)->toBe($data['intro'])
        ->and(array_map(static fn (Step $step): string => $step->title, $flowchart->steps))->toBe(array_column($stored, 'title'))
        ->and(array_map(static fn (Step $step): string => $step->details, $flowchart->steps))->toBe(array_column($stored, 'details'))
        ->and($flowchart->steps[1]->choices[0]->label)->toBe($stored[1]['choices'][0]['label'])
        ->and($flowchart->title)->toContain('<script>')
        ->and($flowchart->intro)->toContain('{{')
        ->and($flowchart->steps[3]->title)->toContain('{{');

    // Expect every string the model holds to be one the fixture stores, so the model holds no markup it added
    $storedStrings = [];
    array_walk_recursive($data, static function (mixed $value) use (&$storedStrings): void {
        $storedStrings[] = $value;
    });
    $added = array_values(array_filter(modelStrings($flowchart), static fn (string $text): bool => ! in_array($text, $storedStrings, true)));
    expect($added)->toBe([]);
});

it('adds no markup to plain text', function (): void {
    // Sanitize plain text in every field
    $flowchart = Sanitizer::sanitize(flowchartFixture('referral'))['flowchart'];

    // Expect no tag, entity or Antlers delimiter anywhere in the model
    expect(implode("\n", modelStrings($flowchart)))->not->toMatch('/[<>&]|\{\{|\}\}/');
});
