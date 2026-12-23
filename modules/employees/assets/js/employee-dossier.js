(() => {
    'use strict';
    const el = id => document.getElementById(id);
    const modal=el('dossierModal'), canvas=el('signatureCanvas'), ctx=canvas.getContext('2d');
    const types={EXPEDIENTE:'Expediente',SEGURO_MEDICO:'Seguro médico',CARTA_ESCOLAR:'Carta escolar'};
    const endpoint=name=>'../apis/'+name+'.php';
    let employee=null, busy=false, loaded=false, files=[], flags={}, strokes=[], saved=false, dirty=false, pointer=null, count=0;
    function message(text,error=false){el('dossierMessage').textContent=text;el('dossierMessage').classList.toggle('dossier-error',error);}
    function element(tag, css, text){const n=document.createElement(tag);if(css)n.className=css;if(text!==undefined)n.textContent=text;return n;}
    async function request(name, options={}, params={}){
        const url=new URL(endpoint(name),location.href);
        Object.entries(params).forEach(([k,v])=>url.searchParams.set(k,String(v)));
        const response=await fetch(url,{credentials:'same-origin',cache:'no-store',...options,headers:{Accept:'application/json',...(options.headers||{})}});
        let result;
        try{result=await response.json();}catch(_){throw new Error('No se recibió JSON. Revisa la sesión, el tamaño del archivo y el registro PHP.');}
        if(!response.ok||result.status!=='success')throw new Error(result.message||'No se pudo completar la operación.');
        return result;
    }
    const json=(name,data)=>request(name,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...data,csrf_token:el('dossierCsrf').value,id_empleado:employee.id_empleado})});
    function link(file,mode){
        const a=element('a','dossier-link',mode==='ver'?'Ver':'Descargar');
        const url=new URL(endpoint('employee_document'),location.href);
        url.searchParams.set('id_empleado',String(employee.id_empleado));
        url.searchParams.set('id_archivo',file.id_archivo);
        url.searchParams.set('modo',mode);
        a.href=url.href;
        if(mode==='ver'){a.target='_blank';a.rel='noopener noreferrer';}
        return a;
    }
    function renderFiles(){
        const container=el('dossierFiles');container.replaceChildren();
        Object.entries(types).forEach(([type,label])=>{
            const rows=files.filter(file=>file.tipo===type);
            const card=element('article','dossier-category');
            const head=element('div','dossier-category-header');
            const title=element('div','');
            title.append(element('h3','',label),element('small','',rows.length+' '+(rows.length===1?'archivo':'archivos')));
            const delivered=rows.length>0||Number(flags[type])===1;
            head.append(title,element('span','dossier-badge '+(delivered?'dossier-delivered':'dossier-pending'),delivered?'Entregado':'Pendiente'));
            card.append(head);
            if(!rows.length)card.append(element('p','dossier-empty',Number(flags[type])===1?'Entregado físicamente · sin archivo digital.':'Aún no hay archivos.'));
            for(const file of rows){
                const row=element('div','dossier-file');
                const meta=element('div','dossier-file-meta');
                meta.append(element('strong','',file.nombre),element('small','',(file.tamano/1024).toFixed(1)+' KB · '+file.creado_en));
                const actions=element('div','dossier-file-actions');
                const del=element('button','dossier-remove','Eliminar');del.type='button';del.disabled=busy;
                del.addEventListener('click',()=>deleteFile(file));
                actions.append(link(file,'ver'),link(file,'descargar'),del);
                row.append(meta,actions);card.append(row);
            }
            container.append(card);
        });
    }
    function toggleControls(){
        ['dossierType','dossierFile','dossierUpload','signatureUndo','signatureClear','signatureSave','signatureDelete'].forEach(id=>el(id).disabled=busy||!loaded);
        if(!busy&&loaded){
            el('signatureUndo').disabled=strokes.length===0;
            el('signatureClear').disabled=strokes.length===0;
            el('signatureSave').disabled=!dirty||!strokes.some(s=>s.length>1);
            el('signatureDelete').disabled=!saved;
        }
        el('dossierClose').disabled=busy;
        canvas.classList.toggle('dossier-disabled',busy||!loaded);
        for(const b of el('dossierFiles').querySelectorAll('button'))b.disabled=busy||!loaded;
    }
    function draw(){
        if(!ctx)return;
        ctx.clearRect(0,0,canvas.width,canvas.height);
        ctx.lineWidth=3;ctx.lineCap='round';ctx.lineJoin='round';ctx.strokeStyle='#171717';ctx.fillStyle='#171717';
        for(const s of strokes){
            if(!s.length)continue;
            ctx.beginPath();ctx.moveTo(s[0].x*canvas.width,s[0].y*canvas.height);
            if(s.length===1){ctx.beginPath();ctx.arc(s[0].x*canvas.width,s[0].y*canvas.height,1.5,0,Math.PI*2);ctx.fill();continue;}
            for(let i=1;i<s.length;i++)ctx.lineTo(s[i].x*canvas.width,s[i].y*canvas.height);
            ctx.stroke();
        }
    }
    function restore(signature, exists){
        saved=Boolean(exists);dirty=false;pointer=null;
        const valid=signature?.version===1&&Array.isArray(signature.trazos)&&signature.trazos.every(s=>Array.isArray(s)&&s.every(p=>p&&Number.isFinite(p.x)&&Number.isFinite(p.y)&&p.x>=0&&p.x<=1&&p.y>=0&&p.y<=1));
        strokes=valid?signature.trazos.map(s=>s.map(p=>({x:p.x,y:p.y}))):[];
        count=strokes.reduce((n,s)=>n+s.length,0);
        el('signatureStatus').textContent=saved?(valid?'Firma guardada · puedes sustituirla':'Firma anterior en otro formato · puedes reemplazarla'):'Sin firma guardada';
        draw();
    }
    async function load(initial=false){
        const result=await request('get_employee_documents',{}, {id_empleado:employee.id_empleado});
        files=result.data.archivos;flags=result.data.estados;
        if(initial)restore(result.data.firma,result.data.firma_existente);
        loaded=true;renderFiles();
    }
    async function mutation(action,refresh=true){
        if(busy||!loaded)return;
        busy=true;toggleControls();message('Guardando…');
        try{
            const result=await action();
            message(result.message);
            if(refresh){
                try{await load();if(!await getEmployees())message('Documento actualizado. Recarga el listado de empleados para ver el nuevo estado.',true);}
                catch(_){loaded=false;message('Cambio guardado, pero no se pudo actualizar la ficha. Ciérrala y vuelve a abrirla.',true);}
            }
        }catch(error){message(error.message,true);}
        finally{busy=false;toggleControls();}
    }
    window.openEmployeeDossier=async function(record){
        if(busy||modal.open)return;
        employee=record;loaded=false;files=[];flags={};
        el('dossierUploadForm').reset();el('dossierFiles').replaceChildren();
        el('dossierTitle').textContent='Documentos y firma';el('dossierSubtitle').textContent=record.nombre+' · '+record.clave;
        restore(null,false);selectTab(false);modal.showModal();
        busy=true;toggleControls();message('Cargando ficha…');
        try{await load(true);message('');}
        catch(error){message(error.message,true);}
        finally{busy=false;toggleControls();}
    };
    function selectTab(signature){
        for(const [tab,panel,selected] of [['dossierDocumentsTab','dossierDocuments',!signature],['dossierSignatureTab','dossierSignature',signature]]){
            el(tab).setAttribute('aria-selected',String(selected));el(tab).tabIndex=selected?0:-1;el(panel).hidden=!selected;
        }
        if(signature)draw();
    }
    el('dossierDocumentsTab').addEventListener('click',()=>selectTab(false));
    el('dossierSignatureTab').addEventListener('click',()=>selectTab(true));
    for(const id of ['dossierDocumentsTab','dossierSignatureTab'])el(id).addEventListener('keydown',event=>{
        if(['ArrowLeft','ArrowRight','Home','End'].includes(event.key)){event.preventDefault();const next=event.key==='End'||(event.key!=='Home'&&id==='dossierDocumentsTab');selectTab(next);el(next?'dossierSignatureTab':'dossierDocumentsTab').focus();}
    });
    function canClose(){return !busy&&(!dirty||confirm('Hay cambios de firma sin guardar. ¿Cerrar la ficha?'));}
    el('dossierClose').addEventListener('click',()=>{if(canClose())modal.close();});
    modal.addEventListener('cancel',e=>{if(!canClose())e.preventDefault();});
    el('dossierUploadForm').addEventListener('submit',async e=>{
        e.preventDefault();if(!loaded||busy)return;
        const file=el('dossierFile').files[0];if(!file)return;
        if(file.size>10*1024*1024){message('El archivo supera 10 MB.',true);return;}
        const data=new FormData(e.currentTarget);
        data.append('csrf_token',el('dossierCsrf').value);data.append('id_empleado',employee.id_empleado);
        await mutation(async()=>{const result=await request('upload_employee_document',{method:'POST',body:data});el('dossierFile').value='';return result;});
    });
    function deleteFile(file){
        if(busy||!loaded||!confirm('¿Eliminar permanentemente '+file.nombre+'?'))return;
        mutation(()=>json('delete_employee_document',{id_archivo:file.id_archivo}));
    }
    function point(event){
        const r=canvas.getBoundingClientRect();
        return {x:Math.max(0,Math.min(1,(event.clientX-r.left)/r.width)),y:Math.max(0,Math.min(1,(event.clientY-r.top)/r.height))};
    }
    canvas.addEventListener('pointerdown',event=>{
        if(!ctx||busy||!loaded||pointer!==null||event.button!==0||count>=10000||strokes.length>=200)return;
        event.preventDefault();pointer=event.pointerId;canvas.setPointerCapture(pointer);strokes.push([point(event)]);count++;dirty=true;draw();toggleControls();
    });
    canvas.addEventListener('pointermove',event=>{
        if(pointer!==event.pointerId||busy||count>=10000)return;
        const p=point(event),s=strokes[strokes.length-1],last=s[s.length-1];
        if(Math.hypot((p.x-last.x)*900,(p.y-last.y)*300)<1.4)return;
        s.push(p);count++;draw();toggleControls();
    });
    function endStroke(event){if(pointer===event.pointerId){pointer=null;toggleControls();}}
    ['pointerup','pointercancel','lostpointercapture'].forEach(name=>canvas.addEventListener(name,endStroke));
    el('signatureUndo').addEventListener('click',()=>{if(busy||!loaded||pointer!==null||!strokes.length)return;count-=strokes.pop().length;dirty=true;draw();toggleControls();});
    el('signatureClear').addEventListener('click',()=>{if(busy||!loaded||pointer!==null)return;strokes=[];count=0;dirty=true;draw();toggleControls();});
    el('signatureSave').addEventListener('click',()=>{
        if(busy||!loaded||!dirty||pointer!==null)return;
        if(saved&&!confirm('¿Reemplazar la firma guardada por el trazo actual?'))return;
        mutation(async()=>{const result=await json('save_employee_signature',{firma:{version:1,ancho:900,alto:300,trazos:strokes}});restore(result.data.firma,true);return result;},false);
    });
    el('signatureDelete').addEventListener('click',()=>{
        if(!saved||busy||!loaded||!confirm('¿Eliminar la firma guardada de este empleado?'))return;
        mutation(async()=>{const result=await json('save_employee_signature',{firma:null});restore(null,false);return result;},false);
    });
})();
