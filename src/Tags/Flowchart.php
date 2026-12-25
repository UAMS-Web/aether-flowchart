<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart\Tags;

use Illuminate\Support\Facades\Cache;
use Psr\Log\LoggerInterface;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Flowchart\Chart;
use UAMSWeb\Aether\Flowchart\Renderer;
use UAMSWeb\Aether\Flowchart\Sanitizer;

/**
 * The `{{ aether_flowchart }}` tag pair: the text version of the Flowchart block in its context.
 *
 * It reads the block's stored values from the context, sanitizes them, and
 * gives the pair `valid`, `wrapper_class` and, for a flowchart the page may show, the
 * `Renderer` view: `heading`, `heading_id`, `heading_tag`, `intro` and `items`, and
 * `chart`, the chart's `img` source, or null when the page shows the list alone.
 * A flowchart with no steps, or one that fails the checks, gives only
 * `valid` false, so the block prints nothing.
 *
 * ```antlers
 * {{ aether_flowchart :id="block_id" }}{{ if valid }}...{{ /if }}{{ /aether_flowchart }}
 * ```
 */
class Flowchart extends Tags
{
    /**
     * The handle the block view calls the tag by.
     *
     * @var string The tag handle
     */
    protected static $handle = 'aether_flowchart';

    /**
     * The block's view values.
     *
     * @return array<string, mixed> `valid` and `wrapper_class`, and the view and the chart when the flowchart may be shown.
     */
    public function index(): array
    {
        // Read the block's stored values, as the fieldset stores them
        $data = [];
        foreach (['block_heading', 'heading_level', 'intro', 'steps', 'content_width'] as $key) {
            $data[$key] = $this->context->raw($key);
        }

        // Render the sanitized flowchart under the block's id
        $id = $this->params->get('id');
        $flowchart = Sanitizer::sanitize($data)['flowchart'];
        $view = Renderer::render($flowchart, is_string($id) && $id !== '' ? $id : 'aether-flowchart');
        if ($view === null) {
            return ['valid' => false];
        }

        // Give the view, and the chart beside it when it can be drawn
        $logger = app(LoggerInterface::class);

        return [
            'valid' => true,
            'wrapper_class' => 'aether-fc aether-fc--'.($data['content_width'] === 'content' ? 'content' : 'wide'),
            ...$view,
            'chart' => Chart::uri($flowchart, $data['steps'], Cache::store(), $logger),
        ];
    }
}
