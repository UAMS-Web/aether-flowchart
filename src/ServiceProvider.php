<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart;

use Illuminate\Support\Facades\View;
use Statamic\Providers\AddonServiceProvider;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Statamic serves `resources/fieldsets/` as
 * `aether-flowchart::<handle>`. `bootAddon()` serves the block's view and
 * registers the Flowchart block with the page builder.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The block this add-on adds to the page builder replicator.
     */
    public const string BLOCK = 'uamsweb_block_flowchart';

    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default holds no executable line, so coverage reports each item as uncovered
    // although tests/Unit/ViteBuildTest.php pins the whole array against vite.config.js.
    // The one marker below removes all four item mutants, for that one reason.
    // check-mutate-ignore-breadth reports a marker that removes more than one, so it is recorded
    // in tests/mutate-ignore-breadth.baseline.json; remove that entry when the marker goes.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Serve the block's view under the name the page builder calls, after the host's views
        View::addLocation(__DIR__.'/../resources/views');

        // Offer the block in the page builder
        self::registerWithPageBuilder($this->app->make(BlockRegistry::class));

        // Publish the block's stylesheet, which the view links once per page, under the add-on's
        // tag: Statamic publishes that tag on install because the add-on has Vite assets, and a
        // host publishes it again after an upgrade with `vendor:publish --tag=aether-flowchart`
        $this->publishes([__DIR__.'/../resources/front/flowchart.css' => public_path('vendor/aether-flowchart/css/flowchart.css')], 'aether-flowchart');
    }

    /**
     * Register the block on the page builder's registry.
     *
     * The page builder binds the registry when it registers, so it is bound by the
     * time this runs from `bootAddon()`. A handle listed in the page builder's
     * `blocks.disabled` config is still left out of the picker.
     *
     * @param  BlockRegistry  $registry  The registry the page builder binds.
     */
    public static function registerWithPageBuilder(BlockRegistry $registry): void
    {
        // The Flowchart block, in the page builder's Interactive group (the registry's default group)
        $registry->registerBlock(self::BLOCK, 'aether-flowchart::'.self::BLOCK, [
            'display' => 'Flowchart',
        ]);
    }
}
