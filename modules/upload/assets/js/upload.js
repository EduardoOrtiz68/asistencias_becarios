(() => {
    'use strict';
    const el=id=>document.getElementById(id);
    const form=el('upForm'),file=el('upFile'),drop=el('upDrop');
    let selected=null,preview=null,busy=false,revision=0;
    const text=(id,value)=>{el(id).textContent=String(value);};
    function node(tag,content,cls){const v=document.createElement(tag);if(content!==undefined)v.textContent=content;if(cls)v.className=cls;return v;}
    function cell(row,content){const td=row.insertCell();if(content instanceof Node)td.append(content);else td.textContent=content??'—';return td;}
    function stack(values){const b=node('div',undefined,'up-stack');for(const v of values)b.append(node('span',v??'—'));return b;}
    function message(msg,error=false){text('upMessage',msg);el('upMessage').classList.toggle('up-error',error);}
    function state(on){busy=on;file.disabled=on;el('upAnalyze').disabled=on;el('upConfirm').disabled=on||!preview?.token;}
    function reset(){revision++;preview=null;el('upPreview').hidden=true;el('upDone').hidden=true;el('upConfirm').disabled=true;}
    function choose(f){
        reset();selected=null;message('');
        if(!f){text('upFileName','.xlsx · Máximo 5 MB y 1000 practicantes');return;}
        if(!f.name.toLowerCase().endsWith('.xlsx')||!f.size||f.size>5*1024*1024){message('Selecciona un archivo XLSX de hasta 5 MB.',true);return;}
        selected=f;text('upFileName',f.name+' · '+Math.ceil(f.size/1024)+' KB');
    }
    file.addEventListener('change',()=>choose(file.files[0]));
    ['dragenter','dragover'].forEach(event=>drop.addEventListener(event,e=>{e.preventDefault();if(!busy)drop.classList.add('drag');}));
    ['dragleave','drop'].forEach(event=>drop.addEventListener(event,e=>{e.preventDefault();drop.classList.remove('drag');}));
    drop.addEventListener('drop',e=>{if(busy)return;file.value='';choose(e.dataTransfer.files[0]);});
    // El archivo arrastrado se guarda en selected aun si no se puede modificar FileList.
    form.noValidate=true;
    async function request(endpoint,body,json=false){
        const options={method:'POST',credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},body};
        if(json){options.headers['Content-Type']='application/json';options.body=JSON.stringify(body);}
        const r=await fetch('../apis/'+endpoint,options);let data;
        try{data=await r.json();}catch{throw new Error('El servidor no devolvió JSON. Consulta el error de PHP.');}
        if(!r.ok||data.status!=='success')throw new Error(data.message||'No se pudo completar la operación.');
        return data;
    }
    function renderRows(){
        const table=el('upRows');table.replaceChildren();
        if(!preview)return;
        const filter=el('upFilter').value;
        const rows=preview.filas.filter(r=>filter==='all'||r.accion===filter);
        for(const r of rows){
            const row=table.insertRow();cell(row,r.fila);cell(row,r.nombre);
            cell(row,stack([r.institucion,r.escolaridad]));
            cell(row,stack([r.sucursal?(r.sucursal+(r.crear_sucursal?' · Nueva':'')):null,r.area?(r.area+(r.crear_area?' · Nueva':'')):null]));
            cell(row,stack([r.fecha_ingreso,r.fecha_termino]));cell(row,r.horas_requeridas);
            const docs=node('div',undefined,'up-stack');
            for(const [k,label] of [['expediente','Expediente'],['seguro','Seguro'],['carta','Carta']]){
                if(r[k]===undefined)continue;
                docs.append(node('span',label+': '+(Number(r[k])===1?'Entregado':'Pendiente'),Number(r[k])===1?'up-green':'up-muted'));
            }
            cell(row,docs);cell(row,r.observaciones);
            const action=node('div',undefined,'up-stack');
            action.append(node('span',({crear:'Crear',omitir:'Omitir',error:'Corregir'})[r.accion]||r.accion,'up-chip '+r.accion));
            for(const m of r.errores||[])action.append(node('small',m,'up-error'));
            for(const m of r.advertencias||[])action.append(node('small',m,'up-muted'));
            cell(row,action);
        }
        if(!rows.length){const c=table.insertRow().insertCell();c.colSpan=9;c.textContent='No hay filas para mostrar.';}
    }
    form.addEventListener('submit',async e=>{
        e.preventDefault();if(busy)return;
        if(!selected){message('Selecciona primero un archivo Excel.',true);return;}
        reset();const token=revision;state(true);message('Analizando el archivo…');
        try{
            const fd=new FormData();fd.append('excel',selected);fd.append('csrf_token',el('upCsrf').value);
            const response=await request('preview.php',fd);
            if(token!==revision)return;
            preview=response.data;const s=preview.resumen;
            text('upNew',s.nuevos);text('upExisting',s.existentes);text('upErrors',s.errores);text('upAreas',s.areas_nuevas);text('upBranches',s.sucursales_nuevas);
            text('upInfo',preview.hoja+' · '+preview.filas.length+' fila(s)');el('upFilter').value='all';el('upPreview').hidden=false;renderRows();
            message(s.errores?'Corrige los errores en el Excel y vuelve a analizarlo.':response.message,s.errores>0);
        }catch(e){message(e.message,true);}
        finally{state(false);}
    });
    el('upFilter').addEventListener('change',renderRows);
    el('upConfirm').addEventListener('click',async()=>{
        if(busy||!preview?.token)return;
        if(!confirm('¿Crear '+preview.resumen.nuevos+' empleado(s) y sus catálogos faltantes?'))return;
        const token=preview.token;preview.token=null;state(true);message('Importando practicantes…');
        try{
            const result=await request('confirm.php',{token,csrf_token:el('upCsrf').value},true);
            const s=result.data.resumen;
            text('upDoneSummary',s.creados+' creados · '+s.omitidos+' omitidos · '+s.areas_creadas+' áreas creadas · '+s.sucursales_creadas+' sucursales creadas');
            const t=el('upDoneRows');t.replaceChildren();
            for(const r of result.data.filas){const row=t.insertRow();cell(row,r.fila);cell(row,r.nombre);cell(row,r.accion==='creado'?'Creado':'Omitido');cell(row,r.clave);}
            el('upPreview').hidden=true;el('upDone').hidden=false;message(result.message);
            preview=null;
        }catch(e){message(e.message+' Analiza nuevamente el archivo antes de reintentar.',true);}
        finally{state(false);}
    });
})();
