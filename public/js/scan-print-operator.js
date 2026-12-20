(() => {
    if (window.kdhScanPrintOperatorBound) return;
    window.kdhScanPrintOperatorBound = true;

    document.addEventListener('click', (event) => {
        const printQr = event.target.closest('[data-print-qr]');
        if (printQr) {
            window.print();
            return;
        }
        const trigger = event.target.closest('[data-preview-url]');
        if (!trigger) return;
        const article = trigger.closest('article');
        const input = (trigger.closest('[data-part-preview]') || article).querySelector('[data-preview-page]');
        if (input && !input.reportValidity()) return;
        const page = input?.value || trigger.dataset.firstPage;
        const url = new URL(trigger.dataset.previewUrl, location.href);
        url.searchParams.set('page', page);
        const dialog = document.querySelector('[data-order-preview]');
        const image = dialog.querySelector('[data-preview-image]');
        const message = dialog.querySelector('[data-preview-message]');
        image.hidden = true;
        image.removeAttribute('src');
        message.textContent = 'Loading preview…';
        dialog.querySelector('[data-preview-title]').textContent = 'Order #' + article.dataset.orderId + ' · Page ' + page;
        image.onload = () => {
            image.hidden = false;
            message.textContent = '';
        };
        image.onerror = () => {
            image.hidden = true;
            message.textContent = 'Preview unavailable. The file may have expired.';
        };
        dialog.showModal();
        image.src = url.href;
    });

    document.addEventListener('close', (event) => {
        if (!event.target.matches('[data-order-preview]')) return;
        const image = event.target.querySelector('[data-preview-image]');
        image.onload = null;
        image.onerror = null;
        image.removeAttribute('src');
        image.hidden = true;
    }, true);

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        const article = form.closest('article[data-order-id]');
        const root = form.closest('[data-scan-print-orders]');
        if (!article || !root || form.method.toLowerCase() !== 'post') return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (article.dataset.saving) return;
        const body = new FormData(form);
        if (event.submitter?.name) body.append(event.submitter.name, event.submitter.value);
        const buttons = [...article.querySelectorAll('button')];
        article.dataset.saving = '1';
        buttons.forEach((button) => { button.disabled = true; });
        const status = article.querySelector('[data-card-message]');
        status.textContent = 'Updating order #' + article.dataset.orderId + '…';
        try {
            const response = await fetch(form.getAttribute('action'), {
                method: 'POST',
                body,
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.headers.get('content-type')?.includes('application/json')) {
                throw new Error('Session or network error. Refresh orders before retrying.');
            }
            const result = await response.json();
            if (!response.ok) {
                throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Order update failed.');
            }
            const template = document.createElement('template');
            template.innerHTML = result.html;
            const replacement = template.content.firstElementChild;
            if (replacement?.dataset.orderId !== article.dataset.orderId) throw new Error('Refresh orders to verify the update.');
            const oldTop = article.getBoundingClientRect().top;
            article.replaceWith(replacement);
            window.scrollBy(0, replacement.getBoundingClientRect().top - oldTop);
            replacement.querySelector('[data-card-message]').textContent = result.message;
        } catch (error) {
            status.textContent = error.message + ' Check the current order status before retrying.';
        } finally {
            delete article.dataset.saving;
            buttons.forEach((button) => { button.disabled = false; });
        }
    }, true);
})();
