(() => {
  'use strict';
  const form = document.getElementById('as-form');
  if (!form) return;
  const save = document.getElementById('as-save');
  const error = document.getElementById('as-error');
  let busy = false;
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (busy || !form.reportValidity()) return;
    busy = true; save.disabled = true; error.textContent = '';
    try {
      const fields = new FormData(form);
      const ok = window.Swal ? (await Swal.fire({title:'¿Asignar esta refacción?',text:'Comprueba la orden, cantidad y precio. La asignación se conservará en el historial.',icon:'question',showCancelButton:true,confirmButtonText:'Asignar',cancelButtonText:'Cancelar'})).isConfirmed : window.confirm('¿Asignar esta refacción a la orden seleccionada?');
      if (!ok) return;
      const res = await fetch(form.action,{method:'POST',body:fields,credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.message || 'No se pudo asignar la refacción.');
      if (window.Swal) await Swal.fire({icon:'success',title:'Refacción asignada',confirmButtonText:'Aceptar'});
      window.location.assign(form.dataset.regreso);
    } catch(e) {error.textContent = e.message || 'No se pudo confirmar la asignación. Revisa el historial o reintenta este mismo formulario.';}
    finally {busy = false; save.disabled = false;}
  });
})();
