(() => {
'use strict';
const d=document.getElementById('tm-usuario-dialog'), f=document.getElementById('tm-usuario-form'); if(!d||!f)return;
const error=document.getElementById('tm-usuario-error'), save=document.getElementById('tm-usuario-guardar'), cancel=document.getElementById('tm-usuario-cancelar'), roles=f.elements.id_rol;
let busy=false;
function open(u){ f.reset(); error.textContent=''; roles.querySelectorAll('[data-temporal]').forEach(o=>o.remove()); const edit=!!u; document.getElementById('tm-usuario-titulo').textContent=edit?'Editar usuario':'Nuevo usuario'; f.elements.id.value=edit?u.id:0; for(const k of ['nombre','usuario','correo']) f.elements[k].value=edit?(u[k]||''):'';
if(edit){if(!Array.from(roles.options).some(o=>o.value===String(u.id_rol))){const o=new Option(u.rol,u.id_rol);o.dataset.temporal='1';roles.add(o);}roles.value=String(u.id_rol);}
for(const k of ['contrasena','confirmar']){f.elements[k].disabled=edit;f.elements[k].required=!edit;} document.getElementById('tm-claves').hidden=edit; d.showModal(); f.elements.nombre.focus();}
document.getElementById('tm-nuevo')?.addEventListener('click',()=>open(null)); document.querySelectorAll('.tm-editar').forEach(b=>b.addEventListener('click',()=>open(JSON.parse(b.dataset.usuario)))); cancel.addEventListener('click',()=>{if(!busy)d.close();}); d.addEventListener('cancel',e=>{if(busy)e.preventDefault();}); d.addEventListener('close',()=>f.reset());
f.addEventListener('submit',async e=>{e.preventDefault();if(busy)return;busy=true;save.disabled=cancel.disabled=true;error.textContent='';try{const r=await fetch(f.action,{method:'POST',body:new FormData(f),credentials:'same-origin',headers:{Accept:'application/json'}});const data=await r.json();if(!r.ok||!data.success)throw new Error(data.message||'No se pudo guardar.'); d.close();if(window.Swal)await Swal.fire({icon:'success',title:'Usuario guardado',confirmButtonText:'Aceptar'});else alert('Usuario guardado correctamente.');location.reload();}catch(e){error.textContent=e instanceof SyntaxError?'Respuesta inesperada del servidor. Revisa la sesión o los registros.':e.message;}finally{busy=false;save.disabled=cancel.disabled=false;}});
})();
