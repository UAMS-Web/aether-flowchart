<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart\Tests;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\View;
use Statamic\Facades\Fieldset;
use Statamic\Testing\AddonTestCase;
use UAMSWeb\Aether\Flowchart\ServiceProvider;
use UAMSWeb\Aether\PageBuilder\Fieldtypes\PageBuilder;
use UAMSWeb\Aether\PageBuilder\ServiceProvider as PageBuilderServiceProvider;
use UAMSWeb\Aether\PageBuilder\Tags\PageBuilderBlockAutoId;
use UAMSWeb\Aether\Shared\ServiceProvider as SharedServiceProvider;

/**
 * Base class for the Integration suite: boots a minimal Statamic through
 * Orchestra Testbench with this add-on's provider registered.
 */
abstract class TestCase extends AddonTestCase
{
    /**
     * The add-on provider Statamic's test case registers before each test.
     *
     * @var string Class name of this add-on's service provider.
     */
    protected string $addonServiceProvider = ServiceProvider::class;

    /**
     * Boot, then serve the page builder's and the shared add-on's fieldsets, and register the page builder's fieldtype and block id tag.
     *
     * Statamic's test case lists only this add-on in its manifest, so neither
     * provider registers its fieldsets, fieldtypes, tags or views. The block fieldset
     * imports its heading and background color from the page builder's, which
     * import from the shared add-on's, and the block view calls the page
     * builder's block id tag. A host lists all three add-ons.
     */
    #[\Override]
    protected function setUp(): void
    {
        // Boot first, then register the page builder's fieldtype and tag
        parent::setUp();
        PageBuilder::register();
        PageBuilderBlockAutoId::register();

        // Point each namespace at its add-on's fieldsets
        Fieldset::addNamespace('aether-shared', \dirname((string) new \ReflectionClass(SharedServiceProvider::class)->getFileName(), 2).'/resources/fieldsets');
        $pageBuilder = \dirname((string) new \ReflectionClass(PageBuilderServiceProvider::class)->getFileName(), 2);
        Fieldset::addNamespace('aether-page-builder', $pageBuilder.'/resources/fieldsets');

        // Find the page builder's block wrapper and components, as its provider does in a host
        View::addLocation($pageBuilder.'/resources/views');
    }

    /**
     * Boot the page builder add-on ahead of this one, as a host does, so its block
     * registry is bound when this add-on registers its block.
     *
     * This method also gives each parallel worker its own add-on manifest.
     *
     * Testbench's workers share one application skeleton, and Testbench gives each
     * its own `services.php` and `packages.php` but not Statamic's `addons.php`.
     * On Windows two workers rewriting that file at once can fail with "Access is
     * denied" (UAMS-Web/aether-logo-list#89). Statamic reads `STATAMIC_ADDONS_CACHE`
     * when its provider registers, so it is set on every boot before that:
     * Testbench calls this method ahead of registering providers, while
     * `getEnvironmentSetUp()` runs after they have registered.
     *
     * @param  Application  $app  The application being configured.
     * @return array<int, class-string> The providers to register, in boot order.
     */
    #[\Override]
    protected function getPackageProviders($app)
    {
        // Point Statamic's add-on manifest at this worker's file, if any
        $manifest = self::addonsCachePath($_SERVER['TEST_TOKEN'] ?? null);
        if ($manifest !== null) {
            $_SERVER['STATAMIC_ADDONS_CACHE'] = $manifest;
        }

        // Put the page builder provider directly before this add-on's
        $providers = parent::getPackageProviders($app);
        $at = array_search($this->addonServiceProvider, $providers, true);
        array_splice($providers, $at === false ? \count($providers) : $at, 0, [PageBuilderServiceProvider::class]);

        return $providers;
    }

    /**
     * Give each parallel worker its own license-check cache, after Statamic's
     * test case sets the shared one.
     *
     * Every authenticated Control Panel page asks Statamic's license check, which
     * takes a file lock in the `outpost` cache store. Statamic's `AddonTestCase`
     * points that store at one directory for every worker, so on Windows a worker
     * opening the lock file while another holds it fails with "Permission denied",
     * failing whichever test was rendering a page (UAMS-Web/aether-multisite-forms#126). A directory per worker
     * keeps the lock and the cached response apart, and still keeps the response
     * between tests, so the check does not reach the network on every test.
     *
     * Statamic sets the store here rather than in `defineEnvironment()`, which runs
     * first, so the override must follow the parent call.
     *
     * @param  Application  $app  The application being configured.
     */
    #[\Override]
    protected function getEnvironmentSetUp($app): void
    {
        // Let Statamic's test case configure the environment first
        parent::getEnvironmentSetUp($app);

        // Point the license-check cache at this worker's directory, if any
        $path = self::outpostCachePath($_SERVER['TEST_TOKEN'] ?? null);
        if ($path !== null) {
            $app['config']->set('cache.stores.outpost.path', $path);
        }
    }

    /**
     * The license-check cache directory for a parallel worker token, or null
     * outside a parallel run.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's cache directory, or null without a usable token.
     */
    public static function outpostCachePath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? storage_path("framework/cache/outpost-data-{$token}") : null;
    }

    /**
     * The add-on manifest path for a parallel worker token, or null outside a
     * parallel run. It is relative to the application's base path, because
     * Statamic treats a Windows drive path as relative.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's manifest path, or null without a usable token.
     */
    public static function addonsCachePath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? "bootstrap/cache/test_{$token}_addons.php" : null;
    }

    /**
     * Give the application an encryption key, which a Control Panel request
     * needs for its session, and register the REST and GraphQL routes.
     *
     * @param  Application  $app  The application being configured.
     */
    protected function defineEnvironment($app): void
    {
        // Set an encryption key for the session
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));

        // Statamic registers the REST and GraphQL routes while booting, and only when
        // enabled, so they are enabled here; which resources they expose, and the Pro
        // edition they require, are read per request and left to each test.
        $app['config']->set('statamic.api.enabled', true);
        $app['config']->set('statamic.graphql.enabled', true);
    }
}
