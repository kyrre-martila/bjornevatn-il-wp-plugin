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
    closest: (selector) => selector === 'form' ? { querySelector: () => quantity } : null,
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

// Dedicated layouts: use the native label, keep submitted controls in the form,
// and update the heading from the selected season rather than the calendar year.
const checkLayout = (isMatch, hasPicker = false) => {
    const nativeLabel = { classList: new Set(['screen-reader-text']) };
    nativeLabel.classList.remove = nativeLabel.classList.delete.bind(nativeLabel.classList);
    const qty = new globalThis.EventTarget();
    qty.value = '1';
    qty.type = 'number';
    qty.labels = [nativeLabel];
    qty.setAttribute = (key, value) => { qty[key] = value; };
    const heading = { textContent: isMatch ? 'Kampbillett' : 'Sesongkort' };
    const match = isMatch ? { textContent: 'BIL – KIF' } : null;
    const summary = { before: (node) => { summary.previous = node; } };
    const fallback = { hidden: false };
    const seasonInput = (year) => Object.assign(new globalThis.EventTarget(), {
        getAttribute: (key) => key === 'data-season-title' ? `Sesongkort ${year}` : null,
    });
    const seasons = isMatch ? [] : [seasonInput(2027), ...(hasPicker ? [seasonInput(2028)] : [])];
    let selected = seasons[0];
    const label = isMatch ? 'Antall billetter' : 'Antall sesongkort';
    const layout = { querySelector: (s) => ({
        '.bil-ticket-product__summary': summary,
        '.bil-ticket-product__title': heading,
    })[s] };
    const ticketFields = {
        closest: (s) => s === 'form' ? { querySelector: () => qty } : layout,
        getAttribute: () => label,
        querySelectorAll: (s) => s === '.bil-season-holders label' ? rows : (hasPicker ? seasons : []),
        querySelector: (s) => ({
            '.bil-ticket-match': match,
            '.bil-season-year': hasPicker ? null : fallback,
            '.bil-ticket-total output': total,
        })[s] ?? (s.startsWith('input[name="bil_season_year"]') ? selected : null),
    };
    runInNewContext(script, { document: { querySelectorAll: () => [ticketFields] } });
    assert.equal(qty['aria-label'], label);
    assert.equal(nativeLabel.textContent, label);
    assert.ok(!nativeLabel.classList.has('screen-reader-text'));
    assert.ok(nativeLabel.classList.has('bil-ticket-quantity-label'));
    if (isMatch) {
        assert.equal(summary.previous, match);
        assert.equal(heading.textContent, 'Kampbillett');
        assert.equal(fallback.hidden, false);
    } else {
        assert.equal(summary.previous, undefined);
        assert.equal(heading.textContent, 'Sesongkort 2027');
        assert.equal(fallback.hidden, !hasPicker);
        if (hasPicker) {
            selected = seasons[1];
            selected.dispatchEvent(new globalThis.Event('change'));
            assert.equal(heading.textContent, 'Sesongkort 2028');
        }
    }
    qty.value = '2';
    qty.dispatchEvent(new globalThis.Event('change'));
    assert.equal(total.textContent, '200,00 kr');
    assert.equal(rows[1].input.required, true);
};
checkLayout(true);
checkLayout(false);
checkLayout(false, true);
