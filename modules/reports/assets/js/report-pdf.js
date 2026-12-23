/* Generador PDF 1.4 local, fuentes estándar y firmas vectoriales reutilizables. */
(function(root,factory){
    const api=factory();
    if(typeof module==='object'&&module.exports)module.exports=api;
    else root.ReportPDF=api;
})(typeof globalThis==='object'?globalThis:this,function(){
    'use strict';
    const W=595.28,H=841.89,M=36,R=27;
    const red=[0.71,0.035,0.145],ink=[0.10,0.10,0.10],muted=[0.39,0.41,0.44],line=[0.86,0.87,0.89];
    const weekdays=['','Lun','Mar','Mié','Jue','Vie','Sáb','Dom'];
    const states={a_tiempo:'A tiempo',retardo:'Retardo',sin_evaluar:'Sin evaluar',sin_salida:'Sin salida',invalido:'Registro inválido',sin_registro:'Sin registro',futuro:'Por transcurrir'};
    const cp1252={'€':128,'‘':145,'’':146,'“':147,'”':148,'•':149,'–':150,'—':151,'…':133,'™':153,'Œ':140,'œ':156,'Š':138,'š':154,'Ÿ':159,'Ž':142,'ž':158};
    const n=x=>Number(x).toFixed(2);
    const color=c=>c.map(n).join(' ');
    function pdfString(value){
        let out='';
        for(const char of String(value??'').replace(/[\r\n\t]/g,' ').normalize('NFC')){
            const code=char.codePointAt(0);
            const b=cp1252[char]??(code>=32&&code<=126||code>=160&&code<=255?code:63);
            if(b===40||b===41||b===92)out+='\\'+String.fromCharCode(b);
            else if(b>=128)out+='\\'+b.toString(8).padStart(3,'0');
            else out+=String.fromCharCode(b);
        }
        return '('+out+')';
    }
    function text(p,x,y,value,size=10,bold=false,c=ink){
        p.push('BT /'+(bold?'F2':'F1')+' '+n(size)+' Tf '+color(c)+' rg 1 0 0 1 '+n(x)+' '+n(H-y)+' Tm '+pdfString(value)+' Tj ET');
    }
    function rect(p,x,y,w,h,c){p.push(color(c)+' rg '+n(x)+' '+n(H-y-h)+' '+n(w)+' '+n(h)+' re f');}
    function rule(p,x,y,w,c=line){p.push(color(c)+' RG 0.5 w '+n(x)+' '+n(H-y)+' m '+n(x+w)+' '+n(H-y)+' l S');}
    function width(value,size){
        return Array.from(String(value)).reduce((s,ch)=>s+(/[ilI1.,:;!| ]/.test(ch)?0.3:/[MW@%]/.test(ch)?0.93:0.65)*size,0);
    }
    function fit(value,max,size){
        let s=String(value??'');
        if(width(s,size)<=max)return s;
        while(s.length&&width(s+'…',size)>max)s=s.slice(0,-1);
        return s+'…';
    }
    function wrap(value,max,size){
        const words=String(value??'').split(/\s+/);let current='',lines=[];
        for(let word of words){
            if(!word)continue;
            if(current&&width(current+' '+word,size)>max){lines.push(current);current='';}
            while(width(word,size)>max){
                let k=1;while(k<word.length&&width(word.slice(0,k+1),size)<=max)k++;
                lines.push(word.slice(0,k));word=word.slice(k);
            }
            current+=(current?' ':'')+word;
        }
        if(current)lines.push(current);
        return lines.length?lines:[''];
    }
    function duration(seconds){
        const s=Math.max(0,Math.floor(Number(seconds)||0));
        return String(Math.floor(s/3600)).padStart(2,'0')+':'+String(Math.floor(s%3600/60)).padStart(2,'0')+':'+String(s%60).padStart(2,'0');
    }
    function date(s){return s?String(s).slice(0,10).split('-').reverse().join('/'):'—';}
    function timeCell(p,x,y,value,day){
        if(!value){text(p,x,y,'—',9,false,muted);return;}
        const [d,t]=String(value).split(' ');
        if(d!==day){text(p,x,y-4,date(d),7,false,muted);text(p,x,y+6,t??'—',9);}
        else text(p,x,y,t??'—',9);
    }
    function flatRows(employee){
        const rows=[];
        for(const d of employee.dias){
            const records=d.registros.length?d.registros:[null];
            records.forEach((r,i)=>rows.push({d,r,first:i===0}));
        }
        return rows;
    }
    function signatureStream(strokes){
        const commands=['0.10 0.10 0.10 RG 0.65 w 1 J 1 j'];
        for(const stroke of strokes||[]){
            if(!Array.isArray(stroke)||stroke.length<2)continue;
            const a=stroke[0];commands.push(n(a[0]*90)+' '+n((1-a[1])*30)+' m');
            for(let i=1;i<stroke.length;i++)commands.push(n(stroke[i][0]*90)+' '+n((1-stroke[i][1])*30)+' l');
            commands.push('S');
        }
        return commands.join('\n')+'\n';
    }
    function makePdf(report){
        const objects=[null];
        const reserve=()=>{objects.push(null);return objects.length-1;};
        const add=s=>{const id=reserve();objects[id]=s;return id;};
        const stream=(data,extra='')=>'<< /Length '+data.length+' '+extra+' >>\nstream\n'+data+'endstream';
        const catalog=reserve(),pagesId=reserve();
        const font=add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        const bold=add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
        const descriptors=[];
        function header(e,p,index){
            rect(p,M,30,W-2*M,4,red);
            text(p,M,54,'BRAVO MONTACARGAS',11,true,red);
            text(p,M,76,'Reporte mensual de asistencia',19,true);
            text(p,M,92,date(report.desde)+' al '+date(report.hasta)+'  |  Corte: '+String(report.corte).slice(0,16),9,false,muted);
            let y=114;
            for(const nameLine of wrap(e.nombre,W-2*M,14)){text(p,M,y,nameLine,14,true);y+=17;}
            for(const metadata of [
                'Clave: '+e.clave+'  |  ID: '+e.id_empleado+'  |  '+(Number(e.activo)===1?'Activo':'Inactivo'),
                'Sucursal: '+(e.sucursal||'Sin sucursal')+'  |  Departamento: '+(e.departamento||'Sin departamento')
            ]){
                for(const l of wrap(metadata,W-2*M,9)){text(p,M,y,l,9,false,muted);y+=12;}
            }
            y+=6;
            const totals=e.totales;
            const metrics=[['1ª quincena · 01–15',totals.primera_quincena],['2ª quincena · 16–fin',totals.segunda_quincena],['Total del mes',totals.mes]];
            const cw=(W-2*M-16)/3;
            metrics.forEach(([label,value],i)=>{
                const x=M+i*(cw+8);
                rect(p,x,y,cw,42,i===2?[0.98,0.91,0.93]:[0.95,0.96,0.97]);
                text(p,x+9,y+13,label,9,true,i===2?red:muted);
                text(p,x+9,y+32,duration(value),17,true,i===2?red:ink);
            });
            y+=58;
            text(p,M,y,'Días con registro: '+totals.dias_con_registro+'  |  Con horas: '+totals.dias_con_horas+'  |  Sin salida: '+totals.entradas_sin_salida+'  |  Inválidos: '+totals.registros_invalidos,8.5,false,muted);
            y+=14;
            if(report.firmas){
                text(p,M,y,e.firma?'Firma registrada reutilizada (no capturada a diario).':'No hay firma registrada compatible para reproducir.',8,false,muted);y+=12;
            }
            if(index>1){text(p,M,y,'Continuación del empleado · Parte '+index,8,true,red);y+=12;}
            return y;
        }
        const widths=[75,84,84,75,87,118],xs=widths.map((_,i)=>M+widths.slice(0,i).reduce((a,b)=>a+b,0));
        function tableHead(p,y){
            rect(p,M,y,W-2*M,20,red);
            ['Fecha / día','Entrada','Salida','Horas del día','Estado','Firma registrada'].forEach((label,i)=>text(p,xs[i]+5,y+13,label,8,true,[1,1,1]));
            return y+20;
        }
        function row(p,item,y,e,index,continuation=false){
            const {d,r,first}=item;
            if(index%2===0)rect(p,M,y,W-2*M,R,[0.97,0.97,0.98]);
            if(first||continuation){text(p,xs[0]+5,y+10,continuation?'Cont.':(weekdays[d.dia_semana]||''),7,false,muted);text(p,xs[0]+5,y+20,date(d.fecha),9,true);}
            else text(p,xs[0]+5,y+16,'Cont.',8,false,muted);
            timeCell(p,xs[1]+5,y+16,r?.entrada,d.fecha);
            timeCell(p,xs[2]+5,y+16,r?.salida,d.fecha);
            text(p,xs[3]+5,y+16,first?(d.registros.length?duration(d.segundos):'—'):'',9,first);
            const state=r?r.estado:d.estado;
            text(p,xs[4]+5,y+16,fit(states[state]||state,77,8),8,false,state==='retardo'||state==='invalido'?red:muted);
            if(first&&d.segundos>0&&report.firmas&&e.firma){
                p.push('q 0.72 0 0 0.72 '+n(xs[5]+5)+' '+n(H-y-24)+' cm /Sig Do Q');
                text(p,xs[5]+72,y+17,'Registrada',7,false,muted);
            }else if(first&&d.segundos>0&&report.firmas){text(p,xs[5]+5,y+16,'Sin firma',8,false,muted);}
            else if(first)text(p,xs[5]+5,y+16,'—',8,false,muted);
            rule(p,M,y+R,W-2*M);
        }
        for(const e of report.empleados){
            const sigId=report.firmas&&e.firma?add(stream(signatureStream(e.firma),'/Type /XObject /Subtype /Form /FormType 1 /BBox [0 0 90 30] /Resources << >>')):null;
            const rows=flatRows(e);
            let i=0,part=0;
            do{
                const p=[];part++;
                let y=tableHead(p,header(e,p,part)+4);
                if(!rows.length){text(p,M+5,y+18,'No hay registros para este empleado en el período seleccionado.',10,false,muted);}
                let pageRows=0;
                // Mantener juntas las filas de una misma fecha cuando caben.
                while(i<rows.length&&y+R<=H-65){
                    if(rows[i].first&&pageRows>0){
                        let end=i+1;while(end<rows.length&&!rows[end].first)end++;
                        if((end-i)*R>H-65-y && (end-i)*R<=14*R)break;
                    }
                    // Si una fecha tiene demasiados registros, repetir la fecha sin duplicar total ni firma.
                    const item=rows[i];
                    row(p,item,y,e,i,pageRows===0&&!item.first);
                    y+=R;i++;pageRows++;
                }
                if(i<rows.length&&pageRows===0)throw new Error('El encabezado excede el espacio de la página.');
                descriptors.push({p,sigId});
            }while(i<rows.length);
        }
        if(!descriptors.length){const p=[];text(p,M,70,'Reporte mensual de asistencia',20,true);text(p,M,100,'No hay empleados para los filtros seleccionados.',11);descriptors.push({p,sigId:null});}
        const pageIds=[];
        descriptors.forEach(({p,sigId},index)=>{
            rule(p,M,H-56,W-2*M);
            text(p,M,H-43,'Horas reales de jornadas cerradas, sin duplicar solapamientos ni descontar descansos.',8,false,muted);
            text(p,M,H-31,'Sin registro no equivale a falta. '+(report.firmas?'Firma reproducida del expediente; no es firma diaria.':''),8,false,muted);
            text(p,M,H-18,'Generado: '+String(report.generado).slice(0,16),7,false,muted);
            text(p,W-M-75,H-18,'Página '+(index+1)+' / '+descriptors.length,8,true);
            const contents=add(stream(p.join('\n')+'\n'));
            const resources='<< /Font << /F1 '+font+' 0 R /F2 '+bold+' 0 R >>'+(sigId?' /XObject << /Sig '+sigId+' 0 R >>':'')+' >>';
            pageIds.push(add('<< /Type /Page /Parent '+pagesId+' 0 R /MediaBox [0 0 '+n(W)+' '+n(H)+'] /Resources '+resources+' /Contents '+contents+' 0 R >>'));
        });
        objects[catalog]='<< /Type /Catalog /Pages '+pagesId+' 0 R >>';
        objects[pagesId]='<< /Type /Pages /Count '+pageIds.length+' /Kids ['+pageIds.map(id=>id+' 0 R').join(' ')+'] >>';
        const info=add('<< /Title '+pdfString('Reporte mensual de asistencia '+report.mes)+' /Creator (Sistema de asistencia) >>');
        let pdf='%PDF-1.4\n',offsets=[0];
        for(let i=1;i<objects.length;i++){offsets[i]=pdf.length;pdf+=i+' 0 obj\n'+objects[i]+'\nendobj\n';}
        const xref=pdf.length;
        pdf+='xref\n0 '+objects.length+'\n0000000000 65535 f \n'+offsets.slice(1).map(o=>String(o).padStart(10,'0')+' 00000 n \n').join('');
        pdf+='trailer\n<< /Size '+objects.length+' /Root '+catalog+' 0 R /Info '+info+' 0 R >>\nstartxref\n'+xref+'\n%%EOF\n';
        return new TextEncoder().encode(pdf);
    }
    return {makePdf,duration,date,states,weekdays};
});
