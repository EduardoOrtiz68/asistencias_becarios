(() => {
    'use strict';
    const el = id => document.getElementById(id);
    const set = (id, value) => { el(id).textContent = value; };
    const filters = ['dbSearch','dbBranch','dbArea','dbStatus','dbProgress','dbDocs','dbInstitution','dbEducation','dbShift','dbShiftState','dbEnding','dbOpen'];
    const stateLabels = {vigente:'Vigente', proximo:'Próximo', finalizado:'Finalizado'};
    const dayLabels = {Lun:'Lun',Mar:'Mar',Mie:'Mié',Jue:'Jue',Vie:'Vie',Sab:'Sáb',Dom:'Dom'};
    const numbers = new Intl.NumberFormat('es-MX', {maximumFractionDigits:2});
    const collator = new Intl.Collator('es-MX',{numeric:true,sensitivity:'base'});
    const normalize = value => String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    let employees = [], areas = [], branches = [], today = '', page = 1, loading = false, loaded = false;
    let editing = false, stale = false, permissions = {};
    let documentEmployee=null, documentType='EXPEDIENTE', documentData=null, documentBusy=false;
    const types={EXPEDIENTE:'Expediente',SEGURO_MEDICO:'Seguro médico',CARTA_ESCOLAR:'Carta escolar'};
    const documentModal=el('dbDocumentModal');
    const editModal = el('dbEditModal');
    const editForm = el('dbEditForm');
    const field = name => editForm.elements.namedItem(name);

    function node(tag, css, content) {
        const n = document.createElement(tag);
        if (css) n.className = css;
        if (content !== undefined) n.textContent = content;
        return n;
    }
    function td(row, content, css) {
        const cell = row.insertCell();
        if (css) cell.className = css;
        if (content instanceof Node) cell.append(content);
        else cell.textContent = content ?? 'N/A';
        return cell;
    }
    function chip(text, kind) { return node('span','db-chip db-'+kind,text); }
    function doc(value,employee,type) {
        const box=node('div','db-doc-cell');
        const files=employee.archivos?.[type] || [];
        box.append(Number(value)===1 || files.length ? chip('Entregado','ok') : chip('Pendiente','missing'));
        const count=Number(employee.conteos_documentos?.[type] ?? files.length);
        if(!count && Number(value)===1)box.append(node('small','db-sub','Sin archivo digital'));
        if(permissions.ver){
            const manage=node('button','db-button db-doc-manage',count?'Gestionar':(permissions.subir?'Subir / estado':'Consultar estado'));
            manage.type='button';
            manage.addEventListener('click',()=>openDocuments(employee,type));
            box.append(manage);
        }
        if(!files.length)return box;
        const list=node(files.length>1?'details':'div','db-doc-list');
        if(files.length>1)list.append(node('summary','',files.length+' archivos'));
        for(const file of files){
            const item=node('div','db-doc-file');
            item.append(node('span','db-doc-name',file.nombre));
            const actions=node('div','db-doc-actions');
            for(const [mode,label] of [['ver','Ver'],['descargar','Descargar']]){
                if(mode==='descargar'&&!permissions.descargar)continue;
                const a=node('a','db-doc-link',label);
                a.href='../../employees/apis/employee_document.php?'+new URLSearchParams({id_empleado:String(employee.id_empleado),id_archivo:String(file.id_archivo),modo:mode});
                if(mode==='ver'){a.target='_blank';a.rel='noopener noreferrer';}
                actions.append(a);
            }
            item.append(actions);list.append(item);
        }
        box.append(list);
        return box;
    }
    function allDocs(e) { return ['expediente','seguro','carta'].every(k => Number(e[k]) === 1); }
    function date(value) { return value ? value.split('-').reverse().join('/') : 'N/A'; }
    function duration(seconds) {
        if (seconds === null || seconds === undefined) return 'N/A';
        const n = Math.max(0, Math.floor(Number(seconds)));
        const hours = Math.floor(n/3600), minutes = Math.floor(n%3600/60), rest = n%60;
        return numbers.format(hours)+' h '+String(minutes).padStart(2,'0')+' min'+(rest ? ' '+rest+' s':'');
    }
    function clock(value) {
        if (!value) return '—';
        return value.endsWith(':00') ? value.slice(0,5) : value;
    }
    function scheduleSummary(e) {
        const box = node('div','db-schedule');
        const shift = e.horario;
        if (!shift) { box.textContent = 'Sin asignación'; return box; }
        box.append(node('strong','',shift.nombre));
        box.append(node('span','db-sub',stateLabels[shift.estado]+' · '+date(shift.fecha_inicio)+' – '+(shift.fecha_fin ? date(shift.fecha_fin):'Sin fin')));
        // Agrupar días consecutivos con horas iguales.
        const groups = [];
        for (const d of shift.dias) {
            const text = d.incompleto ? 'Horario incompleto' : d.entrada === null ? 'Descanso' :
                clock(d.entrada)+' – '+clock(d.salida)+(d.salida < d.entrada?' (+1 día)':'');
            const last = groups[groups.length-1];
            if (last && last.text === text) last.days.push(dayLabels[d.dia]);
            else groups.push({text,days:[dayLabels[d.dia]]});
        }
        for (const group of groups) {
            const line = node('div','db-hours');
            const days = group.days.length === 1 ? group.days[0] : group.days[0]+'–'+group.days[group.days.length-1];
            line.append(node('span','',days),node('span','',group.text));
            box.append(line);
        }
        if (e.horarios_solapados) box.append(chip('Turnos solapados','warn'));
        return box;
    }
    function progressCell(e) {
        if (e.avance === null) return node('span','db-sub','N/A');
        const box = node('div','db-progress'+(e.estado_avance==='completo'?' db-done':''));
        box.append(node('strong','db-num',numbers.format(e.avance)+' %'));
        const p = document.createElement('progress');
        p.max=100;
        p.value=Math.max(0,Math.min(100,Number(e.avance)));
        p.setAttribute('aria-label','Avance de '+e.nombre+': '+e.avance+' por ciento');
        box.append(p);
        return box;
    }
    function notesCell(e) {
        const box = node('div','db-notes');
        const text = String(e.observaciones ?? '').trim();
        if (!text) { box.textContent = '—'; return box; }
        box.append(node('span','',text.length > 100 ? text.slice(0,100)+'…' : text));
        if (text.length > 100) {
            const b = node('button','db-note-link','Ver observación');
            b.type='button';
            b.addEventListener('click',()=>{
                set('dbNotesTitle','Observaciones · '+e.clave);
                set('dbNotesText',text);
                el('dbNotesModal').showModal();
            });
            box.append(b);
        }
        return box;
    }
    function renderRow(table,e) {
        const row=table.insertRow();
        const identity=node('div','db-identity');
        identity.append(node('span','db-key',e.clave),node('strong','',e.nombre),node('span','db-sub','ID: '+e.id_empleado));
        identity.append(chip(Number(e.activo)===1?'Activo':'Inactivo',Number(e.activo)===1?'ok':'neutral'));
        td(row,identity);
        td(row,date(e.fecha_ingreso));
        td(row,e.fecha_termina ? date(e.fecha_termina) : e.fecha_ingreso ? 'Sin fecha fin':'N/A');
        td(row,e.horas_requeridas===null?'N/A':numbers.format(e.horas_requeridas)+' h','db-num');
        const worked=node('div','db-num',duration(e.segundos_trabajados));
        if (e.entradas_abiertas>0) worked.append(node('span','db-sub',e.entradas_abiertas+' sin salida'));
        td(row,worked);
        td(row,duration(e.segundos_pendientes),'db-num');
        td(row,progressCell(e));
        td(row,scheduleSummary(e));
        td(row,doc(e.expediente,e,'EXPEDIENTE'));td(row,doc(e.seguro,e,'SEGURO_MEDICO'));td(row,doc(e.carta,e,'CARTA_ESCOLAR'));
        td(row,notesCell(e));
        td(row,e.institucion || 'N/A','db-text-cell');
        td(row,e.escolaridad || 'N/A','db-text-cell');
        td(row,e.sucursal || 'Sin sucursal','db-text-cell');
        td(row,e.area || 'N/A','db-text-cell');
        const review=node('a','db-button','Ver asistencias');
        review.href='../../revision/views/index.php?id_empleado='+encodeURIComponent(String(e.id_empleado));
        const edit = node('button','db-button','Editar');
        edit.type='button';
        edit.addEventListener('click',()=>openEdit(e));
        const actions = node('div','db-row-actions');
        if(permissions.editar_empleado)actions.append(edit);
        if(permissions.ver_asistencias)actions.append(review);
        td(row,actions);
    }
    function options(id, pairs, missingLabel) {
        const sel=el(id), current=sel.value;
        const map=new Map();
        let missing=false;
        for (const [value,label] of pairs) {
            if (value===null || value===undefined || value==='') missing=true;
            else map.set('v:'+value,label || String(value));
        }
        sel.replaceChildren(new Option('Todos',''));
        if (missing && missingLabel) sel.add(new Option(missingLabel,'missing'));
        for (const [value,label] of [...map].sort((a,b)=>collator.compare(a[1],b[1]))) sel.add(new Option(label,value));
        if ([...sel.options].some(o=>o.value===current)) sel.value=current;
    }
    function fillFilters(){
        options('dbBranch',employees.map(e=>[e.id_sucursal,e.sucursal]),'Sin sucursal');
        options('dbArea',employees.map(e=>[e.id_area,e.area]),'Sin departamento');
        options('dbInstitution',employees.map(e=>[e.institucion,e.institucion]),'Sin institución');
        options('dbEducation',employees.map(e=>[e.escolaridad,e.escolaridad]),'Sin escolaridad');
        options('dbShift',employees.map(e=>[e.horario?.id_turno,e.horario?.nombre]),'Sin turno');
    }
    function matchesValue(filter,value) {
        return !filter || (filter==='missing' ? value===null || value===undefined || value==='' : filter==='v:'+value);
    }
    function next30days() {
        const d = new Date(today+'T00:00:00Z');
        d.setUTCDate(d.getUTCDate()+30);
        return d.toISOString().slice(0,10);
    }
    function filtered(){
        const f = Object.fromEntries(filters.map(id=>[id,el(id).value]));
        const q=normalize(f.dbSearch);
        const horizon=today ? next30days(): '';
        return employees.filter(e=>{
            if(q && ![e.clave,e.id_empleado,e.nombre].some(v=>normalize(v).includes(q))) return false;
            if(!matchesValue(f.dbBranch,e.id_sucursal)||!matchesValue(f.dbArea,e.id_area)||
               !matchesValue(f.dbInstitution,e.institucion)||!matchesValue(f.dbEducation,e.escolaridad)||
               !matchesValue(f.dbShift,e.horario?.id_turno)) return false;
            if(f.dbStatus && String(e.activo)!==f.dbStatus) return false;
            if(f.dbProgress && e.estado_avance!==f.dbProgress) return false;
            if(f.dbDocs==='complete' && !allDocs(e)) return false;
            if(f.dbDocs==='missing' && allDocs(e)) return false;
            if(['expediente','seguro','carta'].includes(f.dbDocs) && Number(e[f.dbDocs])===1) return false;
            if(f.dbShiftState && (e.horario?.estado || 'none')!==f.dbShiftState) return false;
            if(f.dbEnding==='next30' && !(e.fecha_termina && e.fecha_termina>=today && e.fecha_termina<=horizon))return false;
            if(f.dbEnding==='past' && !(e.fecha_termina && e.fecha_termina<today))return false;
            if(f.dbEnding==='unlimited' && !(e.fecha_ingreso && !e.fecha_termina))return false;
            if(f.dbEnding==='none' && (e.fecha_ingreso || e.fecha_termina))return false;
            if(f.dbOpen==='yes' && !e.entradas_abiertas)return false;
            if(f.dbOpen==='no' && e.entradas_abiertas)return false;
            return true;
        });
    }
    function sorted(list) {
        const mode=el('dbSort').value;
        const compareName=(a,b)=>collator.compare(a.nombre,b.nombre)||collator.compare(a.clave,b.clave);
        return list.sort((a,b)=>{
            let value=0;
            if(mode==='key') value=collator.compare(a.clave,b.clave);
            if(mode==='progress') value=(b.avance ?? -1)-(a.avance ?? -1);
            if(mode==='pending')value=(b.segundos_pendientes ?? -1)-(a.segundos_pendientes ?? -1);
            if(mode==='end')value=collator.compare(a.fecha_termina || '9999-99-99',b.fecha_termina || '9999-99-99');
            if(mode==='start')value=collator.compare(b.fecha_ingreso || '',a.fecha_ingreso || '');
            return value || compareName(a,b);
        });
    }
    function render(){
        if(!loaded)return;
        const list=sorted(filtered());
        set('statTotal',numbers.format(list.length));
        set('statActive',list.filter(e=>Number(e.activo)===1).length+' activos');
        set('statComplete',list.filter(e=>e.estado_avance==='completo').length);
        set('statPending',list.filter(e=>e.estado_avance==='pendiente').length);
        set('statDocs',list.filter(e=>!allDocs(e)).length);
        set('dbCount',list.length+' de '+employees.length+' empleados');
        const size=Number(el('dbSize').value);
        const pages=Math.max(1,Math.ceil(list.length/size));
        page=Math.max(1,Math.min(page,pages));
        const start=(page-1)*size, end=Math.min(start+size,list.length);
        const table=el('dbRows');
        table.replaceChildren();
        if (!list.length) {
            const cell=table.insertRow().insertCell();
            cell.colSpan=17;cell.className='db-empty';cell.textContent='No se encontraron empleados con los filtros seleccionados.';
        } else list.slice(start,end).forEach(e=>renderRow(table,e));
        set('dbPageInfo',list.length ? (start+1)+'–'+end+' de '+list.length+' · Página '+page+' de '+pages : '0 resultados');
        el('dbPrev').disabled=page===1;
        el('dbNext').disabled=page>=pages;
    }
    async function load(){
        if(loading)return false;
        loading=true;el('dbRefresh').disabled=true;
        el('dbMessage').classList.remove('db-error');
        set('dbMessage','Actualizando datos…');
        try{
            const response=await fetch('../apis/get_dashboard.php',{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
            let result;
            try{result=await response.json();}catch(_){throw new Error('El servidor no devolvió JSON. Revisa la sesión y el registro de errores PHP.');}
            if(!response.ok||result.status!=='success')throw new Error(result.message||'No se pudo cargar el Dashboard.');
            if(!Array.isArray(result.data?.employees)||!/^\d{4}-\d{2}-\d{2}$/.test(result.data?.hoy ?? ''))throw new Error('Respuesta de Dashboard incompleta.');
            if(!Array.isArray(result.data.areas)||!Array.isArray(result.data.branches)) throw new Error('Actualiza la API del Dashboard para cargar los catálogos.');
            permissions=result.data.permisos_documentos||{};
            employees=result.data.employees;
            areas=result.data.areas;
            branches=result.data.branches;
            stale=false;
            today=result.data.hoy;
            loaded=true;
            fillFilters();
            render();
            set('dbUpdated','Última actualización: '+result.data.actualizado+' (hora del servidor).');
            set('dbMessage','');
            return true;
        }catch(error){
            stale=true;
            el('dbMessage').classList.add('db-error');
            set('dbMessage',(error.message||'No se pudo conectar.')+(loaded?' Se muestran los últimos datos obtenidos.':''));
            if(!loaded){
                const table=el('dbRows');table.replaceChildren();
                const cell=table.insertRow().insertCell();cell.colSpan=17;cell.className='db-empty';cell.textContent='No se pudo cargar la información.';
                set('dbCount','Sin datos disponibles');
            }
            return false;
        }finally{loading=false;el('dbRefresh').disabled=false;}
    }
    function openEdit(employee) {
        if(loading || editing || editModal.open)return;
        if(stale) {
            set('dbMessage','Actualiza el Dashboard antes de editar para evitar sobrescribir datos antiguos.');
            return;
        }
        editForm.reset();
        set('dbEditTitle','Editar · '+employee.clave);
        set('dbEditMessage','');
        field('id_empleado').value=employee.id_empleado;
        for(const key of ['clave','nombre','email','fecha_ingreso','fecha_termina','horas_requeridas','institucion','escolaridad','observaciones']){
            field(key).value=employee[key] ?? '';
        }
        for(const [key,source] of [['expediente_entregado','expediente'],['seguro_medico_entregado','seguro'],['carta_escolar_entregada','carta']]){
            field(key).value=String(Number(employee[source])===1?1:0);
        }
        for(const [key,type] of [['expediente_entregado','EXPEDIENTE'],['seguro_medico_entregado','SEGURO_MEDICO'],['carta_escolar_entregada','CARTA_ESCOLAR']]){
            const locked=Number(employee.conteos_documentos?.[type] ?? (employee.archivos?.[type] || []).length)>0;
            const select=field(key);
            if(locked)select.value='1';
            select.options[0].disabled=locked||(!permissions.estado&&select.value==='1');
            select.options[1].disabled=!permissions.estado&&select.value==='0';
            el('db_lock_'+key).hidden=!locked;
        }
        const area=field('id_area');
        area.replaceChildren(new Option('Selecciona un departamento',''));
        areas.forEach(a=>area.add(new Option(a.nombre,a.id_area)));
        area.value=String(employee.id_area ?? '');
        const branch=field('id_sucursal');
        branch.required=employee.id_sucursal!=null;
        branch.replaceChildren(new Option(branch.required?'Selecciona una sucursal':'Sin sucursal',''));
        branches.filter(b=>Number(b.activo)===1||String(b.id_sucursal)===String(employee.id_sucursal))
            .forEach(b=>branch.add(new Option(b.nombre+(Number(b.activo)===1?'':' (inactiva)'),b.id_sucursal)));
        branch.value=String(employee.id_sucursal ?? '');
        el('dbEditSave').disabled=false;
        editModal.showModal();
    }
    function closeEdit(){if(!editing)editModal.close();}
    async function saveEdit(event){
        event.preventDefault();
        if(editing)return;
        set('dbEditMessage','');
        const data=Object.fromEntries(new FormData(editForm));
        if(data.fecha_ingreso && data.fecha_termina && data.fecha_termina<data.fecha_ingreso){
            set('dbEditMessage','La fecha de término no puede ser anterior a la fecha de ingreso.');
            return;
        }
        editing=true;
        el('dbEditSave').disabled=true;
        el('dbEditCancel').disabled=true;
        el('dbEditClose').disabled=true;
        let confirmed=false;
        try{
            const response=await fetch('../../employees/apis/update_employee.php',{
                method:'POST',credentials:'same-origin',
                headers:{Accept:'application/json','Content-Type':'application/json'},
                body:JSON.stringify(data)
            });
            let result;
            try{result=await response.json();}catch(_){throw new Error('El servidor no devolvió JSON. Revisa los datos antes de volver a guardar.');}
            if(!response.ok||result.status!=='success')throw new Error(result.message||'No se pudo actualizar el empleado.');
            confirmed=true;
            editModal.close();
            if(await load()){
                set('dbMessage',result.message+(result.data?.clave_modificada?' Descarga un QR nuevo desde Empleados.':''));
            }else{
                set('dbMessage','Empleado guardado, pero no se pudo actualizar el listado. Presiona Actualizar para consultar los cambios.');
            }
        }catch(error){
            set(confirmed?'dbMessage':'dbEditMessage',error.message||'No se pudo confirmar la actualización.');
        }finally{
            editing=false;
            el('dbEditSave').disabled=false;
            el('dbEditCancel').disabled=false;
            el('dbEditClose').disabled=false;
        }
    }
    const documentsAPI='../../employees/apis/';
    async function documentRequest(file, data=null, query=null){
        const url=documentsAPI+file+(query?'?'+new URLSearchParams(query):'');
        const options={credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}};
        if(data!==null){
            options.method='POST';
            if(data instanceof FormData)options.body=data;
            else {options.headers['Content-Type']='application/json';options.body=JSON.stringify({...data,csrf_token:el('dbDocCsrf').value});}
        }
        const resp=await fetch(url,options);
        let result;
        try{result=await resp.json();}catch{throw new Error('El servidor no devolvió JSON. Revisa el registro PHP.');}
        if(!resp.ok||result.status!=='success')throw new Error(result.message||'No se pudo completar la operación.');
        return result;
    }
    function documentLink(file,mode,label){
        const a=node('a','db-button',label);
        a.href=documentsAPI+'employee_document.php?'+new URLSearchParams({id_empleado:documentEmployee.id_empleado,id_archivo:file.id_archivo,modo:mode});
        if(mode==='ver'){a.target='_blank';a.rel='noopener noreferrer';}
        return a;
    }
    function renderDocuments(){
        const ready=!!documentData;
        const files=ready?documentData.archivos.filter(f=>f.tipo===documentType):[];
        const status=ready&&Number(documentData.estados[documentType])===1?1:0;
        document.querySelectorAll('[data-doc-type]').forEach(b=>{
            b.setAttribute('aria-pressed',String(b.dataset.docType===documentType));b.disabled=documentBusy;
        });
        set('dbDocState',ready?(status?'Entregado':'Pendiente'):'Consultando…');
        set('dbDocStateHelp',!ready?'':files.length?files.length+' archivo(s) registrados':status?'Entrega física, sin archivo digital.':'Todavía no hay archivos.');
        el('dbDocStatusLabel').hidden=!permissions.estado;
        el('dbDocSaveStatus').hidden=!permissions.estado;
        const select=el('dbDocStatus');select.value=String(files.length?1:status);select.options[0].disabled=files.length>0;select.disabled=documentBusy||!ready;
        el('dbDocSaveStatus').disabled=documentBusy||!ready;
        el('dbDocUpload').hidden=!permissions.subir;
        el('dbDocFile').disabled=documentBusy||!ready;
        el('dbDocUploadButton').disabled=documentBusy||!ready;
        el('dbDocClose').disabled=documentBusy;
        const list=el('dbDocFiles');list.replaceChildren();
        if(!ready){list.append(node('p','db-sub','Cargando información…'));return;}
        if(!files.length)list.append(node('p','db-sub','No hay archivos de esta categoría.'));
        for(const f of files){
            const item=node('article','db-document-file');
            const desc=node('div','db-document-file-title');
            desc.append(node('strong','',f.nombre),node('span','db-sub',numbers.format(Number(f.tamano)/1024)+' KB · '+f.creado_en));
            const controls=node('div','db-document-file-actions');
            controls.append(documentLink(f,'ver','Ver'));
            if(permissions.descargar)controls.append(documentLink(f,'descargar','Descargar'));
            if(permissions.eliminar){
                const b=node('button','db-button db-doc-delete','Eliminar');b.type='button';b.disabled=documentBusy;
                b.addEventListener('click',()=>{if(confirm('¿Eliminar el archivo '+f.nombre+'?'))mutateDocument('delete_employee_document.php',{id_empleado:documentEmployee.id_empleado,id_archivo:f.id_archivo});});
                controls.append(b);
            }
            item.append(desc,controls);list.append(item);
        }
    }
    async function reloadDocuments(){
        const result=await documentRequest('get_employee_documents.php',null,{id_empleado:documentEmployee.id_empleado,solo_documentos:'1'});
        if(!Array.isArray(result.data?.archivos)||!result.data?.estados)throw new Error('Respuesta documental incompleta.');
        documentData=result.data;
    }
    async function openDocuments(employee,type){
        if(documentBusy||documentModal.open||editing||loading||!permissions.ver)return;
        documentEmployee=employee;documentType=type;documentData=null;documentBusy=true;
        set('dbDocumentEmployee',employee.nombre+' · '+employee.clave);
        set('dbDocMessage','');el('dbDocFile').value='';
        documentModal.showModal();renderDocuments();
        try{await reloadDocuments();}
        catch(error){set('dbDocMessage',error.message);}
        finally{documentBusy=false;renderDocuments();}
    }
    async function mutateDocument(file,data){
        if(documentBusy||!documentData)return;
        documentBusy=true;set('dbDocMessage','Guardando…');renderDocuments();
        let committed=false;
        try{
            const result=await documentRequest(file,data);committed=true;
            el('dbDocFile').value='';
            await reloadDocuments();
            const refreshed=await load();
            set('dbDocMessage',result.message+(refreshed?'':' Actualiza el Dashboard para ver los cambios.'));
        }catch(error){
            // Ante una respuesta incierta, evitar duplicar cargas o usar estados obsoletos.
            try{await reloadDocuments();}catch(_){documentData=null;}
            await load();
            set('dbDocMessage',(committed?'Cambio guardado. No se pudo confirmar la actualización: ':'')+error.message);
        }finally{documentBusy=false;renderDocuments();}
    }
    document.querySelectorAll('[data-doc-type]').forEach(b=>b.addEventListener('click',()=>{
        if(documentBusy)return;documentType=b.dataset.docType;el('dbDocFile').value='';set('dbDocMessage','');renderDocuments();
    }));
    el('dbDocClose').addEventListener('click',()=>{if(!documentBusy)documentModal.close();});
    documentModal.addEventListener('cancel',e=>{if(documentBusy)e.preventDefault();});
    el('dbDocSaveStatus').addEventListener('click',()=>mutateDocument('set_employee_document_status.php',{id_empleado:documentEmployee.id_empleado,tipo:documentType,entregado:el('dbDocStatus').value}));
    el('dbDocUpload').addEventListener('submit',e=>{
        e.preventDefault();if(documentBusy||!documentData)return;
        const file=el('dbDocFile').files[0];if(!file||file.size===0||file.size>10*1024*1024){set('dbDocMessage','Selecciona un archivo de hasta 10 MB.');return;}
        const data=new FormData();data.append('id_empleado',documentEmployee.id_empleado);data.append('tipo',documentType);data.append('archivo',file);data.append('csrf_token',el('dbDocCsrf').value);
        mutateDocument('upload_employee_document.php',data);
    });

    el('dbEditClose').addEventListener('click',closeEdit);
    el('dbEditCancel').addEventListener('click',closeEdit);
    editModal.addEventListener('cancel',event=>{if(editing)event.preventDefault();});
    editForm.addEventListener('submit',saveEdit);
    function apply(){page=1;render();}
    filters.forEach(id=>el(id).addEventListener(id==='dbSearch'?'input':'change',apply));
    ['dbSize','dbSort'].forEach(id=>el(id).addEventListener('change',apply));
    el('dbReset').addEventListener('click',()=>{filters.forEach(id=>{el(id).value='';});el('dbSort').value='name';apply();});
    el('dbPrev').addEventListener('click',()=>{page--;render();});
    el('dbNext').addEventListener('click',()=>{page++;render();});
    el('dbRefresh').addEventListener('click',load);
    el('dbCloseNotes').addEventListener('click',()=>el('dbNotesModal').close());
    load();
})();
