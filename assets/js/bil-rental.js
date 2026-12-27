(() => {
    let pending;
    let timer;
    function countdown() {
        clearInterval(timer);
        const node = document.querySelector('.bil-rental-countdown');
        if (!node) return;
        const end = Date.now() + Number(node.dataset.remaining) * 1000;
        const time = node.querySelector('time');
        const tick = () => {
            const seconds = Math.max(0, Math.ceil((end - Date.now()) / 1000));
            time.textContent = Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
            if (!seconds) {
                clearInterval(timer);
                location.reload();
            }
        };
        timer = setInterval(tick, 1000);
        tick();
    }
    countdown();
    function focusBooking(form) {
        const target = form.querySelector('.bil-rental-summary') || form.querySelector('#bil-rental-end') || form.querySelector('#bil-rental-start') || form;
        if (!target.matches('select')) target.tabIndex = -1;
        target.focus({ preventScroll: true });
        target.scrollIntoView({ block: 'start' });
    }
    window.addEventListener('load', () => {
        const form = document.querySelector('.bil-rental-form-wrap');
        if (form && location.hash === '#bil-booking') {
            focusBooking(form);
        }
    });
    document.addEventListener('click', async (event) => {
        const link = event.target.closest('a[href]');
        if (!link || !link.closest('.bil-rental-calendar-wrap, .bil-rental-form-wrap') ||
            event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const url = new URL(link.href);
        if (url.origin !== location.origin || url.pathname !== location.pathname ||
            !url.searchParams.has('bil_month')) return;
        event.preventDefault();
        await navigate(url);
    });
    document.addEventListener('change', (event) => {
        const select = event.target.closest('.bil-rental-time-select');
        if (select && select.value) navigate(new URL(select.value, location.href));
    });
    async function navigate(url) {
        const calendar = document.querySelector('.bil-rental-calendar-wrap');
        const form = document.querySelector('.bil-rental-form-wrap');
        if (!calendar || !form) {
            location.assign(url.href);
            return;
        }
        if (pending) pending.abort();
        const controller = new AbortController();
        pending = controller;
        calendar.setAttribute('aria-busy', 'true');
        form.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url.href, { credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
            if (!response.ok) throw new Error('Navigation failed');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const nextCalendar = page.querySelector('.bil-rental-calendar-wrap');
            const nextForm = page.querySelector('.bil-rental-form-wrap');
            if (!nextCalendar || !nextForm) throw new Error('Missing booking content');
            if (controller.signal.aborted) return;
            calendar.replaceWith(nextCalendar);
            form.replaceWith(nextForm);
            countdown();
            history.pushState(null, '', url.href);
            if (url.hash === '#bil-booking') {
                focusBooking(nextForm);
            } else {
                nextCalendar.tabIndex = -1;
                nextCalendar.focus({ preventScroll: true });
            }
        } catch (error) {
            if (!controller.signal.aborted) location.assign(url.href);
        } finally {
            if (pending === controller) {
                pending = undefined;
                calendar.removeAttribute('aria-busy');
                form.removeAttribute('aria-busy');
            }
        }
    }
    window.addEventListener('popstate', () => location.reload());
})();
