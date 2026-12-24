<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\FieldtypeRepository;
use UAMSWeb\Aether\Flowchart\Fieldtypes\Flowchart;
use UAMSWeb\Aether\Flowchart\Sanitizer;

/**
 * The `aether_flowchart` fieldtype stores the step list, validates it with the checks, and hands the view the sanitized steps.
 *
 * @command  vendor/bin/pest tests/Integration/FlowchartFieldtypeTest.php
 */

/**
 * The fieldtype, attached to a `steps` field.
 *
 * @return Flowchart The fieldtype.
 */
function flowchartFieldtype(): Flowchart
{
    /** @var Flowchart */
    return new Field('steps', ['type' => 'aether_flowchart'])->fieldtype();
}

/**
 * The validation errors for a Flowchart block holding these values, keyed by field handle.
 *
 * @param  array<string, mixed>  $values  The block's values.
 * @return array<string, list<string>> The errors, empty when the block saves.
 */
function flowchartBlockErrors(array $values): array
{
    // Fill the block fieldset with the values
    $fields = flowchartBlockFields()->addValues($values);
    if (! $fields instanceof Fields) {
        throw new RuntimeException('The block fieldset did not take the values.');
    }

    // Validate them as a save does
    try {
        $fields->validate();
    } catch (ValidationException $validationException) {
        /** @var array<string, list<string>> */
        return $validationException->errors();
    }

    return [];
}

it('is registered under the aether_flowchart handle', function (): void {
    expect(app(FieldtypeRepository::class)->find('aether_flowchart'))->toBeInstanceOf(Flowchart::class)
        ->and(Flowchart::handle())->toBe('aether_flowchart');
});

it('fails a block with the invalid.json steps with one message per problem', function (): void {
    expect(flowchartBlockErrors(flowchartFixture('invalid')))->toBe(['steps' => [
        "Choice 2 of step 2, 'Choose a path', does not go to a step. Choose one.",
        "Step 3, 'One choice only', is a decision with fewer than two choices. Add a choice, or make it a step.",
        'Step 4 has no title. Add one.',
        "Step 5, 'Nobody points here', cannot be reached from step 1. Point a choice or a next step to it, or remove it.",
    ]]);
});

it('saves a block with valid steps', function (string $name): void {
    expect(flowchartBlockErrors(flowchartFixture($name)))->toBe([]);
})->with(['referral', 'simple', 'decision', 'loop']);

it('fails a flowchart that only loops, and a block with no steps', function (): void {
    expect(flowchartBlockErrors(flowchartFixture('only-loop')))->toBe(['steps' => ['No path from step 1 ends. Make at least one step the last step.']])
        ->and(array_keys(flowchartBlockErrors(['block_heading' => 'A flowchart', 'steps' => []])))->toBe(['steps']);
});

it('leaves the missing title to the block heading field', function (): void {
    // Validate the referral steps with no heading
    $errors = flowchartBlockErrors([...flowchartFixture('referral'), 'block_heading' => '']);

    // Expect the heading to fail on its own, and the steps to pass
    expect(array_keys($errors))->toBe(['block_heading']);
});

it('stores the step list only, as plain arrays with every field', function (): void {
    // Process steps carrying an extra key, a missing field, values that are not text, and entries that are not steps
    $stored = flowchartFieldtype()->process([
        ['id' => 'a', 'title' => 'Ask', 'type' => 'decision', 'choices' => [['label' => 'Yes', 'target' => 'b', '_open' => true], 'x', ['label' => 7]], '_open' => true],
        'not a step',
        ['id' => 'b', 'title' => ['x'], 'details' => 'More', 'type' => 'next', 'next' => 'end', 'choices' => 'none'],
    ]);

    // Expect each step with exactly its six fields, as text, and its choices with a label and target each
    expect($stored)->toBe([
        ['id' => 'a', 'title' => 'Ask', 'details' => '', 'type' => 'decision', 'next' => '', 'choices' => [['label' => 'Yes', 'target' => 'b'], ['label' => '', 'target' => '']]],
        ['id' => 'b', 'title' => '', 'details' => 'More', 'type' => 'next', 'next' => 'end', 'choices' => []],
    ])
        ->and(flowchartFieldtype()->process('not a list'))->toBe([])
        ->and(flowchartFieldtype()->preProcess(null))->toBe([]);
});

