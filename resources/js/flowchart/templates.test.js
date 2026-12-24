// cspell:ignore vitest
// Pins the three starter templates: each passes the checks as inserted, has exactly the step shape
// of its flowchart fixture (ids and wording aside), and gets new ids with every target renamed.
// `tests/Unit/TemplatesTest.php` runs the server's rule on the same `templates.json`.
import { describe, expect, it } from 'vitest';
import decision from '../../../tests/Fixtures/flowcharts/decision.json';
import referral from '../../../tests/Fixtures/flowcharts/referral.json';
import simple from '../../../tests/Fixtures/flowcharts/simple.json';
import { check } from './checker.js';
import { TEMPLATES, fromTemplate } from './templates.js';

/**
 * A step list with its ids and wording taken out: each step's type, where it goes (a position
 * counting from 1, `end`, or empty), and the position each choice goes to.
 */
function shape(steps) {
    const position = (target) => {
        const index = steps.findIndex((step) => step.id === target);

        return index < 0 ? target : index + 1;
    };

    return steps.map((step) => ({ type: step.type, next: position(step.next), choices: step.choices.map((choice) => position(choice.target)) }));
}

/** A random source that returns the values given, in order. */
const sequence = (...values) => () => values.shift();

describe('the starter templates', () => {
    it('offers the three the ticket names, in order', () => {
        expect(TEMPLATES.map((template) => [template.name, template.title])).toEqual([
            ['simple-process', 'Simple process'],
            ['yes-or-no-decision', 'Yes or no decision'],
            ['referral-path', 'Referral path'],
        ]);
    });

    it.each(TEMPLATES.map((template) => template.name))('%s passes the checks as inserted', (name) => {
        const steps = fromTemplate(name);

        expect(steps.length).toBeGreaterThan(0);
        expect(check(steps)).toEqual([]);
    });

    it.each([
        ['simple-process', simple],
        ['yes-or-no-decision', decision],
        ['referral-path', referral],
    ])('%s has the step shape of its fixture', (name, fixture) => {
        expect(shape(fromTemplate(name))).toEqual(shape(fixture.steps));
    });

    it('gives every step a new id, unique in the list, and renames each target to match', () => {
        const first = fromTemplate('referral-path');
        const second = fromTemplate('referral-path');

        for (const steps of [first, second]) {
            expect(steps.every((step) => /^step-[0-9a-f]{8}$/.test(step.id))).toBe(true);
            expect(new Set(steps.map((step) => step.id)).size).toBe(steps.length);
        }
        expect(first.map((step) => step.id)).not.toEqual(second.map((step) => step.id));
        expect(first[1].choices.map((choice) => choice.target)).toEqual([first[3].id, first[2].id]);
        expect(first[2].next).toBe(first[1].id);
    });

    it('draws again when a new id repeats one already given', () => {
        // 0.5 twice gives the same id; the third draw differs
        const steps = fromTemplate('simple-process', sequence(0.5, 0.5, 0.25, 0.75));

        expect(steps.map((step) => step.id)).toEqual(['step-80000000', 'step-40000000', 'step-c0000000']);
    });

    it('keeps `end` and the step below as they are, and leaves the template untouched', () => {
        const before = structuredClone(TEMPLATES);
        const steps = fromTemplate('yes-or-no-decision');

        expect(steps[1].next).toBe('end');
        expect(steps[2].next).toBe('');
        expect(TEMPLATES).toEqual(before);
    });

    it('gives nothing for a name no template has', () => {
        expect(fromTemplate('flowchart')).toEqual([]);
    });
});
