import { PDFDocument } from 'pdf-lib';
import { placement } from './scan-print-layout.js';

/*
 * Progressive enhancement of the one-file quick form on /scan-print.
 * With JavaScript the file is turned into a finalized A4 PDF in the browser (same pipeline as the editor: fit on A4,
 * selected PDF page range, photo → one page), uploaded as a one-part draft and confirmed, so the shop print agent can
 * print it automatically. Without JavaScript (or when the file cannot be parsed, e.g. an encrypted PDF) the form
 * posts the raw file as before and the operator prints it by hand.
 */
const form = document.querySelector('[data-quick-upload]');
if (form) {
    const status = form.querySelector('[data-quick-status]');
    const submit = form.querySelector('[data-quick-submit]');
    let busy = false;
    const say = text => { if (status) { status.textContent = text; status.hidden = !text; } };

    async function loadImage(file) {
        const url = URL.createObjectURL(file);
        try {
            const img = new Image();
            img.src = url;
            await img.decode();
            if (!img.naturalWidth || !img.naturalHeight || img.naturalWidth * img.naturalHeight > 20_000_000) throw new Error('Image is too large or unreadable.');
            return img;
        } finally {
            URL.revokeObjectURL(url);
        }
    }

    function addPage(out, content, w, h, rotation, landscape, image) {
        const pos = placement(w, h, rotation, landscape);
        const page = out.addPage([pos.pageWidth, pos.pageHeight]);
        const options = { x: pos.x, y: pos.y, width: pos.width, height: pos.height };
        if (!content) return;
        if (image) page.drawImage(content, options);
        else page.drawPage(content, options);
    }

    /** Builds the A4 PDF for the chosen file and page range. Returns {bytes, pages}. */
    async function buildA4(file, first, last) {
        const out = await PDFDocument.create();
        const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
        if (isPdf) {
            const source = await PDFDocument.load(await file.arrayBuffer());
            const count = source.getPageCount();
            if (count < 1 || count > 200) throw new Error('PDF must contain 1–200 pages.');
            const from = first || 1, to = last || count;
            if (from < 1 || to > count || from > to) throw new Error('Choose a valid page range (the file has ' + count + ' pages).');
            // One orientation for the whole document, chosen from the first selected page; every page is fitted on A4.
            const probe = source.getPage(from - 1);
            const probeBox = probe.getCropBox();
            const rotated = (((probe.getRotation().angle % 360) + 360) % 360) % 180 === 90;
            const landscape = (rotated ? probeBox.height > probeBox.width : probeBox.width > probeBox.height);
            for (let i = from - 1; i < to; i++) {
                const original = source.getPage(i);
                const box = original.getCropBox();
                const content = original.node.Contents() ? await out.embedPage(original, { left: box.x, bottom: box.y, right: box.x + box.width, top: box.y + box.height }) : null;
                addPage(out, content, box.width, box.height, -original.getRotation().angle, landscape, false);
            }
            return { bytes: await out.save(), pages: to - from + 1 };
        }
        const img = await loadImage(file);
        const w = img.naturalWidth, h = img.naturalHeight;
        const canvas = document.createElement('canvas');
        canvas.width = w; canvas.height = h;
        const ctx = canvas.getContext('2d');
        if (!ctx) throw new Error('Image processing is unavailable.');
        ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, w, h);
        ctx.drawImage(img, 0, 0, w, h);
        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.94));
        canvas.width = 0; canvas.height = 0;
        if (!blob) throw new Error('Image encoding failed.');
        addPage(out, await out.embedJpg(await blob.arrayBuffer()), w, h, 0, w > h, true);
        return { bytes: await out.save(), pages: 1 };
    }

    async function post(url, body) {
        const response = await fetch(url, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': form.dataset.csrf } });
        if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('Session expired or upload unavailable. Reload the page.');
        const result = await response.json();
        if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Unable to send the order.');
        return result;
    }

    form.addEventListener('submit', async event => {
        if (busy || form.dataset.fallback === '1') return;
        const file = form.querySelector('input[name="document"]')?.files?.[0];
        const payment = form.querySelector('input[name="payment_method"]:checked')?.value;
        if (!file || !payment || !form.reportValidity()) return;
        event.preventDefault();
        busy = true;
        if (submit) submit.disabled = true;
        say('Preparing your file for A4…');
        try {
            const first = parseInt(form.querySelector('input[name="first_page"]')?.value || '', 10) || 0;
            const last = parseInt(form.querySelector('input[name="last_page"]')?.value || '', 10) || 0;
            const copies = Math.max(1, parseInt(form.querySelector('input[name="copies"]')?.value || '1', 10) || 1);
            const colour = form.querySelector('input[name="colour"]:checked')?.value || 'bw';
            if (file.size > 10 * 1024 * 1024) throw new Error('The file must be below 10 MB.');
            const built = await buildA4(file, first, last);
            if (built.bytes.length > 10 * 1024 * 1024) throw new Error('The prepared PDF is larger than 10 MB. Use the editor to crop or split it.');
            if (built.pages * copies > 500) throw new Error('At most 500 printed pages per order.');

            say('Uploading…');
            const body = new FormData();
            body.append('token', form.dataset.token);
            body.append('parts[0][document]', new Blob([built.bytes], { type: 'application/pdf' }), 'prepared-1.pdf');
            body.append('parts[0][colour]', colour);
            body.append('parts[0][copies]', String(copies));
            body.append('consent', '1');
            const draft = await post(form.dataset.prepare, body);

            say('Confirming order…');
            const confirm = new FormData();
            confirm.append('token', form.dataset.token);
            confirm.append('draft_id', draft.id);
            confirm.append('pickup_name', form.querySelector('input[name="pickup_name"]')?.value || '');
            confirm.append('payment_method', payment);
            confirm.append('approved', '1');
            const result = await post(form.dataset.confirm, confirm);
            location.assign(result.status_url);
        } catch (error) {
            // Encrypted/odd PDFs or a lost session: fall back to the plain upload (operator prints by hand) once.
            console.warn('quick upload: falling back to plain upload', error);
            say((error?.message || 'Could not prepare the file here.') + ' Sending the original file instead…');
            form.dataset.fallback = '1';
            busy = false;
            if (submit) submit.disabled = false;
            form.requestSubmit ? form.requestSubmit() : form.submit();
        }
    });
}