it('gives a step without an id a new one, and keeps every id across saves', function (): void {
    // Save the referral steps with the second step's id removed, then save the result again
    /** @var list<array<string, mixed>> $steps */
    $steps = flowchartFixture('referral')['steps'];
    $steps[1]['id'] = '';
    $first = flowchartFieldtype()->process($steps);
    $second = flowchartFieldtype()->process(flowchartFieldtype()->preProcess($first));
    $ids = array_column($first, 'id');

    // Expect the other ids unchanged, a new unique id on the second step, and the same list after the second save
    expect([$ids[0], ...array_slice($ids, 2)])->toBe([$steps[0]['id'], ...array_slice(array_column($steps, 'id'), 2)])
        ->and($ids[1])->toMatch('/\Astep-[0-9a-f]{8}\z/')
        ->and(array_unique($ids))->toHaveCount(count($ids))
        ->and($second)->toBe($first);
});

it('draws a new id again while it is one another step uses', function (): void {
    // A fieldtype whose ids come from a list: first the id of a stored step, then the id just given, then a free one
    $fieldtype = new class extends Flowchart
    {
        /** @var list<string> The ids to hand out, in order. */
        public array $ids = ['step-00000001', 'step-00000001', 'step-00000002', 'step-00000003'];

        #[Override]
        protected function newId(): string
        {
            return (string) array_shift($this->ids);
        }
    };

    // Process a stored step and two steps without an id
    $ids = array_column($fieldtype->process([['id' => 'step-00000001', 'title' => 'Kept'], ['title' => 'New'], ['title' => 'Also new']]), 'id');

    // Expect the stored id kept, and each new step to skip the ids already in use
    expect($ids)->toBe(['step-00000001', 'step-00000002', 'step-00000003']);
});

it('gives a stored step without an id a new one for the editor, keeping the others', function (): void {
    // Read the referral steps for the editor with the third step's id removed, then save what the editor read
    /** @var list<array<string, mixed>> $steps */
    $steps = flowchartFixture('referral')['steps'];
    $steps[2]['id'] = '';
    $read = flowchartFieldtype()->preProcess($steps);
    $ids = array_column($read, 'id');

    // Expect the other ids unchanged, a new unique id on the third step, and the save to keep it
    expect([...array_slice($ids, 0, 2), $ids[3]])->toBe([$steps[0]['id'], $steps[1]['id'], $steps[3]['id']])
        ->and($ids[2])->toMatch('/\Astep-[0-9a-f]{8}\z/')
        ->and(array_unique($ids))->toHaveCount(4)
        ->and(flowchartFieldtype()->process($read))->toBe($read);
});

it('stores a step or choice missing a field with that field empty', function (): void {
    expect(flowchartFieldtype()->process([['id' => 'a', 'choices' => [[]]]]))->toBe([
        ['id' => 'a', 'title' => '', 'details' => '', 'type' => '', 'next' => '', 'choices' => [['label' => '', 'target' => '']]],
    ]);
});

it('gives each of several steps without an id a different one', function (): void {
    $ids = array_column(flowchartFieldtype()->process(array_fill(0, 20, ['title' => 'Step'])), 'id');

    expect(array_unique($ids))->toHaveCount(20);
});

it('hands the view the Sanitizer steps and warnings for hostile and over-limit input', function (string $name): void {
    // Augment the stored steps, and sanitize them directly
    /** @var list<array<string, mixed>> $steps */
    $steps = flowchartFixture($name)['steps'];
    $augmented = flowchartFieldtype()->augment(flowchartFieldtype()->process($steps));
    $sanitized = Sanitizer::sanitize(['steps' => $steps]);

    // Expect the same steps and the same warnings
    expect($augmented['steps'])->toEqual($sanitized['flowchart']->steps)
        ->and($augmented['warnings'])->toEqual($sanitized['warnings']);
})->with(['hostile', 'limits']);

it('keeps the warnings for what the limits drop, so nothing is dropped silently', function (): void {
    $augmented = flowchartFieldtype()->augment(flowchartFieldtype()->process(flowchartFixture('limits')['steps']));

    expect($augmented['steps'])->toHaveCount(20)
        ->and($augmented['warnings'])->toHaveCount(3);
});
