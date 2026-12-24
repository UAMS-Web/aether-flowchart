// cspell:ignore vitest
// Pins the editor's step list operations: that targets follow their step when it moves, what a
// remove clears, the choice limits, and how the menus list the other steps.
import { describe, expect, it } from 'vitest';
import { check } from './checker.js';
import {
    addChoice,
    addStep,
    choiceOptions,
    moveStep,
    newId,
    nextOptions,
    normalize,
    referrers,
    removeChoice,
    removeStep,
    setType,
    stepName,
    updateChoice,
    updateStep,
} from './steps.js';

const next = (id, title, target = '') => ({ id, title, details: '', type: 'next', next: target, choices: [] });
const decision = (id, title, choices) => ({ id, title, details: '', type: 'decision', next: '', choices: choices.map(([label, target]) => ({ label, target })) });

/** Referral: a decision whose "no" branch rejoins the main path. */
const referral = () => [
    next('a', 'Talk to your doctor'),
    decision('b', 'Do you need a referral?', [
        ['Yes', 'c'],
        ['No', 'd'],
    ]),
    next('c', 'Ask for a referral'),
    next('d', 'Book a visit', 'end'),
];

/** Where each step goes, by step title, so a test reads the meaning rather than the ids. */
function meaning(steps) {
    const title = (id) => (id === 'end' ? 'the end' : (steps.find((step) => step.id === id)?.title ?? `missing ${id}`));

    return Object.fromEntries(
        steps.map((step, index) => [
            step.title,
            step.type === 'decision'
                ? step.choices.map((choice) => `${choice.label}: ${title(choice.target)}`)
                : step.next === ''
                  ? `below: ${steps[index + 1]?.title ?? 'the end'}`
                  : title(step.next),
        ]),
    );
}

describe('normalize', () => {
    it('gives every step every field and leaves out what is not a step', () => {
        expect(normalize(null)).toEqual([]);
        expect(normalize(['x', null, [], { title: 'T', type: 'branch', choices: [{ label: 1 }, 'y'] }])).toEqual([
            { id: '', title: 'T', details: '', type: 'next', next: '', choices: [{ label: '', target: '' }] },
        ]);
    });
});

describe('newId', () => {
    it('makes an id the server would, and never one a step already has', () => {
        const values = [0, 0, 0.5];
        const id = newId([{ id: 'step-00000000' }], () => values.shift());

        expect(id).toBe('step-80000000');
    });
});

describe('moving a step', () => {
    it('does not change where anything goes', () => {
        const steps = referral();
        const moved = moveStep(moveStep(steps, 3, -1), 1, -1);

        expect(moved.map((step) => step.id)).toEqual(['b', 'a', 'd', 'c']);
        expect(meaning(moved)['Do you need a referral?']).toEqual(meaning(steps)['Do you need a referral?']);
        expect(meaning(moved)['Book a visit']).toBe('the end');
    });

    it('stays put at either end', () => {
        const steps = referral();

        expect(moveStep(steps, 0, -1)).toBe(steps);
        expect(moveStep(steps, 3, 1)).toBe(steps);
        expect(moveStep(steps, 0, 1).map((step) => step.id)).toEqual(['b', 'a', 'c', 'd']);
    });

    it('lists the other steps in the menus by their new number and title', () => {
        const moved = moveStep(referral(), 2, 1);

        expect(choiceOptions(moved, 1, 'c')).toEqual([
            { value: '', label: 'Choose a step' },
            { value: 'a', label: 'Step 1: Talk to your doctor' },
            { value: 'd', label: 'Step 3: Book a visit' },
            { value: 'c', label: 'Step 4: Ask for a referral' },
        ]);
    });
});

