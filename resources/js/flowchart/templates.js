/**
 * The editor's three starting points: example steps an editor replaces with their own.
 *
 * The steps live in `templates.json`, which `tests/Unit/TemplatesTest.php` also reads, so the
 * server's checks run on exactly what the editor inserts. Their wording is the WordPress block's
 * (`UAMS-Web/uamswp-flowchart` `blocks/flowchart/index.js` at `44c1bdc`), written to that
 * project's "Writing good steps" page: a verb first, a decision as a question with short answers.
 */
import { newId } from './steps.js';
import templates from './templates.json';

/** @type {{ name: string, title: string, description: string, steps: object[] }[]} */
export const TEMPLATES = templates;

/**
 * A template's steps with a new random id on each, unique in the list, and every target renamed
 * to match, so two blocks made from one template are unlikely to share an id.
 *
 * @param {string} name
 * @param {() => number} [random]
 * @returns {object[]} The steps, or an empty list for a name no template has.
 */
export function fromTemplate(name, random = Math.random) {
    const template = TEMPLATES.find((candidate) => candidate.name === name);
    if (!template) {
        return [];
    }

    // Give each step a new id no other step in the list has
    const ids = new Map();
    for (const step of template.steps) {
        ids.set(step.id, newId([...ids.values()].map((id) => ({ id })), random));
    }

    const rename = (target) => ids.get(target) ?? target;

    return template.steps.map((step) => ({
        ...step,
        id: ids.get(step.id),
        next: rename(step.next),
        choices: step.choices.map((choice) => ({ ...choice, target: rename(choice.target) })),
    }));
}
