<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart\Model;

/**
 * A flowchart as the page shows it, after the `Sanitizer`.
 */
final readonly class Flowchart
{
    /**
     * Hold the flowchart's title, heading level, introduction and steps.
     *
     * @param  string  $title  Plain text, from the block heading.
     * @param  int  $level  The title's heading level, 2 to 5.
     * @param  string  $intro  Plain text shown under the title, or ''.
     * @param  list<Step>  $steps  At most `Sanitizer::MAX_STEPS` steps, in order.
     */
    public function __construct(
        public string $title,
        public int $level,
        public string $intro,
        public array $steps,
    ) {}
}
