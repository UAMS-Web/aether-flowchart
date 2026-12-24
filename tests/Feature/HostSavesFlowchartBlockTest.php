<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart\Tests\Feature;

use Illuminate\Validation\ValidationException;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Entry;
use Statamic\Fields\Fields;
use Tests\TestCase;
use UAMSWeb\Aether\Flowchart\Model\Step;
use UAMSWeb\Aether\Flowchart\ServiceProvider;

/**
 * Host-bound test: a page builder entry holding a Flowchart block saves, and
 * reads back, through the host's page builder and Stache.
 *
 * This class extends the HOST application's `Tests\TestCase`, which does not
 * exist in this package, so it cannot run in the standalone gate. It runs from
 * the root of the host described in `docs/DEVELOPMENT.md`, which has a `pages`
 * collection; the entry it saves is deleted afterwards.
 *
 * @command  php artisan test vendor/uams-web/aether-flowchart/tests/Feature/HostSavesFlowchartBlockTest.php
 */
final class HostSavesFlowchartBlockTest extends TestCase
{
    /**
     * The entry each test saves, deleted afterwards.
     *
     * @var ?EntryInstance The saved entry, or null before one is saved.
     */
    private ?EntryInstance $entry = null;

    /** Delete the entry the test saved. */
    #[\Override]
    protected function tearDown(): void
    {
        // Remove the test's entry from the host's content
        $this->entry?->delete();

        parent::tearDown();
    }

    /** A block with valid steps saves, keeps its step ids across a second save, and reads back as the sanitized model. */
    public function test_a_flowchart_block_round_trips_through_save_and_read(): void
    {
        // Submit a page builder value holding one Flowchart block, with no id yet on the first step, which no target names
        $steps = self::fixture('referral')['steps'];
        $steps[0]['id'] = '';
        $fields = self::fields()->addValues(['page_builder' => [[
            '_id' => 'set-1',
            'type' => ServiceProvider::BLOCK,
            'enabled' => true,
            'block_heading' => 'Getting a referral',
            'heading_level' => '3',
            'intro' => 'Start here.',
            'steps' => $steps,
            'background_color' => 'bg-gray',
            'content_width' => 'content',
        ]]]);

        // Expect the block to validate, then save the processed value on an entry
        $fields->validator()->validate();
        $this->entry = Entry::make()->collection('pages')->slug('flowchart-host-'.uniqid())->data(['title' => 'Flowchart host test', ...$fields->process()->values()->all()]);
        $this->entry->save();

        // Read it back from the Stache, and run it through the editor and a second save
        $stored = Entry::find($this->entry->id())?->get('page_builder');
        $this->assertIsArray($stored);
        $reread = self::fields()->addValues(['page_builder' => $stored])->preProcess()->values()->all();
        $again = self::fields()->addValues($reread)->process()->values()->all()['page_builder'];

        // Expect the block's values stored as given, a new id on the step that had none, and every id kept by the second save
        $block = $stored[0];
        $this->assertSame(['Getting a referral', '3', 'Start here.', 'bg-gray', 'content'], [$block['block_heading'], $block['heading_level'], $block['intro'], $block['background_color'], $block['content_width']]);
        $this->assertCount(4, $block['steps']);
        $this->assertMatchesRegularExpression('/\Astep-[0-9a-f]{8}\z/', $block['steps'][0]['id']);
        $this->assertSame(array_column($block['steps'], 'id'), array_column($again[0]['steps'], 'id'));
        $this->assertSame(['id', 'title', 'details', 'type', 'next', 'choices'], array_keys($block['steps'][0]));

        // Expect the augmented block to hand the view the sanitized steps and no warnings
        $augmented = self::fields()->addValues(['page_builder' => $stored])->augment()->values()->all()['page_builder'];
        $value = $augmented[0]['steps'];
        $this->assertContainsOnlyInstancesOf(Step::class, $value['steps']);
        $this->assertSame([], $value['warnings']);
    }

    /** A block whose steps break the checks fails validation, naming each problem. */
    public function test_a_flowchart_block_with_problems_fails_validation(): void
    {
        // Submit the invalid fixture's steps in a block
        $fields = self::fields()->addValues(['page_builder' => [[
            '_id' => 'set-1',
            'type' => ServiceProvider::BLOCK,
            'enabled' => true,
            'block_heading' => 'Broken',
            'steps' => self::fixture('invalid')['steps'],
        ]]]);

        // Expect the save to fail with one message per problem on the block's steps
        try {
            $fields->validator()->validate();
            $this->fail('The block validated.');
        } catch (ValidationException $validationException) {
            $this->assertCount(4, $validationException->errors()['page_builder.0.steps'] ?? []);
        }
    }

    /**
     * The fields of a blueprint holding a page builder field, as a page blueprint does.
     *
     * @return Fields The fields.
     */
    private static function fields(): Fields
    {
        return Blueprint::make('flowchart_host_test')->setContents(['fields' => [
            ['handle' => 'page_builder', 'field' => ['type' => 'aether_page_builder']],
        ]])->fields();
    }

    /**
     * A flowchart fixture's stored block data.
     *
     * @param  string  $name  The fixture's file name without `.json`.
     * @return array{steps: list<array<string, mixed>>} The block's values by field handle.
     */
    private static function fixture(string $name): array
    {
        /** @var array{steps: list<array<string, mixed>>} */
        return json_decode((string) file_get_contents(__DIR__.'/../Fixtures/flowcharts/'.$name.'.json'), true, flags: JSON_THROW_ON_ERROR);
    }
}
