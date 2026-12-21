import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const script = readFileSync(new URL('../assets/js/bil-season-checkout.js', import.meta.url), 'utf8');
const quantity = new globalThis.EventTarget();
quantity.value = '1';
const rows = Array.from({ length: 5 }, () => {
    const input = { value: '' };
    return { input, querySelector: () => input };
});
const total = {
    parentElement: { hidden: true },
    getAttribute: (attribute) => ({
        'data-total-1': '100,00 kr',
        'data-total-2': '200,00 kr',
        'data-total-5': '500,00 kr',
    })[attribute],
};
const fields = {
    closest: () => ({ querySelector: () => quantity }),
    querySelectorAll: () => rows,
    querySelector: () => total,
};
runInNewContext(script, { document: { querySelectorAll: () => [fields] } });
assert.equal(total.textContent, '100,00 kr');
assert.equal(total.parentElement.hidden, false);
assert.equal(rows[1].input.disabled, true);
quantity.value = '2';
quantity.dispatchEvent(new globalThis.Event('input'));
assert.equal(total.textContent, '200,00 kr');
assert.equal(rows[1].input.required, true);
rows[1].input.value = 'Test Person';
quantity.value = '5';
quantity.dispatchEvent(new globalThis.Event('change'));
assert.equal(total.textContent, '500,00 kr');
assert.ok(rows.every((row) => !row.hidden && row.input.required));
quantity.value = '1';
quantity.dispatchEvent(new globalThis.Event('input'));
assert.equal(total.textContent, '100,00 kr');
assert.equal(rows[1].input.disabled, true);
assert.equal(rows[1].input.required, false);
assert.equal(rows[1].input.value, 'Test Person');
