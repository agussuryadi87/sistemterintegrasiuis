/* Pengiriman siaran lewat gateway: satu pesan per permintaan, diberi jeda, dapat dijeda kapan saja. */
(function () {
  'use strict';
  var form = document.getElementById('formKirim');
  var mulai = document.getElementById('mulaiKirim');
  var jeda = document.getElementById('jedaKirim');
  var log = document.getElementById('logKirim');
  if (!form || !mulai) return;
  var jalan = false, timer = null;

  var tulis = function (teks) {
    var li = document.createElement('li');
    li.textContent = new Date().toLocaleTimeString('id-ID') + ' · ' + teks;
    log.insertBefore(li, log.firstChild);
    while (log.children.length > 30) log.removeChild(log.lastChild);
  };
  var tampil = function (h) {
    ['terkirim', 'gagal', 'dilewati', 'antre'].forEach(function (k) {
      var el = document.querySelector('[data-n="' + k + '"]');
      if (el) el.textContent = h[k];
    });
    var bar = document.querySelectorAll('[data-progres] i'), t = h.total || 1;
    if (bar.length === 3) { bar[0].style.width = (h.terkirim / t * 100) + '%'; bar[1].style.width = (h.gagal / t * 100) + '%'; bar[2].style.width = (h.dilewati / t * 100) + '%'; }
  };
  var henti = function () {
    jalan = false;
    clearTimeout(timer);
    mulai.disabled = false;
    jeda.disabled = true;
  };
  var kirim = function () {
    if (!jalan) return;
    fetch(location.href.split('#')[0], { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
      .then(function (d) {
        tampil(d.hitung);
        tulis(d.pesan);
        if (d.henti || d.hitung.antre === 0) { henti(); mulai.disabled = d.hitung.antre === 0; return; }
        timer = setTimeout(kirim, d.jeda * 1000);
      })
      .catch(function (e) { tulis('Berhenti: ' + e.message + '. Muat ulang halaman lalu mulai lagi.'); henti(); });
  };
  mulai.addEventListener('click', function () {
    jalan = true;
    mulai.disabled = true;
    jeda.disabled = false;
    tulis('Pengiriman dimulai.');
    kirim();
  });
  jeda.addEventListener('click', function () { henti(); tulis('Dijeda.'); });
  window.addEventListener('beforeunload', function (e) { if (jalan) { e.preventDefault(); e.returnValue = ''; } });
})();