describe('removing a step', () => {
    it('names the steps that go to it', () => {
        const steps = [...referral(), next('e', 'Loop back', 'c')];

        expect(referrers(steps, 2)).toEqual([2, 5]);
        expect(referrers(steps, 0)).toEqual([]);
        expect(referrers([next('', 'No id'), next('x', 'X', '')], 0)).toEqual([]);
    });

    it('clears a choice that went to it and keeps a next target, so the checks name both', () => {
        const steps = removeStep([...referral(), next('e', 'Loop back', 'c')], 2);

        expect(steps.map((step) => step.id)).toEqual(['a', 'b', 'd', 'e']);
        expect(steps[1].choices[0]).toEqual({ label: 'Yes', target: '' });
        expect(steps[3].next).toBe('c');
        expect(check(steps)).toEqual([
            "Choice 1 of step 2, 'Do you need a referral?', does not go to a step. Choose one.",
            "Step 4, 'Loop back', goes to a step that is not in this flowchart. Choose another.",
            "Step 4, 'Loop back', cannot be reached from step 1. Point a choice or a next step to it, or remove it.",
        ]);
    });

    it('treats a step that repeats an earlier id as reached by nothing, and clears nothing when it goes', () => {
        const steps = [next('x', 'First'), decision('d', 'Ask', [['Yes', 'x'], ['No', 'y']]), next('x', 'Repeat', 'end'), next('y', 'Last', 'end')];

        expect(referrers(steps, 0)).toEqual([2]);
        expect(referrers(steps, 2)).toEqual([]);
        expect(removeStep(steps, 2)[1].choices[0].target).toBe('x');
        expect(removeStep(steps, 0)[0].choices[0].target).toBe('');
    });

    it('leaves the list passed in untouched', () => {
        const steps = referral();
        removeStep(steps, 2);

        expect(steps).toEqual(referral());
    });
});

describe('choices', () => {
    it('gives a new decision the two choices it needs, and keeps them when it goes back', () => {
        const steps = setType([next('a', 'A')], 0, 'decision');

        expect(steps[0]).toMatchObject({ type: 'decision', choices: [{ label: '', target: '' }, { label: '', target: '' }] });
        expect(setType(steps, 0, 'next')[0]).toMatchObject({ type: 'next', choices: steps[0].choices });
        expect(setType(steps, 0, 'anything')[0].type).toBe('next');
    });

    it('stops adding at four and removing at two', () => {
        let steps = setType([next('a', 'A')], 0, 'decision');
        steps = addChoice(addChoice(steps, 0), 0);

        expect(steps[0].choices).toHaveLength(4);
        expect(addChoice(steps, 0)).toBe(steps);

        steps = removeChoice(removeChoice(steps, 0, 3), 0, 0);
        expect(steps[0].choices).toHaveLength(2);
        expect(removeChoice(steps, 0, 0)).toBe(steps);
    });

    it('changes one choice', () => {
        const steps = updateChoice(referral(), 1, 1, { label: 'Not yet' });

        expect(steps[1].choices).toEqual([
            { label: 'Yes', target: 'c' },
            { label: 'Not yet', target: 'd' },
        ]);
    });
});

describe('menus', () => {
    it('offers the step below, the end and the other steps to a next step', () => {
        expect(nextOptions(referral(), 0)).toEqual([
            { value: '', label: 'The step below' },
            { value: 'end', label: 'The end' },
            { value: 'b', label: 'Step 2: Do you need a referral?' },
            { value: 'c', label: 'Step 3: Ask for a referral' },
            { value: 'd', label: 'Step 4: Book a visit' },
        ]);
        expect(nextOptions(referral(), 3)[0]).toEqual({ value: '', label: 'Nothing below: this is the last step' });
    });

    it('shows a stored target no other step has', () => {
        const steps = [next('a', 'A', 'gone'), next('b', '', 'b')];

        expect(nextOptions(steps, 0).at(-1)).toEqual({ value: 'gone', label: 'A step that is no longer in this flowchart' });
        expect(nextOptions(steps, 1).at(-1)).toEqual({ value: 'b', label: 'This same step' });
        expect(choiceOptions(steps, 0, 'b')).toHaveLength(2);
    });

    it('lists a step once when two share an id, and names an untitled step by number', () => {
        const steps = [next('a', 'A'), next('a', 'Copy'), next('c', '  ')];

        expect(choiceOptions(steps, 2, '')).toEqual([
            { value: '', label: 'Choose a step' },
            { value: 'a', label: 'Step 1: A' },
        ]);
        expect(stepName(steps, 2)).toBe('Step 3');
    });
});

describe('adding and changing', () => {
    it('adds an empty next step at the end and changes one field', () => {
        const steps = updateStep(addStep(referral(), 'step-1'), 4, { title: 'New' });

        expect(steps.at(-1)).toEqual({ id: 'step-1', title: 'New', details: '', type: 'next', next: '', choices: [] });
        expect(steps).toHaveLength(5);
    });
});
