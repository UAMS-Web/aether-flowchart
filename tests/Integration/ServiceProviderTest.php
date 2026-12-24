<?php

declare(strict_types=1);

use Statamic\Facades\Addon;
use Statamic\Facades\Antlers;
use Statamic\Fields\Field;
use UAMSWeb\Aether\Flowchart\ServiceProvider;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * The add-on boots inside a minimal Statamic.
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderTest.php
 */
it('is discovered by Statamic as an add-on', function (): void {
    // Expect the add-on among those Statamic booted
    expect(Addon::all()->map->package()->all())->toContain('uams-web/aether-flowchart');
});

it('publishes its config file under the tag the README names', function (): void {
    // Read the paths published under the config tag
    $paths = ServiceProvider::pathsToPublish(null, 'aether-flowchart-config');

    // Expect the package config to publish to the app's config directory
    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/aether-flowchart.php')])
        ->and(array_values($paths))->toBe([config_path('aether-flowchart.php')]);
});

it('holds no settings yet in its config file', function (): void {
    // Expect the published config to be an empty array
    expect(require __DIR__.'/../../config/aether-flowchart.php')->toBe([]);
});

it('registers the block on the page builder registry when the application boots', function (): void {
    // Expect the booted add-on to have registered the block on the registry the page builder binds
    expect(app(BlockRegistry::class)->handles(BlockRegistry::BLOCK))->toContain('uamsweb_block_flowchart');
});

it('registers the block as Flowchart in the Interactive group, importing its own fieldset', function (): void {
    // Register on a fresh registry
    $registry = new BlockRegistry;
    ServiceProvider::registerWithPageBuilder($registry);

    /** @var array<string, array{sets: array<string, array<string, mixed>>}> $groups */
    $groups = $registry->grouped(BlockRegistry::BLOCK);

    // Expect the one block, listed as Flowchart and importing this add-on's fieldset
    expect($registry->handles(BlockRegistry::BLOCK))->toBe(['uamsweb_block_flowchart'])
        ->and(array_keys($groups))->toBe(['interactive'])
        ->and($groups['interactive']['sets']['uamsweb_block_flowchart']['display'])->toBe('Flowchart')
        ->and($groups['interactive']['sets']['uamsweb_block_flowchart']['fields'])->toBe([['import' => 'aether-flowchart::uamsweb_block_flowchart']]);
});

it('drops the block from the picker when the page builder config disables it', function (): void {
    // Register a control block beside it, then turn only the Flowchart block off in the page builder's config
    app(BlockRegistry::class)->registerBlock('control_block', 'x::control_block');
    config()->set('aether-page-builder.blocks.disabled', ['uamsweb_block_flowchart']);

    /** @var array<string, array{sets: array<string, mixed>}> $groups */
    $groups = app(BlockRegistry::class)->grouped(BlockRegistry::BLOCK);
    $offered = array_merge(...array_values(array_map(static fn (array $group): array => array_keys($group['sets']), $groups)));

    // Expect the block registered but not offered, while the control block still is
    expect(app(BlockRegistry::class)->handles(BlockRegistry::BLOCK))->toContain('uamsweb_block_flowchart')
        ->and($offered)->not->toContain('uamsweb_block_flowchart')
        ->and($offered)->toContain('control_block');
});

it('offers the block in the picker when the config leaves it on', function (): void {
    /** @var array<string, array{sets: array<string, mixed>}> $groups */
    $groups = app(BlockRegistry::class)->grouped(BlockRegistry::BLOCK);

    // Expect the block in the Interactive group
    expect(array_keys($groups['interactive']['sets']))->toContain('uamsweb_block_flowchart');
});

it('serves the block fieldset with the heading, the steps and the display settings', function (): void {
    // Read the fieldset's fields as Statamic resolves them
    $types = [];
    foreach (flowchartBlockFields()->all() as $handle => $field) {
        $types[$handle] = $field instanceof Field ? $field->type() : null;
    }

    // Expect each field by the handle stored data depends on, with its type
    expect($types)->toBe([
        'block_heading' => 'text',
        'heading_level' => 'select',
        'intro' => 'textarea',
        'steps' => 'aether_flowchart',
        'background_color' => 'select',
        'content_width' => 'select',
    ]);
});

it('requires the heading and the steps, and limits the intro to 300 characters', function (): void {
    // Read a field's own validation rules
    $rules = static function (string $handle): mixed {
        $rules = flowchartBlockField($handle)->rules();

        return is_array($rules) ? $rules[$handle] ?? null : null;
    };

    // Expect the heading and the steps required, and the intro optional with its limit
    expect($rules('block_heading'))->toContain('required')
        ->and($rules('steps'))->toContain('required')
        ->and($rules('intro'))->toBe(['max:300', 'nullable'])
        ->and(flowchartBlockField('intro')->get('character_limit'))->toBe(300);
});

it('offers heading levels 2 to 5 defaulting to 2, the simple background colors, and two widths defaulting to wide', function (): void {
    // Read a select field's option keys
    $options = static fn (string $handle): array => array_column((array) flowchartBlockField($handle)->get('options'), 'key');

    // Expect the levels and widths this block offers, and the page builder's simple background colors
    expect($options('heading_level'))->toBe(['2', '3', '4', '5'])
        ->and(flowchartBlockField('heading_level')->defaultValue())->toBe('2')
        ->and($options('background_color'))->toBe(['bg-auto', 'bg-white', 'bg-gray'])
        ->and(flowchartBlockField('background_color')->defaultValue())->toBe('bg-auto')
        ->and($options('content_width'))->toBe(['wide', 'content'])
        ->and(flowchartBlockField('content_width')->defaultValue())->toBe('wide');
});

it('serves the block view under the name the page builder calls, printing nothing yet', function (): void {
    // Find the view by the name the page builder calls
    $path = app('view')->getFinder()->find('page_builder._uamsweb_block_flowchart');

    // Expect it to resolve from this add-on's directory and to print nothing for a block with a heading
    expect(realpath($path))->toBe(realpath(\dirname(__DIR__, 2).'/resources/views/page_builder/_uamsweb_block_flowchart.antlers.html'))
        ->and(trim((string) Antlers::parse((string) file_get_contents($path), ['block_heading' => 'Referral path'])))->toBe('');
});
