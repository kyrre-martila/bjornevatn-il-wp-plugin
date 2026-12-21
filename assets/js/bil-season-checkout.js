/* Progressive enhancement: the server still validates every submitted holder. */
document.querySelectorAll('.bil-season-fields').forEach((fields) => {
    const form = fields.closest('form');
    const quantity = form?.querySelector('input.qty');
    const rows = Array.from(fields.querySelectorAll('.bil-season-holders label'));
    const total = fields.querySelector('.bil-ticket-total output');
    // Enhance the dedicated ticket layouts without moving any submitted controls.
    const layout = fields.closest('.bil-ticket-product');
    if (layout) {
        const match = fields.querySelector('.bil-ticket-match');
        const summary = layout.querySelector('.bil-ticket-product__summary');
        if (match && summary) {
            summary.before(match);
        }
        const title = layout.querySelector('.bil-ticket-product__title');
        const syncSeason = () => {
            const selected = fields.querySelector('input[name="bil_season_year"]:checked, input[type="hidden"][name="bil_season_year"]');
            const seasonTitle = selected?.getAttribute('data-season-title');
            if (title && seasonTitle) {
                title.textContent = seasonTitle;
                const fallback = fields.querySelector('.bil-season-year');
                if (fallback) {
                    fallback.hidden = true;
                }
            }
        };
        fields.querySelectorAll('input[type="radio"][name="bil_season_year"]').forEach((radio) => {
            radio.addEventListener('change', syncSeason);
        });
        syncSeason();

        const quantityLabel = fields.getAttribute('data-quantity-label');
        if (quantity && quantity.type !== 'hidden' && quantityLabel) {
            quantity.setAttribute('aria-label', quantityLabel);
            const label = quantity.labels?.[0];
            if (label) {
                label.textContent = quantityLabel;
                label.classList.remove('screen-reader-text');
                label.classList.add('bil-ticket-quantity-label');
            }
        }
    }
    const sync = () => {
        const count = Math.min(rows.length, Math.max(1, Math.trunc(Number(quantity?.value)) || 1));
        rows.forEach((row, index) => {
            const input = row.querySelector('input');
            row.hidden = index >= count;
            input.disabled = row.hidden;
            input.required = !row.hidden;
        });
        if (total) {
            total.textContent = total.getAttribute(`data-total-${count}`) || '';
            total.parentElement.hidden = !total.textContent;
        }
    };
    quantity?.addEventListener('input', sync);
    quantity?.addEventListener('change', sync);
    sync();
});
