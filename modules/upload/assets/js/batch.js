(() => {
    'use strict';
    const $=id=>document.getElementById(id);
    const form=$('batchForm'),kind=$('batchKind').value;
    let preview=null,busy=false,page=1;
    const set=(id,v)=>{$(id).textContent=String(v);};
    function node(tag,text,cls){const n=document.createElement(tag);if(text!==undefined)n.textContent=text;if(cls)n.className=cls;return n;}
    function td(row,v){const c=row.insertCell();if(v instanceof Node)c.append(v);else c.textContent=v??'—';return c;}
    function stack(...values){const box=node('div',undefined,'up-stack');for(const value of values)box.append(node('span',value??'—'));return box;}
    function message(text,error=false){set('batchMessage',text);$('batchMessage').classList.toggle('up-error',error);}
    function state(v){busy=v;for(const c of form.elements)c.disabled=v;$('batchConfirm').disabled=v||!preview?.token;if(!v)syncDates();}
    function reset(){preview=null;page=1;$('batchPreview').hidden=true;$('batchDone').hidden=true;$('batchConfirm').disabled=true;}
    function syncDates(){
        if(kind!=='horarios')return;
        for(const [mode,label,input] of [['batchStartMode','batchStartLabel','batchStart'],['batchEndMode','batchEndLabel','batchEnd']]){
            const fixed=$(mode).value==='fija';$(label).hidden=!fixed;$(input).required=fixed;$(input).disabled=!fixed||busy;
        }
    }
    async function request(file,data,json=false){
        const options={method:'POST',credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},body:data};
        if(json){options.headers['Content-Type']='application/json';options.body=JSON.stringify(data);}
        const r=await fetch('../apis/'+file,options);let response;
        try{response=await r.json();}catch{throw new Error('PHP no devolvió JSON. Revisa el log de Apache.');}
        if(!r.ok||response.status!=='success')throw new Error(response.message||'No se pudo completar.');
        return response;
    }
    function render(){
        const table=$('batchRows');table.replaceChildren();if(!preview)return;
        const filter=$('batchFilter').value,rows=preview.filas.filter(r=>filter==='all'||r.accion===filter);
        const pages=Math.max(1,Math.ceil(rows.length/100));page=Math.max(1,Math.min(page,pages));
        for(const r of rows.slice((page-1)*100,page*100)){
            const tr=table.insertRow();td(tr,stack(r.hoja,'Fila '+r.fila));td(tr,r.nombre_bd||r.nombre||'—');
            td(tr,r.horario_bd||r.horario||'—');
            if(kind==='horarios'){
                td(tr,stack(r.fecha_inicio,r.fecha_fin??'Sin fecha fin'));
                td(tr,r.accion==='crear'?'Nueva asignación':r.accion==='omitir'?'Asignado':'—');
            }else{
                td(tr,stack(r.fecha_llegada||(r.fecha&&r.entrada?r.fecha+' '+r.entrada:(r.fecha?r.fecha+' · Sin entrada':'—')),r.fecha_salida||r.salida||(r.fecha?'Sin salida':'—')));
                td(tr,r.puntual===1?'A tiempo':r.puntual===0?'Retardo':r.descanso?'Descanso · sin evaluar':'—');
            }
            const box=node('div',undefined,'up-stack');
            box.append(node('span',({crear:'Importar',omitir:'Omitir',error:'Corregir'})[r.accion],'up-chip '+r.accion));
            for(const m of r.errores||[])box.append(node('small',m,'up-error'));
            for(const m of r.advertencias||[])box.append(node('small',m,'up-muted'));
            td(tr,box);
        }
        if(!rows.length){const c=table.insertRow().insertCell();c.colSpan=6;c.textContent='No hay registros.';}
        set('batchPage','Página '+page+' de '+pages);$('batchPrev').disabled=page===1;$('batchNext').disabled=page>=pages;
    }
    form.addEventListener('change',()=>{if(busy)return;reset();syncDates();message('');});
    form.addEventListener('submit',async e=>{
        e.preventDefault();if(busy)return;
        const data=new FormData(form);reset();state(true);message('Analizando Excel…');
        try{
            const response=await request('batch_preview.php',data);preview=response.data;const s=preview.resumen;
            set('batchNew',s.nuevos);set('batchSkipped',s.omitidos);set('batchErrors',s.errores);set('batchSheets',preview.hojas);
            set('batchInfo',preview.filas.length+' registros');$('batchFilter').value='all';$('batchPreview').hidden=false;render();
            message(s.errores?'Corrige las filas marcadas antes de importar.':response.message,s.errores>0);
        }catch(e){message(e.message,true);}
        finally{state(false);}
    });
    $('batchFilter').addEventListener('change',()=>{page=1;render();});
    $('batchPrev').addEventListener('click',()=>{page--;render();});
    $('batchNext').addEventListener('click',()=>{page++;render();});
    $('batchConfirm').addEventListener('click',async()=>{
        if(busy||!preview?.token)return;
        if(!confirm('¿Importar '+preview.resumen.nuevos+' registro(s)?'))return;
        const token=preview.token;preview.token=null;
        state(true);message('Guardando registros…');
        try{
            const r=await request('batch_confirm.php',{tipo:kind,token,csrf_token:$('batchCsrf').value},true);
            set('batchResult',r.data.creados+' registros creados · '+r.data.omitidos+' omitidos.');
            $('batchPreview').hidden=true;$('batchDone').hidden=false;preview=null;message(r.message);
        }catch(e){message(e.message+' Vuelve a analizar el archivo.',true);}
        finally{state(false);}
    });
    syncDates();
})();
