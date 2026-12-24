<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart\Tests\Feature;

use Statamic\Facades\Addon;
use Tests\TestCase;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * Host-bound test: a real Statamic host that installs this add-on and
 * `uams-web/aether-page-builder` lists the add-on and offers the Flowchart block.
 *
 * This class extends the HOST application's `Tests\TestCase`, which does not
 * exist in this package, so it cannot run in the standalone gate (`composer ci`
 * has no `Feature` suite and static analysis excludes this directory). It runs
 * from the root of the host described in `docs/DEVELOPMENT.md`, with the add-on
 * installed through a path repository.
 *
 * @command  php artisan test vendor/uams-web/aether-flowchart/tests/Feature/HostRegistersFlowchartBlockTest.php
 */
final class HostRegistersFlowchartBlockTest extends TestCase
{
    /** The host discovered the package and lists it as an add-on. */
    public function test_the_host_lists_the_addon(): void
    {
        // Expect this add-on among the add-ons the host discovered
        $this->assertContains('uams-web/aether-flowchart', Addon::all()->map->package()->all());
    }

    /** The host's page builder registry holds the Flowchart block. */
    public function test_the_registry_holds_the_flowchart_block(): void
    {
        // Expect the block among the handles the add-ons registered
        $this->assertContains('uamsweb_block_flowchart', $this->app->make(BlockRegistry::class)->handles(BlockRegistry::BLOCK));
    }
}
