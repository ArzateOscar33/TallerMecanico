(() => {
  'use strict';
  const pwd = document.getElementById('contrasena');
  const toggle = document.getElementById('tm-toggle');
  const button = document.getElementById('tm-preview-button');
  if (!pwd || !toggle || !button) return;
  const motion = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  toggle.addEventListener('click', () => {
    const visible = pwd.type === 'password';
    pwd.type = visible ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', String(visible));
    toggle.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
    toggle.querySelector('i').className = visible ? 'bi bi-eye-slash' : 'bi bi-eye';
    if (motion && window.anime) window.anime({targets: toggle.querySelector('i'), scale:[0.85,1], duration:180, easing:'easeOutQuad'});
  });
  const form = document.getElementById('tm-login-form');
  form.addEventListener('submit', async (event) => {
    event.preventDefault(); if (button.disabled) return;
    button.disabled = true;
    const error = document.getElementById('tm-login-error'); error.hidden = true;
    try {
      const response = await fetch(form.action, {method:'POST', body:new FormData(form), credentials:'same-origin', headers:{Accept:'application/json'}});
      const type = response.headers.get('content-type') || '';
      if (!type.toLowerCase().includes('application/json')) {
        throw new Error(`Respuesta inesperada del servidor (HTTP ${response.status}). Revisa el registro de PHP.`);
      }
      let result;
      try { result = await response.json(); }
      catch (_) { throw new Error(`Respuesta JSON inválida (HTTP ${response.status}). Revisa el registro de PHP.`); }
      if (response.ok && result.success) { window.location.assign(result.redirect); return; }
      throw new Error(result.message || 'No fue posible iniciar sesión.');
    } catch (e) {
      pwd.value = ''; error.textContent = e.message; error.hidden = false;
      if (window.Swal) window.Swal.fire({icon:'error',title:'Acceso no disponible',text:e.message});
    } finally { button.disabled = false; }
  });
  if (motion && window.gsap) window.gsap.from('.tm-login-panel', {opacity:0,y:12,duration:.45,clearProps:'all'});
})();
