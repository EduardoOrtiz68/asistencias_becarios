(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    const API = '../apis/';
    let model = {usuarios: [], roles: [], permisos: [], auditoria: []}, editingUser = null, editingRole = null, busy = false, loaded = false;
    const userForm = $('userForm'),roleForm = $('roleForm');
    const setMessage = (id,msg) => { $(id).textContent = msg; };
    const make = (tag,txt,cls) => { const n=document.createElement(tag);if(txt!==undefined)n.textContent=txt;if(cls)n.className=cls;return n; };
    const button = (label,fn) => {const b=make('button',label,'acl-btn');b.type='button';b.addEventListener('click',fn);return b;};
    const td = (row,txt) => {const n=row.insertCell();if(txt!==undefined)n.textContent=txt;return n;};
    const isRoot = u => Number(u.es_superadmin)===1;
    const findRole = id => model.roles.find(r=>String(r.id_rol)===String(id));
    async function request(file,data) {
        const res=await fetch(API+file,{credentials:'same-origin',cache:'no-store',...(data?{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...data,csrf_token:$('aclCsrf').value})}:{})});
        const text=await res.text();let response;
        try{response=JSON.parse(text);}catch{throw new Error('El servidor no devolvió JSON. Revisa el log de PHP.');}
        if(!res.ok||response.status!=='success')throw new Error(response.message||'No se pudo completar la operación.');
        return response;
    }
    function empty(table,columns,msg){
        const c=td(table.insertRow(),msg);c.colSpan=columns;c.className='acl-empty';
    }
    function renderUsers(){
        const table=$('usersTable');table.replaceChildren();
        const query=$('searchUsers').value.trim().toLowerCase(), status=$('filterStatus').value;
        const list=model.usuarios.filter(u=>u.nombre_usuario.toLowerCase().includes(query)&&(status==='all'||String(u.activo)===status));
        for(const u of list){
            const row=table.insertRow();
            td(row,u.nombre_usuario);
            td(row,isRoot(u)?'Superadministrador':findRole(u.id_rol)?.nombre||'Sin rol');
            td(row).append(make('span',Number(u.activo)===1?'Activo':'Inactivo','acl-pill '+(Number(u.activo)===1?'active':'inactive')));
            td(row,isRoot(u)?'Acceso completo':String(Object.keys(u.excepciones||{}).length));
            const actions=td(row);
            if(isRoot(u))actions.append(make('span','Cuenta protegida','acl-help'));
            else {
                actions.className='acl-actions';
                actions.append(button('Editar',()=>openUser(u)),button(Number(u.activo)===1?'Desactivar':'Activar',()=>toggleStatus(u)));
            }
        }
        if(!list.length)empty(table,5,'No se encontraron usuarios.');
    }
    async function toggleStatus(u){
        if(busy||!loaded)return;
        const active=Number(u.activo)===1?0:1;
        if(!window.confirm((active?'¿Activar':'¿Desactivar')+' a '+u.nombre_usuario+'?'))return;
        busy=true;
        try{
            const response=await request('set_user_status.php',{user_id:u.user_id,activo:active});
            if(await load())setMessage('pageMessage',response.message);
        }catch(e){setMessage('pageMessage',e.message);}
        finally{busy=false;}
    }
    function renderRoles(){
        const list=$('rolesList');list.replaceChildren();
        for(const r of model.roles){
            const card=make('article',undefined,'acl-role');
            const heading=make('h3',r.nombre);
            card.append(heading,make('p',r.descripcion||'Sin descripción'),make('p',r.permisos.length+' permisos · '+model.usuarios.filter(u=>String(u.id_rol)===String(r.id_rol)&&!isRoot(u)).length+' usuarios','acl-help'),button('Editar permisos',()=>openRole(r)));
            list.append(card);
        }
        if(!model.roles.length)list.append(make('p','No hay roles registrados.'));
    }
    function renderAudit(){
        const table=$('auditTable');table.replaceChildren();
        for(const a of model.auditoria){
            const row=table.insertRow();
            td(row,a.creado_en);td(row,a.actor_nombre);td(row,a.accion.replaceAll('_',' '));td(row,a.objetivo);
            td(row).append(button('Ver cambios',()=>{$('auditDetail').textContent=JSON.stringify(a.detalle,null,2);$('auditDialog').showModal();}));
        }
        if(!model.auditoria.length)empty(table,5,'Todavía no hay modificaciones.');
    }
    function render(){
        $('totalUsers').textContent=model.usuarios.length;
        $('activeUsers').textContent=model.usuarios.filter(u=>Number(u.activo)===1).length;
        $('inactiveUsers').textContent=model.usuarios.filter(u=>Number(u.activo)!==1).length;
        $('totalRoles').textContent=model.roles.length;
        renderUsers();renderRoles();renderAudit();
    }
    async function load(){
        setMessage('pageMessage','Cargando información…');
        try{const result=await request('get_users.php');model=result.data;loaded=true;render();setMessage('pageMessage','');return true;}
        catch(e){loaded=false;setMessage('pageMessage',e.message);return false;}
    }
    function groups(container,create){
        container.replaceChildren();
        const sections=new Map();
        for(const p of model.permisos){
            if(Number(p.reservado)===1)continue;
            if(!sections.has(p.grupo)){
                const section=make('fieldset',undefined,'acl-permission-group');section.append(make('legend',p.grupo));sections.set(p.grupo,section);container.append(section);
            }
            sections.get(p.grupo).append(create(p));
        }
    }
    function updateInheritance(){
        const inherited=new Set(findRole($('userRole').value)?.permisos||[]);
        $('userPermissions').querySelectorAll('select[data-code]').forEach(s=>{
            s.options[0].textContent='Heredar ('+(inherited.has(s.dataset.code)?'permitido':'denegado')+')';
            const effective=s.value==='inherit'?inherited.has(s.dataset.code):s.value==='1';
            s.closest('label').dataset.effective=effective?'1':'0';
        });
    }
    function openUser(u=null){
        if(busy||!loaded||!model.roles.length)return;
        editingUser=u;userForm.reset();setMessage('userMessage','');
        $('userTitle').textContent=u?'Editar usuario':'Nuevo usuario';
        userForm.elements.nombre_usuario.value=u?.nombre_usuario||'';
        userForm.elements.password.required=!u;
        userForm.elements.activo.value=String(u?.activo??1);
        $('userRole').replaceChildren(new Option('Selecciona un rol',''));
        model.roles.forEach(r=>$('userRole').add(new Option(r.nombre,r.id_rol)));
        $('userRole').value=String(u?.id_rol??'');
        groups($('userPermissions'),p=>{
            const label=make('label',undefined,'acl-permission-row');
            const select=make('select');select.dataset.code=p.codigo;select.setAttribute('aria-label',p.nombre);
            select.add(new Option('Heredar','inherit'));select.add(new Option('Permitir','1'));select.add(new Option('Denegar','0'));
            select.value=Object.hasOwn(u?.excepciones||{},p.codigo)?String(u.excepciones[p.codigo]):'inherit';
            select.addEventListener('change',updateInheritance);
            label.append(make('span',p.nombre),select);return label;
        });
        updateInheritance();$('userDialog').showModal();
    }
    function openRole(r=null){
        if(busy||!loaded)return;
        editingRole=r;roleForm.reset();setMessage('roleMessage','');
        $('roleTitle').textContent=r?'Editar rol':'Nuevo rol';
        roleForm.elements.nombre.value=r?.nombre||'';
        roleForm.elements.descripcion.value=r?.descripcion||'';
        const checked=new Set(r?.permisos||[]);
        groups($('rolePermissions'),p=>{
            const label=make('label',undefined,'acl-check');const input=make('input');input.type='checkbox';input.value=p.codigo;input.checked=checked.has(p.codigo);label.append(input,make('span',p.nombre));return label;
        });
        $('roleDialog').showModal();
    }
    async function save(form,modal,msg,file,data){
        if(busy)return;
        busy=true;const submit=form.querySelector('[type=submit]');submit.disabled=true;setMessage(msg,'');
        try{
            const response=await request(file,data);modal.close();if(await load())setMessage('pageMessage',response.message);
        }catch(e){setMessage(msg,e.message);}
        finally{busy=false;submit.disabled=false;form.elements.password&&(form.elements.password.value='');}
    }
    userForm.addEventListener('submit',e=>{
        e.preventDefault();
        const exceptions={};
        $('userPermissions').querySelectorAll('select[data-code]').forEach(s=>{if(s.value!=='inherit')exceptions[s.dataset.code]=Number(s.value);});
        save(userForm,$('userDialog'),'userMessage','save_user.php',{user_id:editingUser?.user_id??null,nombre_usuario:userForm.elements.nombre_usuario.value,password:userForm.elements.password.value,id_rol:$('userRole').value,activo:userForm.elements.activo.value,excepciones:exceptions});
    });
    roleForm.addEventListener('submit',e=>{
        e.preventDefault();const permissions=Array.from($('rolePermissions').querySelectorAll('input:checked'),e=>e.value);
        save(roleForm,$('roleDialog'),'roleMessage','save_role.php',{id_rol:editingRole?.id_rol??null,nombre:roleForm.elements.nombre.value,descripcion:roleForm.elements.descripcion.value,permisos:permissions});
    });
    $('newUser').addEventListener('click',()=>openUser());
    $('newRole').addEventListener('click',()=>openRole());
    $('userRole').addEventListener('change',updateInheritance);
    $('searchUsers').addEventListener('input',renderUsers);
    $('filterStatus').addEventListener('change',renderUsers);
    document.querySelectorAll('[data-tab]').forEach(b=>b.addEventListener('click',()=>{
        document.querySelectorAll('[data-tab]').forEach(item=>{const selected=item===b;item.setAttribute('aria-pressed',String(selected));$('panel-'+item.dataset.tab).hidden=!selected;});
    }));
    document.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',()=>{if(!busy)$(b.dataset.close).close();}));
    document.querySelectorAll('.acl-dialog').forEach(d=>d.addEventListener('cancel',e=>{if(busy)e.preventDefault();}));
    load();
})();
