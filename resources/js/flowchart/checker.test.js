// cspell:ignore vitest
// Pins the editor's live checks to the server's: for every flowchart fixture and every parity case,
// `check()` must return the messages `tests/Fixtures/parity/problems.json` records, which a Pest
// test (`tests/Unit/CheckerParityTest.php`) holds to what the `FlowchartSteps` rule fails with.
import { describe, expect, it } from 'vitest';
import cases from '../../../tests/Fixtures/parity/cases.json';
import expected from '../../../tests/Fixtures/parity/problems.json';
import { check, cut, sanitize, text } from './checker.js';

const flowcharts = import.meta.glob('../../../tests/Fixtures/flowcharts/*.json', { eager: true, import: 'default' });

/** The steps each recorded entry names: a flowchart fixture's `steps`, or a parity case. */
function stepsFor(key) {
    const name = key.slice(key.indexOf('/') + 1);

    return key.startsWith('flowcharts/') ? flowcharts[`../../../tests/Fixtures/flowcharts/${name}`].steps : cases[name];
}

describe('the live checks match the server', () => {
    it.each(Object.keys(expected))('%s', (key) => {
        expect(check(stepsFor(key))).toEqual(expected[key]);
    });

    it('covers every flowchart fixture and every parity case', () => {
        expect(Object.keys(expected).filter((key) => key.startsWith('flowcharts/'))).toEqual(
            Object.keys(flowcharts).map((path) => `flowcharts/${path.slice(path.lastIndexOf('/') + 1)}`),
        );
        expect(expected['flowcharts/invalid.json']).toHaveLength(4);
        expect(expected['flowcharts/only-loop.json']).toHaveLength(1);
        expect(Object.keys(expected).filter((key) => key.startsWith('cases/'))).toEqual(Object.keys(cases).map((name) => `cases/${name}`));
    });
});

describe('reading values as the server does', () => {
    it('makes runs of whitespace and control characters one space, and trims', () => {
        expect(text('  Ask\u0007 for\n\thelp  ')).toBe('Ask for help');
        expect(text('\u00a0')).toBe('');
        expect(text('\ufeff')).toBe('\ufeff');
        expect(text(7)).toBe('');
    });

    it('counts characters by code point', () => {
        expect(cut('a𝒜b', 2)).toBe('a𝒜');
    });

    it('keeps a next step without choices and a decision without a next target', () => {
        const [step, decision] = sanitize([
            { id: 'a', title: 'A', type: 'next', next: 'b', choices: [{ label: 'x', target: 'b' }] },
            { id: 'b', title: 'B', type: 'decision', next: 'a', choices: [{ label: 'x', target: 'a' }] },
        ]);

        expect(step).toEqual({ id: 'a', title: 'A', decision: false, next: 'b', choices: [] });
        expect(decision).toEqual({ id: 'b', title: 'B', decision: true, next: '', choices: [{ label: 'x', target: 'a' }] });
    });
});
