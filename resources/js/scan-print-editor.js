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
    const editDialog = $('[data-edit-dialog]');
    const editContent = $('[data-edit-content]');
    let editing = null;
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
        confirmButton.disabled = busy || !draft || !loadedPreview;
        $('[data-files]').disabled = busy;
        $('[data-colour]').disabled = busy;
        $('[data-copies]').disabled = busy;
        $('[data-consent]').disabled = busy;
        list.querySelectorAll('input,select,button').forEach(el => { el.disabled = busy; });
        $('[data-settings]').hidden = items.length === 0;
        $('[data-add-label]').textContent = items.length ? 'Add more files' : 'Choose files';
        updateEstimate();
    }
    function invalidate() {
        draft = null;
        loadedPreview = false;
        sync();
    }
    function field(parent, label, input) {
        const wrapper = make('label', '', 'grid min-w-0 gap-1 text-sm');
        wrapper.append(make('span', label), input);
        parent.append(wrapper);
    }
    function pagesFor(item) {
        return item.kind === 'pdf' ? parsePages(item.range, item.count).length : 1;
    }
    function money(paise) {
        return '₹' + (paise / 100).toFixed(2);
    }
    function updateEstimate() {
        try {
            let sheets = 0, amount = 0;
            for (const item of items) {
                if (!Number.isInteger(item.copies) || item.copies < 1 || item.copies > 20) throw new Error('Invalid copies');
                const count = pagesFor(item) * item.copies;
                const rate = Number([...$('[data-colour]').options].find(o => o.value === item.colour)?.dataset.rate);
                if (!Number.isFinite(rate)) throw new Error('Unavailable rate');
                sheets += count; amount += rate * count;
            }
            $('[data-estimate]').textContent = money(amount);
            $('[data-sheet-count]').textContent = sheets + (sheets === 1 ? ' sheet' : ' sheets') + ' · A4';
        } catch {
            $('[data-estimate]').textContent = 'Check settings';
            $('[data-sheet-count]').textContent = '';
        }
    }
    function button(label, cb, className = 'rounded-lg border border-zinc-300 px-3 py-2 text-sm font-medium') {
        const el = make('button', label, className);
        el.type = 'button';
        el.addEventListener('click', cb);
        return el;
    }
    function render() {
        list.replaceChildren();
        items.forEach((item, idx) => {
            const card = make('article', '', 'flex min-w-0 items-center gap-3 py-3');
            card.dataset.document = String(idx);
            const thumb = make('div', item.kind === 'pdf' ? 'PDF' : '', 'flex h-14 w-12 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 text-xs font-bold text-zinc-600');
            if (item.thumbnail) {
                const img = make('img', '', 'h-full w-full object-contain');
                img.alt = ''; img.src = item.thumbnail; thumb.append(img);
            }
            const info = make('div', '', 'min-w-0 flex-1');
            let pages;
            try { pages = pagesFor(item); } catch { pages = '?'; }
            info.append(make('h3', item.file.name, 'break-words text-sm font-semibold'), make('p', pages+' page'+(pages===1?'':'s')+' · '+(item.colour==='bw'?'B&W':'Colour')+' · '+item.copies+' cop'+(item.copies===1?'y':'ies'), 'mt-1 text-xs text-zinc-600'));
            const controls = make('div', '', 'flex shrink-0 flex-col items-end gap-2 sm:flex-row sm:items-center');
            const edit = button('Edit', () => openEdit(item), 'rounded-lg bg-zinc-100 px-3 py-2 text-sm font-semibold text-blue-800');
            edit.dataset.editItem = '';
            const remove = button('Remove', () => { items.splice(idx,1); invalidate(); render(); }, 'rounded px-2 py-2 text-xs text-zinc-600');
            remove.setAttribute('aria-label','Remove '+item.file.name);
            controls.append(edit,remove);
            card.append(thumb,info,controls); list.append(card);
        });
        sync();
    }
    function openEdit(item) {
        if (busy) return;
        editing = item;
        renderEdit();
        editDialog.showModal();
    }
    function renderEdit() {
        const item = editing;
        if (!item) return;
        editContent.replaceChildren();
        editContent.append(make('p',item.file.name,'break-words text-sm font-medium text-zinc-700'));
        const actions = make('div','','flex flex-wrap gap-2');
        const rotate = button('Rotate 90°',() => { item.rotation=(item.rotation+90)%360; invalidate(); renderEdit(); });
        rotate.dataset.rotate = '';
        actions.append(rotate);
        const cropGrid = make('div','','grid grid-cols-2 gap-2');
        const cropDetails = make('details','','rounded-lg border border-zinc-200 p-3');
        cropDetails.append(make('summary',item.kind==='pdf'?'Advanced PDF crop (optional)':'Precise crop (optional)','cursor-pointer text-sm font-medium'),make('p','Crop edges (%), before rotation. For PDFs, applies to selected pages.','mt-2 text-xs text-zinc-600'),cropGrid);
        ['Top','Right','Bottom','Left'].forEach((side,i)=>{
            const input=make('input','','w-full min-w-0 rounded-lg border p-2');
            input.type='number'; input.min='0';input.max='80';input.step='1';input.value=String(item.crop[i]);
            input.dataset.crop=side.toLowerCase();
            input.addEventListener('input',()=>{item.crop[i]=input.value===''?0:Number(input.value);invalidate();});
            field(cropGrid,side,input);
        });
        if (item.kind==='image') {
            addCropPreview(editContent,item,cropGrid,actions);
        } else {
            editContent.append(make('p','Choose pages or rotate here. Check the actual PDF on the review screen.','rounded-lg bg-zinc-100 p-3 text-sm text-zinc-600'));
        }
        const reset=button('Reset edits',()=>{item.rotation=0;item.crop=[0,0,0,0];item.range='';item.landscape=false;invalidate();renderEdit();});
        actions.append(reset);
        editContent.append(actions);
        const grid=make('div','','grid gap-3 sm:grid-cols-2');
        if(item.kind==='pdf'){
            const range=make('input','','w-full rounded-lg border p-3');
            range.placeholder='All pages (e.g. 1,3-5)';range.value=item.range;range.dataset.pageRange='';
            range.addEventListener('input',()=>{item.range=range.value;invalidate();});
            field(grid,'Pages to print',range);
        }
        const orientation=make('select','','w-full rounded-lg border p-3');
        for(const [v,t] of [['portrait','Portrait'],['landscape','Landscape']]){const option=make('option',t);option.value=v;orientation.append(option);}
        orientation.value=item.landscape?'landscape':'portrait';
        orientation.addEventListener('change',()=>{item.landscape=orientation.value==='landscape';invalidate();});
        field(grid,'Paper orientation',orientation);
        const mode=$('[data-colour]').cloneNode(true);
        delete mode.dataset.colour;mode.dataset.itemColour='';mode.value=item.colour;
        mode.addEventListener('change',()=>{item.colour=mode.value;invalidate();});
        field(grid,'Print type (this file)',mode);
        const copies=make('input','','w-full rounded-lg border p-3');
        copies.type='number';copies.min='1';copies.max='20';copies.value=String(item.copies);copies.dataset.itemCopies='';
        copies.addEventListener('input',()=>{item.copies=Number(copies.value);invalidate();});
        field(grid,'Copies (this file)',copies);
        editContent.append(grid);
        const reorder=make('div','','flex flex-wrap gap-2');
        const idx=items.indexOf(item);
        if(idx>0)reorder.append(button('Move earlier',()=>{[items[idx-1],items[idx]]=[items[idx],items[idx-1]];invalidate();renderEdit();}));
        if(idx<items.length-1)reorder.append(button('Move later',()=>{[items[idx+1],items[idx]]=[items[idx],items[idx+1]];invalidate();renderEdit();}));
        editContent.append(reorder,cropDetails);
    }
    $('[data-edit-done]').addEventListener('click',()=>editDialog.close());
    editDialog.addEventListener('close',()=>{editing=null;editContent.replaceChildren();render();});
    // The normal preview shows the edited image; dragging is enabled only in explicit crop mode.
    function addCropPreview(card,item,cropGrid,actions) {
        const canvas=make('canvas','','mx-auto block max-h-[45dvh] max-w-full rounded border border-zinc-200 bg-white object-contain');
        canvas.dataset.cropCanvas='';
        canvas.setAttribute('aria-label','Image preview');
        const caption=make('p','Edits shown here.','text-center text-xs text-zinc-600');
        card.append(canvas,caption);
        let source,anchor=null,cropping=false;
        const cropButton=button('Crop',()=>{cropping=!cropping;anchor=null;cropButton.textContent=cropping?'Apply crop':'Crop';canvas.style.touchAction=cropping?'none':'auto';canvas.style.cursor=cropping?'crosshair':'default';draw();});
        cropButton.dataset.cropToggle='';
        actions.append(cropButton);
        function draw(){
            if(!source)return;
            const [t,r,b,l]=item.crop.map(Number);
            const valid=[t,r,b,l].every(v=>Number.isFinite(v)&&v>=0&&v<=80)&&t+b<90&&l+r<90;
            const sw=source.naturalWidth,sh=source.naturalHeight;
            const x=valid?sw*l/100:0,y=valid?sh*t/100:0,cw=valid?sw*(1-(l+r)/100):sw,ch=valid?sh*(1-(t+b)/100):sh;
            const scale=Math.min(1,640/Math.max(cropping?sw:cw,cropping?sh:ch));
            const turn=!cropping&&item.rotation%180!==0;
            canvas.width=Math.max(1,Math.round((cropping?sw:turn?ch:cw)*scale));
            canvas.height=Math.max(1,Math.round((cropping?sh:turn?cw:ch)*scale));
            const ctx=canvas.getContext('2d'),w=canvas.width,h=canvas.height;
            ctx.fillStyle='#fff';ctx.fillRect(0,0,w,h);
            if(cropping){
                ctx.drawImage(source,0,0,w,h);
                if(valid){
                    ctx.fillStyle='rgba(0,0,0,.45)';
                    ctx.fillRect(0,0,w,h*t/100);ctx.fillRect(0,h*(1-b/100),w,h*b/100);
                    ctx.fillRect(0,h*t/100,w*l/100,h*(1-(t+b)/100));ctx.fillRect(w*(1-r/100),h*t/100,w*r/100,h*(1-(t+b)/100));
                    ctx.strokeStyle='#2563eb';ctx.lineWidth=2;ctx.strokeRect(w*l/100,h*t/100,w*(1-(l+r)/100),h*(1-(t+b)/100));
                }
            }else{
                ctx.translate(w/2,h/2);ctx.rotate(item.rotation*Math.PI/180);
                ctx.drawImage(source,x,y,cw,ch,-cw*scale/2,-ch*scale/2,cw*scale,ch*scale);
            }
            caption.textContent=valid?(cropping?'Drag around the area to keep, then tap Apply crop.':'Edited image · final A4 preview on Review prints.'):'Invalid crop. Reset edits or adjust the crop.';
        }
        loadImage(item.file).then(img=>{if(!canvas.isConnected)return;source=img;draw();}).catch(()=>{caption.textContent='Image preview unavailable.';});
        function point(event){const rect=canvas.getBoundingClientRect();return [Math.min(100,Math.max(0,(event.clientX-rect.left)/rect.width*100)),Math.min(100,Math.max(0,(event.clientY-rect.top)/rect.height*100))];}
        canvas.addEventListener('pointerdown',event=>{if(busy||!source||!cropping||!event.isPrimary)return;anchor=point(event);canvas.setPointerCapture(event.pointerId);});
        canvas.addEventListener('pointermove',event=>{
            if(!anchor||!event.isPrimary||busy||!cropping)return;
            const [x,y]=point(event);
            const l=Math.min(x,anchor[0]),r=100-Math.max(x,anchor[0]),t=Math.min(y,anchor[1]),b=100-Math.max(y,anchor[1]);
            if(l+r>=90||t+b>=90||Math.max(l,r,t,b)>80)return;
            item.crop=[t,r,b,l].map(v=>Math.round(v));
            cropGrid.querySelectorAll('input').forEach((input,i)=>{input.value=String(item.crop[i]);});
            invalidate();draw();
        });
        for(const name of ['pointerup','pointercancel','lostpointercapture'])canvas.addEventListener(name,()=>{anchor=null;});
        cropGrid.addEventListener('input',draw);
    }
    function thumbnail(img) {
        const scale=Math.min(1,120/Math.max(img.naturalWidth,img.naturalHeight));
        const canvas=document.createElement('canvas');canvas.width=Math.max(1,Math.round(img.naturalWidth*scale));canvas.height=Math.max(1,Math.round(img.naturalHeight*scale));
        const ctx=canvas.getContext('2d');ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);ctx.drawImage(img,0,0,canvas.width,canvas.height);
        return canvas.toDataURL('image/jpeg',0.8);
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
                let kind, count, thumb;
                if (ext === 'pdf') {
                    kind = 'pdf';
                    const pdf = await PDFDocument.load(await file.arrayBuffer());
                    count = pdf.getPageCount();
                    if (count < 1 || count > 200) throw new Error('PDF must contain 1–200 pages.');
                } else if (['jpg', 'jpeg', 'png'].includes(ext)) {
                    kind = 'image'; count = 1; thumb=thumbnail(await loadImage(file));
                } else throw new Error('Choose only PDF, JPG or PNG.');
                added.push({file,kind,count,thumbnail:thumb,range:'',rotation:0,landscape:false,crop:[0,0,0,0],colour:$('[data-colour]').value,copies:Number($('[data-copies]').value)});
            }
            items.push(...added); invalidate(); notice.textContent = items.length + ' document(s) added.';
        } catch(error) { notice.textContent = error.message || 'Unable to read documents.'; }
        finally { busy = false; render(); }
    });
    $('[data-colour]').addEventListener('change', () => { items.forEach(item=>{item.colour=$('[data-colour]').value;});invalidate();render(); });
    $('[data-copies]').addEventListener('change', () => { items.forEach(item=>{item.copies=Number($('[data-copies]').value);});invalidate();render(); });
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
    async function buildParts() {
        const selected = items.map(item => item.kind === 'pdf' ? parsePages(item.range,item.count) : [0]);
        const pageCount = selected.reduce((sum,pages) => sum + pages.length,0);
        if (items.some(item=>!Number.isInteger(item.copies)||item.copies<1||item.copies>20)) throw new Error('Choose 1–20 copies per document.');
        if (pageCount > 200 || selected.reduce((sum,pages,i)=>sum+pages.length*items[i].copies,0) > 500) throw new Error('Select at most 200 document pages and 500 printed pages.');
        const parts = []; let totalBytes = 0;
        for (let i=0; i<items.length;i++) {
            const item=items[i];
            const out = await PDFDocument.create();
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
            const bytes = await out.save();
            totalBytes += bytes.length;
            if (totalBytes > maxFile) throw new Error('Prepared PDFs exceed 10 MB together. Reduce the number or size of documents.');
            parts.push({bytes,colour:item.colour,copies:item.copies});
        }
        return parts;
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
        loadedPreview=false; sync();
        previewImage.hidden=true;
        previewMessage.textContent='Loading page…';
        $('[data-preview-position]').textContent=pageNumber+' / '+draft.pages;
        let offset=pageNumber;
        for (const [i,part] of draft.parts.entries()) {
            if (offset<=part.pages) {
                $('[data-preview-part]').textContent='Document '+(i+1)+' · '+(part.colour==='bw'?'Black & white':'Colour')+' · '+part.copies+' copies';
                break;
            }
            offset-=part.pages;
        }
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
        busy=true; invalidate(); sync(); notice.textContent='Preparing A4 document…';
        try {
            const parts=await buildParts();
            const body=new FormData();
            body.append('token',root.dataset.token);
            parts.forEach((part,i)=>{
                body.append('parts['+i+'][document]',new Blob([part.bytes],{type:'application/pdf'}),'prepared-'+(i+1)+'.pdf');
                body.append('parts['+i+'][colour]',part.colour);
                body.append('parts['+i+'][copies]',String(part.copies));
            });
            body.append('consent','1');
            draft=await post(root.dataset.prepare,body);
            $('[data-quote]').textContent=draft.impressions+' sheet(s) · ₹'+(draft.amount_paise/100).toFixed(2);
            pageNumber=1;dialog.showModal();showPage();notice.textContent='';
        } catch(error) { notice.textContent=error.message||'Unable to prepare preview.'; }
        finally { busy=false;sync(); }
    });
    $('[data-preview-prev]').addEventListener('click',()=>{if(!busy&&draft&&pageNumber>1){pageNumber--;showPage();}});
    $('[data-preview-next]').addEventListener('click',()=>{if(!busy&&draft&&pageNumber<draft.pages){pageNumber++;showPage();}});
    $('[data-close-preview]').addEventListener('click',()=>{if(!busy)dialog.close();});
    dialog.addEventListener('cancel',event=>{if(busy)event.preventDefault();});
    dialog.addEventListener('close',()=>{previewImage.onload=null;previewImage.onerror=null;previewImage.removeAttribute('src');invalidate();});
    confirmButton.addEventListener('click',async()=>{
        if(busy||!draft||!loadedPreview)return;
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
