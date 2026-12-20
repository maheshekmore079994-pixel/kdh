import { LIMITS, parsePages, imagePlacement } from './processing.js';

export async function buildPdf(entries, {landscape=false, margin=8}={}) {
    const { PDFDocument, degrees } = await import('pdf-lib');
    const output = await PDFDocument.create();
    let total = 0;
    if (!entries.length || entries.length > LIMITS.files || entries.reduce((n,e)=>n+e.file.size,0)>LIMITS.bytes) throw new Error('Select up to 20 files, 50 MB total.');
    for (const entry of entries) {
        const bytes = await entry.file.arrayBuffer();
        if (entry.file.type === 'application/pdf' || /\.pdf$/i.test(entry.file.name)) {
            const source = await PDFDocument.load(bytes);
            const indices = parsePages(entry.range || '', source.getPageCount());
            total += indices.length;
            if (total > LIMITS.pages) throw new Error('Output exceeds 200 pages.');
            for (const page of await output.copyPages(source, indices)) {
                page.setRotation(degrees((page.getRotation().angle + Number(entry.rotation || 0)) % 360));
                output.addPage(page);
            }
        } else {
            if (++total > LIMITS.pages) throw new Error('Output exceeds 200 pages.');
            const image = entry.file.type === 'image/png' ? await output.embedPng(bytes) : await output.embedJpg(bytes);
            const p = imagePlacement(image.width,image.height,landscape,Number(margin));
            output.addPage([p.pageWidth,p.pageHeight]).drawImage(image,{x:p.x,y:p.y,width:p.width,height:p.height});
        }
    }
    return output.save();
}
document.addEventListener('alpine:init', () => {
    Alpine.data('pdfToolkit', () => ({
        entries: [], filename:'kdh-document', busy:false, error:'', landscape:'portrait', margin:8, url:'', disposed:false,
        get downloadName(){
            let name = this.filename.trim().replace(/(?:\.pdf)+$/i,'').replace(/[<>:"/\\|?*\x00-\x1f]/g,'_').replace(/[. ]+$/g,'').trim();
            if (/^(con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\.|$)/i.test(name)) name = '_' + name;
            return (name || 'kdh-document') + '.pdf';
        },
        invalidate(){if(this.url) URL.revokeObjectURL(this.url);this.url='';},
        remove(i){this.invalidate();this.entries.splice(i,1);},
        add(event) {
            this.invalidate();this.error='';
            const files=Array.from(event.target.files); event.target.value='';
            if (this.entries.length+files.length>LIMITS.files || [...this.entries.map(e=>e.file),...files].reduce((n,f)=>n+f.size,0)>LIMITS.bytes) {this.error='Limit: 20 files and 50 MB total.';return;}
            for (const file of files) {
                if (!['application/pdf','image/jpeg','image/png'].includes(file.type) && !/\.pdf$/i.test(file.name)) {this.error='Only PDF, JPG and PNG are supported.';continue;}
                this.entries.push({id:crypto.randomUUID(),file,name:file.name,pdf:file.type==='application/pdf'||/\.pdf$/i.test(file.name),range:'',rotation:0});
            }
        },
        move(i,delta) {this.invalidate();const j=i+delta;if(j<0||j>=this.entries.length)return;const [entry]=this.entries.splice(i,1);this.entries.splice(j,0,entry);},
        async generate() {
            if(this.busy)return;this.busy=true;this.error='';
            if(this.url) URL.revokeObjectURL(this.url);this.url='';
            try {
                const entries=this.entries.map(e=>({...e,file:Alpine.raw(e.file)}));
                const bytes=await buildPdf(entries,{landscape:this.landscape==='landscape',margin:this.margin});
                if(this.disposed)return;
                this.url=URL.createObjectURL(new Blob([bytes],{type:'application/pdf'}));
            } catch(error) {this.error='Could not create PDF: '+error.message;}
            finally {this.busy=false;}
        },
        destroy(){this.disposed=true;this.invalidate();}
    }));
});
