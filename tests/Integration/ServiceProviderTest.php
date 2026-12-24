<?php

declare(strict_types=1);

use Statamic\Facades\Addon;
use Statamic\Facades\Antlers;
use Statamic\Facades\Fieldset;
use Symfony\Component\Yaml\Yaml;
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

it('serves the block fieldset with only the required block heading from the page builder', function (): void {
    // Find the fieldset by its namespaced handle and read its source
    $fieldset = Fieldset::find('aether-flowchart::uamsweb_block_flowchart');
    /** @var array{fields: list<array{handle: string, field: string, config: array{validate: list<string>}}>} $source */
    $source = Yaml::parseFile(\dirname(__DIR__, 2).'/resources/fieldsets/uamsweb_block_flowchart.yaml');

    // Expect it to resolve, with the one heading field imported from the page builder and required
    expect($fieldset)->not->toBeNull()
        ->and(array_column($source['fields'], 'handle'))->toBe(['block_heading'])
        ->and($source['fields'][0]['field'])->toBe('aether-page-builder::uamsweb_common_block.block_heading')
        ->and($source['fields'][0]['config']['validate'])->toBe(['required']);
});

it('serves the block view under the name the page builder calls, printing nothing yet', function (): void {
    // Find the view by the name the page builder calls
    $path = app('view')->getFinder()->find('page_builder._uamsweb_block_flowchart');

    // Expect it to resolve from this add-on's directory and to print nothing for a block with a heading
    expect(realpath($path))->toBe(realpath(\dirname(__DIR__, 2).'/resources/views/page_builder/_uamsweb_block_flowchart.antlers.html'))
        ->and(trim((string) Antlers::parse((string) file_get_contents($path), ['block_heading' => 'Referral path'])))->toBe('');
});
