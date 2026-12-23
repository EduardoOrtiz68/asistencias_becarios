(()=>{
    'use strict';
    const el=id=>document.getElementById(id);
    const set=(id,text)=>{el(id).textContent=text;};
    const node=(tag,css,text)=>{const n=document.createElement(tag);if(css)n.className=css;if(text!==undefined)n.textContent=text;return n;};
    const norm=s=>String(s??'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();
    let catalog=[],ready=false,busy=false,report=null,revision=0;
    function message(text,error=false){set('reportMessage',text);el('reportMessage').classList.toggle('rp-error',error);}
    async function get(name,params={}){
        const url=new URL('../apis/'+name+'.php',location.href);
        Object.entries(params).forEach(([k,v])=>url.searchParams.set(k,String(v)));
        const res=await fetch(url,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
        let result;
        try{result=await res.json();}catch(_){throw new Error('El servidor no devolvió JSON. Revisa la sesión y los errores PHP.');}
        if(!res.ok||result.status!=='success')throw new Error(result.message||'No se pudo cargar el reporte.');
        return result.data;
    }
    function invalidate(){
        revision++;report=null;el('reportDownload').disabled=true;el('reportResult').hidden=true;
        if(!busy)message('');
    }
    function options(){
        const select=el('reportEmployee'),current=select.value,q=norm(el('reportSearch').value);
        select.replaceChildren(new Option('Selecciona un empleado',''));
        for(const e of catalog.filter(e=>[e.clave,e.nombre,e.id_empleado,e.sucursal].some(v=>norm(v).includes(q)))){
            select.add(new Option(e.clave+' · '+e.nombre+(Number(e.activo)!==1?' (Inactivo)':''),e.id_empleado));
        }
        if([...select.options].some(o=>o.value===current))select.value=current;
    }
    function syncScope(){
        const individual=el('reportScope').value==='empleado';
        el('reportEmployeeGroup').hidden=!individual;el('reportEmployee').disabled=!individual;el('reportEmployee').required=individual;
        el('reportBranchGroup').hidden=individual;el('reportBranch').disabled=individual;
        invalidate();
    }
    async function init(){
        message('Cargando empleados…');
        try{
            const data=await get('get_employees');
            catalog=data.empleados;
            data.sucursales.forEach(s=>el('reportBranch').add(new Option(s.nombre,s.id_sucursal)));
            el('reportMonth').max=data.mes;
            options();ready=true;el('reportGenerate').disabled=false;message('');
        }catch(error){message(error.message,true);}
    }
    function td(row,value){
        const cell=row.insertCell();
        if(value instanceof Node)cell.append(value);else cell.textContent=value??'—';
        return cell;
    }
    function signature(strokes){
        const canvas=node('canvas','rp-signature');canvas.width=306;canvas.height=102;
        canvas.setAttribute('aria-label','Reproducción de la firma registrada');
        const ctx=canvas.getContext('2d');
        if(ctx){
            ctx.strokeStyle='#171717';ctx.lineWidth=2;ctx.lineCap='round';ctx.lineJoin='round';
            for(const s of strokes){
                if(s.length<2)continue;
                ctx.beginPath();ctx.moveTo(s[0][0]*canvas.width,s[0][1]*canvas.height);
                for(let i=1;i<s.length;i++)ctx.lineTo(s[i][0]*canvas.width,s[i][1]*canvas.height);
                ctx.stroke();
            }
        }
        const wrapper=node('div','');wrapper.append(canvas,node('small','','Registrada (reutilizada)'));return wrapper;
    }
    function timeCell(value,day){
        if(!value)return '—';
        const [date,time]=value.split(' ');
        const box=node('div','',time??'—');
        if(date!==day)box.append(node('small','',ReportPDF.date(date)));
        return box;
    }
    function statusCell(state){
        return node('span','rp-badge '+(state==='a_tiempo'?'rp-s-ok':state==='retardo'||state==='invalido'?'rp-s-late':state==='sin_salida'?'rp-s-open':''),ReportPDF.states[state]||state);
    }
    function renderEmployee(e,index,includeSignature){
        const details=node('details','rp-card rp-employee');details.open=index===0;
        const summary=node('summary','');
        const identity=node('div','');
        identity.append(node('span','rp-employee-key',e.clave),node('h3','',e.nombre),node('small','',(e.sucursal||'Sin sucursal')+' · '+(e.departamento||'Sin departamento')+(Number(e.activo)!==1?' · Inactivo':'')));
        const totals=node('div','rp-employee-summary');
        for(const [key,label] of [['primera_quincena','1ª quincena'],['segunda_quincena','2ª quincena'],['mes','Total mensual']]){
            const box=node('div','');box.append(node('small','',label),node('strong','',ReportPDF.duration(e.totales[key])));totals.append(box);
        }
        summary.append(identity,totals);details.append(summary);
        details.append(node('div','rp-employee-info','Días con registro: '+e.totales.dias_con_registro+' · Con horas: '+e.totales.dias_con_horas+' · Entradas sin salida: '+e.totales.entradas_sin_salida+' · Registros inválidos: '+e.totales.registros_invalidos));
        const wrap=node('div','rp-table-scroll');wrap.tabIndex=0;
        const table=node('table','rp-table');const head=table.createTHead().insertRow();
        for(const label of ['Fecha','Entrada','Salida','Horas del día','Estado','Firma registrada']){const th=node('th','',label);th.scope='col';head.append(th);}
        const body=table.createTBody();
        for(const d of e.dias){
            const records=d.registros.length?d.registros:[null];
            records.forEach((r,i)=>{
                const row=body.insertRow();
                td(row,i===0?ReportPDF.weekdays[d.dia_semana]+' '+ReportPDF.date(d.fecha):'Continuación');
                td(row,timeCell(r?.entrada,d.fecha));td(row,timeCell(r?.salida,d.fecha));
                td(row,i===0&&d.registros.length?ReportPDF.duration(d.segundos):'—');
                td(row,statusCell(r?r.estado:d.estado));
                td(row,i===0&&d.segundos>0&&includeSignature?(e.firma?signature(e.firma):'Sin firma'):'—');
            });
        }
        if(!e.dias.length){const cell=body.insertRow().insertCell();cell.colSpan=6;cell.className='rp-empty';cell.textContent='No hay registros en este mes.';}
        wrap.append(table);details.append(wrap);return details;
    }
    function render(result){
        set('reportPeriod','Reporte · '+result.mes);
        set('reportCutoff','Período: '+ReportPDF.date(result.desde)+' – '+ReportPDF.date(result.hasta)+' · Corte: '+result.corte+' ('+result.zona_horaria+')');
        set('reportCount',result.empleados.length+' empleados');
        set('reportQ1',ReportPDF.duration(result.totales.primera_quincena));
        set('reportQ2',ReportPDF.duration(result.totales.segunda_quincena));
        set('reportTotal',ReportPDF.duration(result.totales.mes));
        const container=el('reportEmployees');container.replaceChildren();
        if(!result.empleados.length)container.append(node('p','rp-card rp-empty','No hay empleados para los filtros seleccionados.'));
        else result.empleados.forEach((e,i)=>container.append(renderEmployee(e,i,result.firmas)));
        el('reportResult').hidden=false;
    }
    el('reportForm').addEventListener('submit',async event=>{
        event.preventDefault();if(!ready||busy)return;
        const scope=el('reportScope').value;
        if(scope==='empleado'&&!el('reportEmployee').value){message('Selecciona un empleado.',true);return;}
        invalidate();const version=revision;busy=true;
        el('reportGenerate').disabled=true;message('Generando reporte…');
        try{
            const params={mes:el('reportMonth').value,alcance:scope,firmas:el('reportSignatures').checked?'1':'0',sin_registro:el('reportEmpty').checked?'1':'0'};
            if(scope==='empleado')params.id_empleado=el('reportEmployee').value;
            else if(el('reportBranch').value)params.id_sucursal=el('reportBranch').value;
            const result=await get('get_report',params);
            if(revision!==version)return;
            if(!Array.isArray(result.empleados)||!result.totales)throw new Error('Respuesta de reporte incompleta.');
            report=result;render(report);el('reportDownload').disabled=false;message('Reporte listo para descargar.');
        }catch(error){if(revision===version)message(error.message,true);}
        finally{busy=false;el('reportGenerate').disabled=!ready;if(revision!==version)message('Filtros modificados. Genera de nuevo el reporte.');}
    });
    el('reportDownload').addEventListener('click',()=>{
        if(!report)return;
        try{
            const bytes=ReportPDF.makePdf(report);
            const blob=new Blob([bytes],{type:'application/pdf'});
            const url=URL.createObjectURL(blob);
            const a=node('a','');
            const employee=report.alcance==='empleado'?String(report.empleados[0]?.clave??'empleado').replace(/[^a-zA-Z0-9_-]/g,'_'):'global';
            a.href=url;a.download='asistencia_'+employee+'_'+report.mes+'.pdf';document.body.append(a);a.click();a.remove();
            setTimeout(()=>URL.revokeObjectURL(url),30000);
            message('PDF preparado para descargar.');
        }catch(error){message('No se pudo crear el PDF: '+error.message,true);}
    });
    el('reportScope').addEventListener('change',syncScope);
    el('reportSearch').addEventListener('input',()=>{const previous=el('reportEmployee').value;options();if(previous!==el('reportEmployee').value)invalidate();});
    ['reportMonth','reportBranch','reportEmployee','reportEmpty','reportSignatures'].forEach(id=>el(id).addEventListener('change',invalidate));
    init();
})();
