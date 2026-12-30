// The manifest has five centered columns. Keep physical rows, including repeats and incomplete groups.
export async function readManifest(pdf, canvas) {
    let centers;
    const groups = [];
    let group;
    for (let n=1; n<=pdf.numPages; n++) {
        const page = await pdf.getPage(n);
        const viewport = page.getViewport({scale:2});
        if (viewport.width * viewport.height > 20000000) throw Error('حجم صفحة PDF كبير جداً.');
        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);
        const ctx = canvas.getContext('2d',{willReadFrequently:true});
        await page.render({canvasContext:ctx,viewport}).promise;
        const lines = [];
        for (const t of (await page.getTextContent()).items) {
            if (!t.str?.trim()) continue;
            const [x,y] = viewport.convertToViewportPoint(t.transform[4]+t.width/2,t.transform[5]);
            let line = lines.find(l=>Math.abs(l.y-y)<6);
            if (!line) {line={y,items:[]}; lines.push(line);}
            line.items.push({x,text:t.str.trim().normalize('NFKC')});
        }
        if (!lines.length) throw Error('الصفحة '+n+' لا تحتوي على نص قابل للقراءة.');
        for (const {items,y} of lines.sort((a,b)=>a.y-b.y)) {
            items.sort((a,b)=>a.x-b.x);
            if (items.some(i=>i.text.toUpperCase()==='VIN')) {
                if (items.length!==5) throw Error('عناوين الأعمدة غير مطابقة في الصفحة '+n);
                centers=items.map(i=>i.x);
                group=null;
                continue;
            }
            if (/yerde kal/i.test(items[0].text)) {group=null;continue;}
            if (!centers || items.length<2) throw Error('تعذرت قراءة صف في الصفحة '+n+' · '+items[0].text);
            const cells=['','','','',''];
            for(const item of items){
                const distances=centers.map(c=>Math.abs(c-item.x));
                const col=distances.indexOf(Math.min(...distances));
                cells[col]=(cells[col]+' '+item.text).trim();
            }
            const [vehicle,vin,bl,container,crosser]=cells;
            if (!vin || !vehicle) throw Error('صف غير مكتمل في الصفحة '+n+' · '+vehicle);
            // Sample the VIN cell away from the lettering and the BL/container warning cells.
            const [r,g,b]=ctx.getImageData(Math.round(centers[1]-(centers[2]-centers[1])*0.54),Math.round(y-3),1,1).data;
            const color=r>190&&g>160&&b<135?'yellow':g>r*1.15&&g>b*1.15?'green':r>180&&g<100?'red':'unknown';
            if (!group || group.rows.length===6) {
                group={color,rows:[]}; groups.push(group);
            }
            if (group.color!==color) throw Error('ألوان مختلفة ضمن النقلة نفسها في الصفحة '+n);
            group.rows.push({vehicle,vin:vin.toUpperCase(),bl,container,crosser});
        }
        page.cleanup();
    }
    if (!groups.length) throw Error('لم نعثر على سيارات.');
    return groups;
}
