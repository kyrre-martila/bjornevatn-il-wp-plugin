/* Progressive enhancement: the server still validates every submitted holder. */
document.querySelectorAll('.bil-season-fields').forEach((fields) => {
    const form = fields.closest('form');
    const quantity = form?.querySelector('input.qty');
    const rows = Array.from(fields.querySelectorAll('.bil-season-holders label'));
    const total = fields.querySelector('.bil-ticket-total output');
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
