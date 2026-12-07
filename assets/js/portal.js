/* Perilaku kecil portal (tanpa pustaka). */
(function () {
  'use strict';

  // Tampilkan / sembunyikan kata sandi
  document.querySelectorAll('[data-lihat]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.getElementById(btn.getAttribute('data-lihat'));
      if (!input) return;
      var tampil = input.type === 'password';
      input.type = tampil ? 'text' : 'password';
      btn.textContent = tampil ? 'Sembunyi' : 'Lihat';
    });
  });

  // Konfirmasi sebelum aksi penting: <form data-konfirmasi="Pesan?">
  document.querySelectorAll('form[data-konfirmasi]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!window.confirm(f.getAttribute('data-konfirmasi'))) ev.preventDefault();
    });
  });

  // Kirim formulir saat pilihan berubah: <select data-kirim-otomatis>
  document.querySelectorAll('[data-kirim-otomatis]').forEach(function (el) {
    el.addEventListener('change', function () { if (el.form) el.form.submit(); });
  });

  // Saring baris tabel di sisi klien: <input data-saring="#idTabel">
  document.querySelectorAll('[data-saring]').forEach(function (input) {
    var tabel = document.querySelector(input.getAttribute('data-saring'));
    if (!tabel) return;
    input.addEventListener('input', function () {
      var kata = input.value.toLowerCase();
      tabel.querySelectorAll('tbody tr, li[data-cari]').forEach(function (tr) {
        tr.style.display = tr.textContent.toLowerCase().indexOf(kata) === -1 ? 'none' : '';
      });
    });
  });
})();

/* Centang semua: <input type="checkbox" data-pilih-semua=".selektor"> */
(function () {
  'use strict';
  document.querySelectorAll('[data-pilih-semua]').forEach(function (induk) {
    induk.addEventListener('change', function () {
      document.querySelectorAll(induk.getAttribute('data-pilih-semua')).forEach(function (c) { c.checked = induk.checked; });
    });
  });
})();

/* Jam digital banner sapaan + pencarian menu samping */
(function () {
  'use strict';
  var wkt = document.querySelector('[data-jam-wkt]'), dtk = document.querySelector('[data-jam-dtk]');
  if (wkt && dtk) {
    var dua = function (n) { return (n < 10 ? '0' : '') + n; };
    var tik = function () { var d = new Date(); wkt.textContent = dua(d.getHours()) + ':' + dua(d.getMinutes()); dtk.textContent = dua(d.getSeconds()); };
    tik(); setInterval(tik, 1000);
  }
  document.querySelectorAll('[data-saring-menu]').forEach(function (input) {
    var nav = document.querySelector(input.getAttribute('data-saring-menu'));
    if (!nav) return;
    input.addEventListener('input', function () {
      var kata = input.value.toLowerCase().trim();
      nav.querySelectorAll('[data-cari]').forEach(function (a) { a.style.display = a.getAttribute('data-cari').indexOf(kata) === -1 ? 'none' : ''; });
      nav.querySelectorAll('.grup-p').forEach(function (g) {
        var n = g.nextElementSibling, ada = false;
        while (n && !n.classList.contains('grup-p')) { if (n.style.display !== 'none') ada = true; n = n.nextElementSibling; }
        g.style.display = ada || !kata ? '' : 'none';
      });
    });
  });
})();

/* Kolom "No" di semua tabel: isi dipusatkan (14 Nov 2026) */
(function () {
  function pusatkanNo() {
    document.querySelectorAll('table').forEach(function (t) {
      var th = null;
      t.querySelectorAll('thead th').forEach(function (h) {
        if (!th && /^no\.?$/i.test(h.textContent.trim())) th = h;
      });
      if (!th) return;
      var idx = Array.prototype.indexOf.call(th.parentNode.children, th);
      var kolomAwal = 0;
      for (var i = 0; i < idx; i++) kolomAwal += th.parentNode.children[i].colSpan || 1;
      th.style.textAlign = 'center';
      t.querySelectorAll('tbody tr').forEach(function (tr) {
        if (tr.children.length < 2) return;
        var c = tr.children[idx];
        if (c && c.tagName === 'TD' && c.colSpan === 1 && !c.querySelector('input,select,textarea')) {
          c.style.textAlign = 'center';
        }
      });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', pusatkanNo); else pusatkanNo();
})();

/* Cegah kirim ganda: menekan tombol simpan berulang kali tidak menggandakan data. */
document.addEventListener('submit', function (ev) {
  var f = ev.target;
  if (ev.defaultPrevented || !f || String(f.getAttribute('method') || '').toLowerCase() !== 'post' || f.target === '_blank') return;
  var kini = Date.now();
  if (f.dataset.dikirim && kini - Number(f.dataset.dikirim) < 8000) { ev.preventDefault(); return; }
  f.dataset.dikirim = String(kini);
});
