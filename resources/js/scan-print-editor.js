import { PDFDocument, degrees } from 'pdf-lib';
import { parsePages } from './pdf-toolkit/processing.js';
import { cropBox, placement } from './scan-print-layout.js';

const root = document.querySelector('[data-print-editor]');
if (root) {
    const $ = s => root.querySelector(s);
    const items = [];
    const list = $('[data-items]');
    const notice = $('[data-editor-message]');
    const dialog = $('[data-customer-preview]');
    const previewImage = $('[data-preview-image]');
    const previewMessage = $('[data-preview-message]');
    const prepareButton = $('[data-prepare-button]');
    const confirmButton = $('[data-confirm-button]');
    const approved = $('[data-approved]');
    let busy = false, draft = null, pageNumber = 1, loadedPreview = false;
    const maxFile = 10 * 1024 * 1024;
    const make = (tag, text, className) => {
        const el = document.createElement(tag);
        if (text) el.textContent = text;
        if (className) el.className = className;
        return el;
    };
    function sync() {
        prepareButton.disabled = busy || items.length === 0 || !$('[data-consent]').checked;
        confirmButton.disabled = busy || !draft || !loadedPreview || !approved.checked;
        $('[data-files]').disabled = busy;
        $('[data-colour]').disabled = busy;
        $('[data-copies]').disabled = busy;
        $('[data-consent]').disabled = busy;
        list.querySelectorAll('input,select,button').forEach(el => { el.disabled = busy; });
    }
    function invalidate() {
        draft = null;
        approved.checked = false;
        loadedPreview = false;
        sync();
    }
    function field(parent, label, input) {
        const wrapper = make('label', '', 'grid min-w-0 gap-1 text-sm');
        wrapper.append(make('span', label), input);
        parent.append(wrapper);
    }
    function render() {
        list.replaceChildren();
        items.forEach((item, idx) => {
            const card = make('article', '', 'min-w-0 rounded-lg border border-zinc-300 p-3 space-y-3');
            card.dataset.document = String(idx);
            card.append(make('h3', item.file.name, 'break-all font-semibold'), make('p', item.kind === 'pdf' ? item.count + ' PDF page(s)' : 'Image · 1 page', 'text-xs text-zinc-600'));
            const actions = make('div', '', 'flex flex-wrap gap-2');
            for (const [label, cb] of [
                ['Move up', () => { if (idx > 0) [items[idx-1], items[idx]] = [items[idx], items[idx-1]]; }],
                ['Move down', () => { if (idx < items.length-1) [items[idx+1], items[idx]] = [items[idx], items[idx+1]]; }],
                ['Remove', () => items.splice(idx, 1)],
                ['Rotate 90°', () => { item.rotation = (item.rotation + 90) % 360; }],
                ['Reset edits', () => { item.rotation = 0; item.crop = [0,0,0,0]; item.range = ''; item.landscape = false; }],
            ]) {
                const button = make('button', label, 'rounded border px-2 py-1 text-xs');
                button.type = 'button';
                if (label === 'Rotate 90°') button.dataset.rotate = '';
                button.addEventListener('click', () => { cb(); invalidate(); render(); });
                actions.append(button);
            }
            card.append(actions, make('p', 'Rotation: ' + item.rotation + '° clockwise', 'text-sm'));
            const grid = make('div', '', 'grid grid-cols-1 gap-2 sm:grid-cols-2');
            if (item.kind === 'pdf') {
                const range = make('input', '', 'w-full rounded border p-2');
                range.placeholder = 'All pages (e.g. 1,3-5)';
                range.value = item.range;
                range.dataset.pageRange = '';
                range.addEventListener('input', () => { item.range = range.value; invalidate(); });
                field(grid, 'Pages to print', range);
            }
            const orientation = make('select', '', 'w-full rounded border p-2');
            for (const [v,t] of [['portrait','Portrait'],['landscape','Landscape']]) {
                const option = make('option',t); option.value=v; orientation.append(option);
            }
            orientation.value = item.landscape ? 'landscape' : 'portrait';
            orientation.addEventListener('change', () => { item.landscape = orientation.value === 'landscape'; invalidate(); });
            field(grid, 'Paper orientation', orientation);
            card.append(grid);
            const cropGrid = make('div', '', 'grid grid-cols-2 gap-2 sm:grid-cols-4');
            card.append(make('p', 'Crop edges (%) before rotation · applies to selected pages', 'text-xs font-medium'));
            ['Top','Right','Bottom','Left'].forEach((side, i) => {
                const input = make('input', '', 'w-full min-w-0 rounded border p-2');
                input.type='number'; input.min='0'; input.max='80'; input.step='1'; input.value=String(item.crop[i]);
                input.dataset.crop = side.toLowerCase();
                input.addEventListener('input', () => { item.crop[i] = input.value === '' ? 0 : Number(input.value); invalidate(); });
                field(cropGrid, side, input);
            });
            card.append(cropGrid);
            list.append(card);
        });
        sync();
    }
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
    $('[data-files]').addEventListener('change', async event => {
        if (busy) return;
        const files = [...event.target.files];
        event.target.value = '';
        if (!files.length) return;
        busy = true; sync(); notice.textContent = 'Reading documents…';
        const added = [];
        try {
            if (items.length + files.length > 10 || [...items.map(i => i.file), ...files].reduce((sum, f) => sum + f.size, 0) > 30 * 1024 * 1024) throw new Error('Maximum 10 files and 30 MB total.');
            for (const file of files) {
                if (!file.size || file.size > maxFile) throw new Error('Each file must be below 10 MB.');
                const ext = file.name.toLowerCase().split('.').pop();
                let kind, count;
                if (ext === 'pdf') {
                    kind = 'pdf';
                    const pdf = await PDFDocument.load(await file.arrayBuffer());
                    count = pdf.getPageCount();
                    if (count < 1 || count > 200) throw new Error('PDF must contain 1–200 pages.');
                } else if (['jpg', 'jpeg', 'png'].includes(ext)) {
                    kind = 'image'; count = 1; await loadImage(file);
                } else throw new Error('Choose only PDF, JPG or PNG.');
                added.push({file,kind,count,range:'',rotation:0,landscape:false,crop:[0,0,0,0]});
            }
            items.push(...added); invalidate(); notice.textContent = items.length + ' document(s) added.';
        } catch(error) { notice.textContent = error.message || 'Unable to read documents.'; }
        finally { busy = false; render(); }
    });
    $('[data-colour]').addEventListener('change', invalidate);
    $('[data-copies]').addEventListener('input', invalidate);
    $('[data-consent]').addEventListener('change', invalidate);
    function addPage(out, content, w, h, rotation, landscape, image = false) {
        const pos = placement(w,h,rotation,landscape);
        const page = out.addPage([pos.pageWidth,pos.pageHeight]);
        const options = {x:pos.x,y:pos.y,width:pos.width,height:pos.height,rotate:degrees(pos.angle)};
        if (content) {
            if (image) page.drawImage(content,options);
            else page.drawPage(content,options);
        }
    }
    async function buildPdf(copies) {
        const selected = items.map(item => item.kind === 'pdf' ? parsePages(item.range,item.count) : [0]);
        const pageCount = selected.reduce((sum,pages) => sum + pages.length,0);
        if (pageCount > 200 || pageCount * copies > 500) throw new Error('Select at most 200 document pages and 500 printed pages.');
        const out = await PDFDocument.create();
        for (let i=0; i<items.length;i++) {
            const item=items[i];
            if (item.kind === 'pdf') {
                const source = await PDFDocument.load(await item.file.arrayBuffer());
                for (const index of selected[i]) {
                    const original = source.getPage(index);
                    const box = original.getCropBox();
                    const crop = cropBox(box.width,box.height,item.crop);
                    const w=crop.right-crop.left,h=crop.top-crop.bottom;
                    const cropped = {left:box.x+crop.left,bottom:box.y+crop.bottom,right:box.x+crop.right,top:box.y+crop.top};
                    const content = original.node.Contents() ? await out.embedPage(original,cropped) : null;
                    addPage(out,content,w,h,-original.getRotation().angle-item.rotation,item.landscape);
                }
            } else {
                const img = await loadImage(item.file);
                const box = cropBox(img.naturalWidth,img.naturalHeight,item.crop);
                const w=Math.max(1,Math.round(box.right-box.left)),h=Math.max(1,Math.round(box.top-box.bottom));
                const canvas = document.createElement('canvas'); canvas.width=w; canvas.height=h;
                const ctx=canvas.getContext('2d');
                if (!ctx) throw new Error('Image processing is unavailable.');
                ctx.fillStyle='#fff';ctx.fillRect(0,0,w,h);
                ctx.drawImage(img,box.left,img.naturalHeight-box.top,box.right-box.left,box.top-box.bottom,0,0,w,h);
                const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',0.94));
                canvas.width=0;canvas.height=0;
                if (!blob) throw new Error('Image encoding failed.');
                const embedded=await out.embedJpg(await blob.arrayBuffer());
                addPage(out,embedded,w,h,-item.rotation,item.landscape,true);
            }
        }
        const bytes = await out.save();
        if (bytes.length > maxFile) throw new Error('Prepared PDF exceeds 10 MB. Reduce the number or size of documents.');
        return bytes;
    }
    async function post(url, body) {
        const response=await fetch(url,{method:'POST',body,credentials:'same-origin',headers:{Accept:'application/json','X-CSRF-TOKEN':root.dataset.csrf}});
        if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('Session expired or upload unavailable. Reload the page.');
        const result=await response.json();
        if (!response.ok) throw new Error(Object.values(result.errors||{}).flat()[0] || result.message || 'Unable to prepare order.');
        return result;
    }
    function showPage() {
        if (!draft) return;
        loadedPreview=false; approved.checked=false; sync();
        previewImage.hidden=true;
        previewMessage.textContent='Loading page…';
        $('[data-preview-position]').textContent=pageNumber+' / '+draft.pages;
        $('[data-preview-prev]').disabled=pageNumber<=1;
        $('[data-preview-next]').disabled=pageNumber>=draft.pages;
        const url=new URL(draft.preview_url,location.href);
        url.searchParams.set('page',String(pageNumber));
        previewImage.onload=()=>{ previewImage.hidden=false; loadedPreview=true; previewMessage.textContent=''; sync(); };
        previewImage.onerror=()=>{ previewMessage.textContent='Preview unavailable. Edit and prepare again.'; loadedPreview=false; sync(); };
        previewImage.src=url.href;
    }
    prepareButton.addEventListener('click', async () => {
        if (busy || !items.length || !$('[data-consent]').checked) return;
        const copies=Number($('[data-copies]').value);
        if (!Number.isInteger(copies)||copies<1||copies>20) { notice.textContent='Choose 1–20 copies.';return; }
        busy=true; invalidate(); sync(); notice.textContent='Preparing A4 document…';
        try {
            const bytes=await buildPdf(copies);
            const body=new FormData();
            body.append('token',root.dataset.token);
            body.append('document',new Blob([bytes],{type:'application/pdf'}),'prepared.pdf');
            body.append('colour',$('[data-colour]').value);
            body.append('copies',String(copies));body.append('consent','1');
            draft=await post(root.dataset.prepare,body);
            $('[data-quote]').textContent=draft.pages+' page(s) × '+draft.copies+' copies · ₹'+(draft.amount_paise/100).toFixed(2);
            pageNumber=1;dialog.showModal();showPage();notice.textContent='';
        } catch(error) { notice.textContent=error.message||'Unable to prepare preview.'; }
        finally { busy=false;sync(); }
    });
    $('[data-preview-prev]').addEventListener('click',()=>{if(!busy&&draft&&pageNumber>1){pageNumber--;showPage();}});
    $('[data-preview-next]').addEventListener('click',()=>{if(!busy&&draft&&pageNumber<draft.pages){pageNumber++;showPage();}});
    $('[data-close-preview]').addEventListener('click',()=>{if(!busy)dialog.close();});
    dialog.addEventListener('cancel',event=>{if(busy)event.preventDefault();});
    dialog.addEventListener('close',()=>{previewImage.onload=null;previewImage.onerror=null;previewImage.removeAttribute('src');invalidate();});
    approved.addEventListener('change',sync);
    confirmButton.addEventListener('click',async()=>{
        if(busy||!draft||!loadedPreview||!approved.checked)return;
        busy=true;sync();previewMessage.textContent='Confirming order…';
        try {
            const body=new FormData();
            body.append('token',root.dataset.token);body.append('draft_id',draft.id);
            body.append('pickup_name',$('[data-pickup]').value);body.append('payment_method',$('[data-payment]').value);body.append('approved','1');
            const result=await post(root.dataset.confirm,body);
            location.assign(result.status_url);
        }catch(error){previewMessage.textContent=error.message||'Confirmation failed. Try again.';busy=false;sync();}
    });
    render();
}
