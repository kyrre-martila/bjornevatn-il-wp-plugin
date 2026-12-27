import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const script = readFileSync(new URL('../assets/js/bil-rental.js', import.meta.url), 'utf8');
const focused = [];
const scrolled = [];
const makeTarget = (name) => ({
    matches: (selector) => selector === 'select' && name !== 'summary',
    focus: () => focused.push(name),
    scrollIntoView: () => scrolled.push(name),
});
const start = makeTarget('start');
const end = makeTarget('end');
const summary = makeTarget('summary');
let targets = {};
const form = {
    ...makeTarget('form'),
    querySelector: (selector) => targets[selector] ?? null,
};
const listeners = {};
runInNewContext(script, {
    document: {
        querySelector: (selector) => selector === '.bil-rental-form-wrap' ? form : null,
        addEventListener: () => {},
    },
    window: { addEventListener: (event, callback) => { listeners[event] = callback; } },
    location: { hash: '#bil-booking' },
    clearInterval: () => {},
});
for (const [steps, next] of [
    [{ '#bil-rental-start': start }, 'start'],
    [{ '#bil-rental-start': start, '#bil-rental-end': end }, 'end'],
    [{ '#bil-rental-start': start, '#bil-rental-end': end, '.bil-rental-summary': summary }, 'summary'],
    [{ '.bil-rental-summary': summary, '.bil-rental-countdown': {} }, 'summary'],
]) {
    targets = steps;
    listeners.load();
    assert.equal(focused.at(-1), next);
    assert.equal(scrolled.at(-1), next);
}
console.log('Validated rental booking focus for all four steps.');
