<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart\Fieldtypes;

use Statamic\Fields\Fieldtype;
use UAMSWeb\Aether\Flowchart\Model\Step;
use UAMSWeb\Aether\Flowchart\Model\Warning;
use UAMSWeb\Aether\Flowchart\Rules\FlowchartSteps;
use UAMSWeb\Aether\Flowchart\Sanitizer;

/**
 * The `aether_flowchart` fieldtype: one field holding a flowchart's whole step list.
 *
 * Its value is a list of steps, each `id`, `title`, `details`, `type`, `next`
 * and `choices` (each `label` and `target`). A step's target is another step's
 * id, so a step gets an id the first time it is saved and keeps it. A save
 * fails with the `Checker`'s messages, and the page receives the steps and
 * warnings the `Sanitizer` returns.
 *
 * The Control Panel editor is a separate component.
 *
 * @phpstan-type StoredStep array{id: string, title: string, details: string, type: string, next: string, choices: list<array{label: string, target: string}>}
 */
class Flowchart extends Fieldtype
{
    /**
     * The handle stored data and blueprints name this fieldtype by.
     *
     * @var string The fieldtype handle
     */
    protected static $handle = 'aether_flowchart';

    /**
     * The validation rules for the step list.
     *
     * @return list<FlowchartSteps> The rule that runs the checks.
     */
    #[\Override]
    public function rules(): array
    {
        return [new FlowchartSteps];
    }

    /**
     * The step list as the Control Panel editor reads it, with an id on each step.
     *
     * A step stored without an id (written by hand or imported) gets one here, so
     * the editor's target menus can offer it; the save then keeps that id.
     *
     * @param  mixed  $data  The stored value.
     * @return list<StoredStep> The steps, each with every field.
     */
    #[\Override]
    public function preProcess($data): array
    {
        return $this->withIds(self::steps($data));
    }

    /**
     * The step list as it is stored: plain arrays, every field set, and an id on each step.
     *
     * A step saved without an id gets a new one that no other step uses, and an
     * existing id is never changed, so the targets that name it stay valid.
     *
     * @param  mixed  $data  The submitted value.
     * @return list<StoredStep> The steps to store.
     */
    #[\Override]
    public function process($data): array
    {
        return $this->withIds(self::steps($data));
    }

    /**
     * The steps with an id on each: a step without one gets a new id no other step uses.
     *
     * @param  list<StoredStep>  $steps  The shaped steps.
     * @return list<StoredStep> The steps, each with an id.
     */
    private function withIds(array $steps): array
    {
        // Collect the ids already in use
        $used = array_column($steps, 'id');

        // Give each step without an id one no other step uses
        foreach ($steps as $index => $step) {
            if ($step['id'] === '') {
                do {
                    $id = $this->newId();
                } while (in_array($id, $used, true));

                $steps[$index]['id'] = $id;
                $used[] = $id;
            }
        }

        return $steps;
    }

    /**
     * The sanitized steps for the view, with the warnings for anything dropped or cut.
     *
     * @param  mixed  $value  The stored value.
     * @return array{steps: list<Step>, warnings: list<Warning>} The steps and the warnings.
     */
    #[\Override]
    public function augment($value): array
    {
        // Read the steps as the Sanitizer does, keeping its warnings
        $result = Sanitizer::sanitize(['steps' => $value]);

        return ['steps' => $result['flowchart']->steps, 'warnings' => $result['warnings']];
    }

    /**
     * A new step id: `step-` and eight random hexadecimal digits.
     *
     * `withIds()` draws again while the id is one another step uses.
     *
     * @return string The id.
     */
    protected function newId(): string
    {
        return 'step-'.bin2hex(random_bytes(4));
    }

    /**
     * A value's steps as plain arrays with every field, leaving out anything that is not a step.
     *
     * @param  mixed  $data  The value.
     * @return list<StoredStep> The steps.
     */
    private static function steps(mixed $data): array
    {
        // Keep the entries that are steps, in order
        $steps = [];
        foreach (is_array($data) ? $data : [] as $step) {
            if (is_array($step)) {
                $steps[] = self::step($step);
            }
        }

        return $steps;
    }

    /**
     * One step as a plain array with every field, and its choices with a label and a target each.
     *
     * @param  array<mixed>  $step  The step as submitted or stored.
     * @return StoredStep The step.
     */
    private static function step(array $step): array
    {
        // Keep the entries that are choices, in order
        $choices = [];
        foreach (is_array($step['choices'] ?? null) ? $step['choices'] : [] as $choice) {
            if (is_array($choice)) {
                $choices[] = ['label' => self::text($choice['label'] ?? ''), 'target' => self::text($choice['target'] ?? '')];
            }
        }

        return [
            'id' => self::text($step['id'] ?? ''),
            'title' => self::text($step['title'] ?? ''),
            'details' => self::text($step['details'] ?? ''),
            'type' => self::text($step['type'] ?? ''),
            'next' => self::text($step['next'] ?? ''),
            'choices' => $choices,
        ];
    }

    /**
     * A value as text, or empty when it is not a string.
     *
     * @param  mixed  $value  The value.
     * @return string The text.
     */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
