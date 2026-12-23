/* Generador PDF 1.4 local, fuentes estándar, soporte de logo JPEG y firmas vectoriales suavizadas. */
(function(root,factory){
    const api=factory();
    if(typeof module==='object'&&module.exports)module.exports=api;
    else root.ReportPDF=api;
})(typeof globalThis==='object'?globalThis:this,function(){
    'use strict';
    const W=595.28,H=841.89,M=36,R=28;
    const red=[0.71,0.035,0.145],ink=[0.10,0.10,0.10],sigInk=[0.08,0.14,0.32],muted=[0.39,0.41,0.44],line=[0.86,0.87,0.89];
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
    function rule(p,x,y,w,c=line,lw=0.5){p.push(color(c)+' RG '+n(lw)+' w '+n(x)+' '+n(H-y)+' m '+n(x+w)+' '+n(H-y)+' l S');}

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

    // --- Utilidades para incrustar Logo JPEG ---
    function parseJpeg(input){
        if(!input)return null;
        let bytes=null;
        if(input instanceof Uint8Array)bytes=input;
        else if(typeof input==='string'&&input.startsWith('data:image/jpeg;base64,')){
            const bin=atob(input.slice(23));
            bytes=new Uint8Array(bin.length);
            for(let i=0;i<bin.length;i++)bytes[i]=bin.charCodeAt(i);
        }
        if(!bytes||bytes.length<4||bytes[0]!==0xFF||bytes[1]!==0xD8)return null;
        let i=2,w=0,h=0;
        while(i<bytes.length){
            if(bytes[i]!==0xFF)break;
            const marker=bytes[i+1];
            if(marker===0xC0||marker===0xC2){
                h=(bytes[i+5]<<8)|bytes[i+6];
                w=(bytes[i+7]<<8)|bytes[i+8];
                break;
            }
            const len=(bytes[i+2]<<8)|bytes[i+3];
            i+=2+len;
        }
        if(!w||!h)return null;
        let latin1='';
        for(let j=0;j<bytes.length;j++)latin1+=String.fromCharCode(bytes[j]);
        return {data:latin1,width:w,height:h};
    }

    // Auxiliar opcional (solo navegador) para convertir la URL del logo a JPEG en base64
    function loadImageAsJpeg(url,bg='#FFFFFF'){
        return new Promise((resolve,reject)=>{
            const img=new Image();
            img.crossOrigin='anonymous';
            img.onload=()=>{
                const c=document.createElement('canvas');
                c.width=img.naturalWidth||img.width;
                c.height=img.naturalHeight||img.height;
                const ctx=c.getContext('2d');
                ctx.fillStyle=bg;
                ctx.fillRect(0,0,c.width,c.height);
                ctx.drawImage(img,0,0);
                resolve(c.toDataURL('image/jpeg',0.92));
            };
            img.onerror=()=>reject(new Error('No se pudo cargar la imagen (verifica CORS o la ruta).'));
            img.src=url;
        });
    }

    // --- Firmas Vectoriales Mejoradas (Auto-escala, centrado y curvas Bézier) ---
    function signatureStream(strokes){
        const bw=96,bh=32,pad=2.5;
        let minX=Infinity,minY=Infinity,maxX=-Infinity,maxY=-Infinity;
        const valid=[];
        for(const s of strokes||[]){
            if(!Array.isArray(s)||!s.length)continue;
            const pts=s.filter(pt=>Array.isArray(pt)&&pt.length>=2&&isFinite(pt[0])&&isFinite(pt[1]));
            if(!pts.length)continue;
            valid.push(pts);
            for(const [x,y] of pts){
                if(x<minX)minX=x;if(x>maxX)maxX=x;
                if(y<minY)minY=y;if(y>maxY)maxY=y;
            }
        }
        if(!valid.length)return '';
        const sw=Math.max(maxX-minX,0.001);
        const sh=Math.max(maxY-minY,0.001);
        const scale=Math.min((bw-pad*2)/sw,(bh-pad*2)/sh);
        const offX=(bw-sw*scale)/2-minX*scale;
        const offY=(bh-sh*scale)/2;
        const tx=x=>x*scale+offX;
        const ty=y=>bh-(y-minY)*scale-offY;

        // Trazado en azul tinta oscuro con puntas y uniones redondeadas
        const commands=[color(sigInk)+' RG 0.85 w 1 J 1 j'];
        for(const pts of valid){
            if(pts.length===1){
                const x=tx(pts[0][0]),y=ty(pts[0][1]);
                commands.push(n(x)+' '+n(y)+' m '+n(x+0.2)+' '+n(y)+' l S');
                continue;
            }
            let x0=tx(pts[0][0]),y0=ty(pts[0][1]);
            commands.push(n(x0)+' '+n(y0)+' m');
            if(pts.length===2){
                commands.push(n(tx(pts[1][0]))+' '+n(ty(pts[1][1]))+' l');
            }else{
                for(let i=1;i<pts.length-1;i++){
                    const cx=tx(pts[i][0]),cy=ty(pts[i][1]);
                    const nx=(cx+tx(pts[i+1][0]))/2,ny=(cy+ty(pts[i+1][1]))/2;
                    // Curva Bézier cúbica equivalente a la cuadrática para un trazo fluido
                    const c1x=x0+(2/3)*(cx-x0),c1y=y0+(2/3)*(cy-y0);
                    const c2x=nx+(2/3)*(cx-nx),c2y=ny+(2/3)*(cy-ny);
                    commands.push(n(c1x)+' '+n(c1y)+' '+n(c2x)+' '+n(c2y)+' '+n(nx)+' '+n(ny)+' c');
                    x0=nx;y0=ny;
                }
                const last=pts[pts.length-1];
                commands.push(n(tx(last[0]))+' '+n(ty(last[1]))+' l');
            }
            commands.push('S');
        }
        return commands.join('\n')+'\n';
    }

    // Emblema vectorial de respaldo en caso de no proporcionar report.logo
    function drawBrandFallback(p,x,y){
        rect(p,x,y,26,26,red);
        text(p,x+3.5,y+18,'BM',12,true,[1,1,1]);
        text(p,x+33,y+12,'BRAVO MONTACARGAS',11,true,red);
        text(p,x+33,y+22,'www.bravomontacargas.com',7.5,false,muted);
    }

    function makePdf(report){
        const objects=[null];
        const reserve=()=>{objects.push(null);return objects.length-1;};
        const add=s=>{const id=reserve();objects[id]=s;return id;};
        const stream=(data,extra='')=>'<< /Length '+data.length+' '+extra+' >>\nstream\n'+data+'endstream';
        const catalog=reserve(),pagesId=reserve();
        const font=add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        const bold=add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');

        const logoObj=parseJpeg(report.logo);
        const logoId=logoObj?add(stream(logoObj.data,'/Type /XObject /Subtype /Image /Width '+logoObj.width+' /Height '+logoObj.height+' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode')):null;

        const descriptors=[];
        function header(e,p,index){
            rect(p,M,28,W-2*M,4,red);
            if(logoId){
                const maxW=145,maxH=34;
                const sc=Math.min(maxW/logoObj.width,maxH/logoObj.height);
                const lw=logoObj.width*sc,lh=logoObj.height*sc;
                p.push('q '+n(lw)+' 0 0 '+n(lh)+' '+n(M)+' '+n(H-40-lh)+' cm /Logo Do Q');
                text(p,W-M-125,52,'www.bravomontacargas.com',8,false,muted);
            }else{
                drawBrandFallback(p,M,40);
            }
            text(p,M,88,'Reporte mensual de asistencia',18,true);
            text(p,M,103,date(report.desde)+' al '+date(report.hasta)+'  |  Corte: '+String(report.corte).slice(0,16),9,false,muted);
            let y=124;
            for(const nameLine of wrap(e.nombre,W-2*M,14)){text(p,M,y,nameLine,14,true);y+=17;}
            for(const metadata of [
                'Clave: '+e.clave+' |  '+(Number(e.activo)===1?'Activo':'Inactivo'),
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
        const widths=[75,82,82,73,85,126],xs=widths.map((_,i)=>M+widths.slice(0,i).reduce((a,b)=>a+b,0));
        function tableHead(p,y){
            rect(p,M,y,W-2*M,20,red);
            ['Fecha / día','Entrada','Salida','Horas del día','Estado','Firma registrada'].forEach((label,i)=>text(p,xs[i]+5,y+13,label,8,true,[1,1,1]));
            return y+20;
        }
        function row(p,item,y,e,index,continuation=false){
            const {d,r,first}=item;
            if(index%2===0)rect(p,M,y,W-2*M,R,[0.97,0.97,0.98]);
            if(first||continuation){text(p,xs[0]+5,y+10,continuation?'Cont.':(weekdays[d.dia_semana]||''),7,false,muted);text(p,xs[0]+5,y+21,date(d.fecha),9,true);}
            else text(p,xs[0]+5,y+16,'Cont.',8,false,muted);
            timeCell(p,xs[1]+5,y+16,r?.entrada,d.fecha);
            timeCell(p,xs[2]+5,y+16,r?.salida,d.fecha);
            text(p,xs[3]+5,y+16,first?(d.registros.length?duration(d.segundos):'—'):'',9,first);
            const state=r?r.estado:d.estado;
            text(p,xs[4]+5,y+16,fit(states[state]||state,75,8),8,false,state==='retardo'||state==='invalido'?red:muted);
            if(first&&d.segundos>0&&report.firmas&&e.firma){
                p.push('q 0.72 0 0 0.72 '+n(xs[5]+5)+' '+n(H-y-24.5)+' cm /Sig Do Q');
                rule(p,xs[5]+5,y+24,69,line,0.4);
                text(p,xs[5]+78,y+17,7,false,muted);
            }else if(first&&d.segundos>0&&report.firmas){text(p,xs[5]+5,y+16,'Sin firma',8,false,muted);}
            else if(first)text(p,xs[5]+5,y+16,'—',8,false,muted);
            rule(p,M,y+R,W-2*M);
        }
        for(const e of report.empleados){
            const sigData=report.firmas&&e.firma?signatureStream(e.firma):'';
            const sigId=sigData?add(stream(sigData,'/Type /XObject /Subtype /Form /FormType 1 /BBox [0 0 96 32] /Resources << >>')):null;
            const rows=flatRows(e);
            let i=0,part=0;
            do{
                const p=[];part++;
                let y=tableHead(p,header(e,p,part)+4);
                if(!rows.length){text(p,M+5,y+18,'No hay registros para este empleado en el período seleccionado.',10,false,muted);}
                let pageRows=0;
                while(i<rows.length&&y+R<=H-65){
                    if(rows[i].first&&pageRows>0){
                        let end=i+1;while(end<rows.length&&!rows[end].first)end++;
                        if((end-i)*R>H-65-y && (end-i)*R<=14*R)break;
                    }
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
            const xobjs=[];
            if(logoId)xobjs.push('/Logo '+logoId+' 0 R');
            if(sigId)xobjs.push('/Sig '+sigId+' 0 R');
            const resources='<< /Font << /F1 '+font+' 0 R /F2 '+bold+' 0 R >>'+(xobjs.length?' /XObject << '+xobjs.join(' ')+' >>':'')+' >>';
            pageIds.push(add('<< /Type /Page /Parent '+pagesId+' 0 R /MediaBox [0 0 '+n(W)+' '+n(H)+'] /Resources '+resources+' /Contents '+contents+' 0 R >>'));
        });
        objects[catalog]='<< /Type /Catalog /Pages '+pagesId+' 0 R >>';
        objects[pagesId]='<< /Type /Pages /Count '+pageIds.length+' /Kids ['+pageIds.map(id=>id+' 0 R').join(' ')+'] >>';
        const info=add('<< /Title '+pdfString('Reporte mensual de asistencia '+report.mes)+' /Creator (Bravo Montacargas - Sistema de asistencia) >>');
        let pdf='%PDF-1.4\n',offsets=[0];
        for(let i=1;i<objects.length;i++){offsets[i]=pdf.length;pdf+=i+' 0 obj\n'+objects[i]+'\nendobj\n';}
        const xref=pdf.length;
        pdf+='xref\n0 '+objects.length+'\n0000000000 65535 f \n'+offsets.slice(1).map(o=>String(o).padStart(10,'0')+' 00000 n \n').join('');
        pdf+='trailer\n<< /Size '+objects.length+' /Root '+catalog+' 0 R /Info '+info+' 0 R >>\nstartxref\n'+xref+'\n%%EOF\n';

        // Codificación binaria segura para conservar los bytes crudos del logo JPEG
        const out=new Uint8Array(pdf.length);
        for(let i=0;i<pdf.length;i++)out[i]=pdf.charCodeAt(i)&0xFF;
        return out;
    }
    return {makePdf,loadImageAsJpeg,duration,date,states,weekdays};
});
