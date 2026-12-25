<?php

declare(strict_types=1);

/**
 * Renders each flowchart fixture through the block view, one HTML file each per background, into a directory.
 *
 * The block is printed the way a page prints it: stored values on a page builder field,
 * augmented, then `partial:page_builder/{type}`, in the minimal Statamic the Integration
 * suite boots. Every fixture that passes the checks is rendered on the White, Gray and
 * Auto backgrounds. Run by `tests/browser/a11y.spec.js`, which checks each page with axe.
 *
 * @command  php tests/browser/render.php <directory>
 */

use Illuminate\Support\Collection;
use Statamic\Facades\Antlers;
use Statamic\Fields\Fields;
use Statamic\View\Antlers\Language\Runtime\GlobalRuntimeState;
use UAMSWeb\Aether\Flowchart\Checker;
use UAMSWeb\Aether\Flowchart\Sanitizer;
use UAMSWeb\Aether\Flowchart\Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$arguments = $_SERVER['argv'] ?? [];
$out = is_array($arguments) && is_string($arguments[1] ?? null) ? $arguments[1] : '';
if ($out === '' || ! is_dir($out)) {
    fwrite(STDERR, "Pass an existing directory to write the pages into.\n");
    exit(2);
}

// Boot the Integration suite's application, as each of its tests does
$host = new class('render') extends TestCase
{
    /**
     * Boots the application.
     */
    public function boot(): void
    {
        $this->setUp();
    }
};
$host->boot();

$pages = 0;
foreach (glob(__DIR__.'/../Fixtures/flowcharts/*.json') ?: [] as $file) {
    // Only a flowchart that passes its checks prints anything
    $stored = (array) json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    if (Checker::check(Sanitizer::sanitize($stored)['flowchart']) !== []) {
        continue;
    }

    foreach (['bg-white', 'bg-gray', 'bg-auto'] as $background) {
        // Store the block on a page builder field, as an entry would, and augment it
        $fields = new Fields([['handle' => 'page_builder', 'field' => ['type' => 'aether_page_builder']]]);
        $filled = $fields->addValues(['page_builder' => [['id' => 'b1', 'type' => 'uamsweb_block_flowchart', 'enabled' => true, ...$stored, 'background_color' => $background]]]);
        $augmented = $filled instanceof Fields ? $filled->augment() : null;
        $values = $augmented instanceof Fields ? $augmented->values() : null;
        if (! $values instanceof Collection) {
            fwrite(STDERR, "The page builder field did not augment.\n");
            exit(1);
        }

        // Start from a fresh request, so `{{ once }}` links the stylesheet on every page
        GlobalRuntimeState::resetGlobalState();
        $html = (string) Antlers::parse('{{ page_builder }}{{ partial src="page_builder/{type}" }}{{ /page_builder }}', $values->all(), true);
        if (! str_contains($html, 'aether-fc__steps')) {
            fwrite(STDERR, basename($file).": the block printed no steps.\n");
            exit(1);
        }

        file_put_contents($out.'/'.basename($file, '.json').'.'.$background.'.html', $html);
        $pages++;
    }
}

// No teardown: it reads PHPUnit's runner configuration, which a script does not have
echo $pages, " pages\n";
