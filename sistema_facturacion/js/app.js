document.addEventListener('click', function(e){
  var s=document.getElementById('sidebar');
  var t=document.getElementById('menuToggle');
  if(s && s.classList.contains('open') && !s.contains(e.target) && e.target!==t){
    s.classList.remove('open');
  }
});
document.querySelectorAll('.alert').forEach(function(el){
  setTimeout(function(){ el.style.transition='opacity .5s'; el.style.opacity='0'; setTimeout(function(){ el.style.display='none'; },500); },4500);
});

// ============================================================
//  Mascaras automaticas para identidad, telefono y RTN (Honduras)
//  El usuario solo escribe numeros; los guiones se insertan solos.
// ============================================================
function soloDigitos(v) { return (v || '').replace(/\D/g, ''); }

function formatearIdentidad(v) {
  var d = soloDigitos(v).slice(0, 13); // 0000-0000-00000
  if (d.length > 8)  return d.slice(0,4) + '-' + d.slice(4,8) + '-' + d.slice(8);
  if (d.length > 4)  return d.slice(0,4) + '-' + d.slice(4);
  return d;
}
function formatearTelefono(v) {
  var d = soloDigitos(v).slice(0, 8); // 0000-0000
  if (d.length > 4) return d.slice(0,4) + '-' + d.slice(4);
  return d;
}
function formatearRTN(v) {
  var d = soloDigitos(v).slice(0, 14); // 0000-0000-000000
  if (d.length > 8) return d.slice(0,4) + '-' + d.slice(4,8) + '-' + d.slice(8);
  if (d.length > 4) return d.slice(0,4) + '-' + d.slice(4);
  return d;
}

function activarMascaras(root) {
  (root || document).querySelectorAll('.mask-identidad').forEach(function(el){
    if (el.dataset.maskReady) return; el.dataset.maskReady = '1';
    el.setAttribute('inputmode','numeric'); el.setAttribute('maxlength','15');
    el.addEventListener('input', function(){ el.value = formatearIdentidad(el.value); });
  });
  (root || document).querySelectorAll('.mask-telefono').forEach(function(el){
    if (el.dataset.maskReady) return; el.dataset.maskReady = '1';
    el.setAttribute('inputmode','numeric'); el.setAttribute('maxlength','9');
    el.addEventListener('input', function(){ el.value = formatearTelefono(el.value); });
  });
  (root || document).querySelectorAll('.mask-rtn').forEach(function(el){
    if (el.dataset.maskReady) return; el.dataset.maskReady = '1';
    el.setAttribute('inputmode','numeric'); el.setAttribute('maxlength','16');
    el.addEventListener('input', function(){ el.value = formatearRTN(el.value); });
  });
}
activarMascaras(document);

// ============================================================
//  PESTAÑAS — logica unica para todas las paginas (Productos,
//  Reportes, etc.) con indicador deslizante y transicion suave
//  entre paneles. El tab inicial puede forzarse con el atributo
//  data-initial-tab en el contenedor .tabs (ej. al editar una
//  oferta desde otra pantalla).
// ============================================================
function initTabs(root) {
  (root || document).querySelectorAll('.tabs').forEach(function(tabsEl){
    if (tabsEl.dataset.tabsReady) return;
    tabsEl.dataset.tabsReady = '1';

    var links = Array.prototype.slice.call(tabsEl.querySelectorAll('.tab-link'));
    if (!links.length) return;

    var indicator = document.createElement('div');
    indicator.className = 'tab-indicator';
    tabsEl.appendChild(indicator);

    function moverIndicador(tab) {
      if (!tab) return;
      indicator.style.width = tab.offsetWidth + 'px';
      indicator.style.left  = tab.offsetLeft + 'px';
    }

    function activar(tab) {
      links.forEach(function(t){ t.classList.remove('active'); });
      tab.classList.add('active');
      document.querySelectorAll('.tab-panel').forEach(function(p){ p.classList.remove('active'); });
      var panel = document.getElementById(tab.getAttribute('data-tab'));
      if (panel) panel.classList.add('active');
      moverIndicador(tab);
    }

    links.forEach(function(tab){
      tab.addEventListener('click', function(){ activar(tab); });
    });

    var inicial = tabsEl.dataset.initialTab
      ? tabsEl.querySelector('[data-tab="' + tabsEl.dataset.initialTab + '"]')
      : null;
    var actual = inicial || tabsEl.querySelector('.tab-link.active') || links[0];
    if (inicial) activar(inicial); else moverIndicador(actual);

    window.addEventListener('resize', function(){
      moverIndicador(tabsEl.querySelector('.tab-link.active'));
    });
  });
}
initTabs(document);
