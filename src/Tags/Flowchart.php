<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart\Tags;

use Statamic\Tags\Tags;
use UAMSWeb\Aether\Flowchart\Renderer;
use UAMSWeb\Aether\Flowchart\Sanitizer;

/**
 * The `{{ aether_flowchart }}` tag pair: the text version of the Flowchart block in its context.
 *
 * It reads the block's stored values from the context, sanitizes them, and
 * gives the pair `valid`, `wrapper_class` and, for a flowchart the page may show, the
 * `Renderer` view: `heading`, `heading_id`, `heading_tag`, `intro` and `items`.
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
     * @return array<string, mixed> `valid` and `wrapper_class`, and the view when the flowchart may be shown.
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
        $view = Renderer::render(Sanitizer::sanitize($data)['flowchart'], is_string($id) && $id !== '' ? $id : 'aether-flowchart');

        // Give the view, or only the flag that hides the block
        return $view === null ? ['valid' => false] : ['valid' => true, 'wrapper_class' => 'aether-fc aether-fc--'.($data['content_width'] === 'content' ? 'content' : 'wide'), ...$view];
    }
}
