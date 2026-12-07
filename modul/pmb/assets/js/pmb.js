/* Perilaku umum SIM PMB (tanpa skrip sebaris: CSP ketat). */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  var tata = $('#tataLetak');
  try { if (tata && localStorage.getItem('pmb.ciut') === '1') tata.classList.add('ringkas'); } catch (e) {}

  var sisi = $('#sisi');
  if ($('#tombolMenu') && sisi) {
    $('#tombolMenu').addEventListener('click', function () { sisi.classList.toggle('buka'); });
    $('#tiraiSisi').addEventListener('click', function () { sisi.classList.remove('buka'); });
  }
  if ($('#tombolCiut')) {
    $('#tombolCiut').addEventListener('click', function () {
      tata.classList.toggle('ringkas');
      try { localStorage.setItem('pmb.ciut', tata.classList.contains('ringkas') ? '1' : '0'); } catch (e) {}
    });
  }
  var menu = $('#penggunaMenu'), chip = $('#penggunaChip');
  if (menu && chip) {
    chip.addEventListener('click', function (e) { e.stopPropagation(); chip.setAttribute('aria-expanded', menu.classList.toggle('buka') ? 'true' : 'false'); });
    document.addEventListener('click', function (e) { if (!menu.contains(e.target)) menu.classList.remove('buka'); });
  }
  var tema = $('#pilihTema');
  if (tema) {
    var akar = document.documentElement;
    var tandai = function () {
      var kini = akar.classList.contains('tema-hijau') ? 'hijau' : 'kantor';
      $$('button[data-tema]', tema).forEach(function (b) { b.classList.toggle('aktif', b.getAttribute('data-tema') === kini); });
    };
    tandai();
    tema.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-tema]');
      if (!b) return;
      e.stopPropagation();
      akar.classList.toggle('tema-hijau', b.getAttribute('data-tema') === 'hijau');
      try { localStorage.setItem('pmb.tema', b.getAttribute('data-tema')); } catch (x) {}
      tandai();
    });
  }
  if ($('#navMundur')) $('#navMundur').addEventListener('click', function () { history.back(); });
  if ($('#navMaju')) $('#navMaju').addEventListener('click', function () { history.forward(); });
  if ($('#macLayarPenuh')) $('#macLayarPenuh').addEventListener('click', function () {
    if (document.fullscreenElement) document.exitFullscreen(); else if (document.documentElement.requestFullscreen) document.documentElement.requestFullscreen();
  });
  var cariMenu = $('#cariMenu');
  if (cariMenu) {
    cariMenu.addEventListener('input', function () {
      var q = cariMenu.value.trim().toLowerCase();
      $$('.sisi .sisi-nav').forEach(function (nav) {
        var ada = 0;
        $$('a', nav).forEach(function (a) {
          /* cocok dengan nama menu, atau dengan salah satu halaman (tab) di dalamnya: menu diarahkan ke halaman itu */
          var nama = a.title.toLowerCase(), anak = [];
          try { anak = JSON.parse(a.getAttribute('data-anak') || '[]'); } catch (x) {}
          var temu = q && nama.indexOf(q) === -1 ? anak.filter(function (s) { return s[0].toLowerCase().indexOf(q) !== -1; })[0] : null;
          if (!a.dataset.asal) a.dataset.asal = a.getAttribute('href');
          a.setAttribute('href', temu ? temu[1] : a.dataset.asal);
          var teks = a.querySelector('span');
          if (teks) teks.textContent = temu ? temu[0] : a.title;
          var c = !q || nama.indexOf(q) !== -1 || !!temu;
          a.style.display = c ? '' : 'none';
          if (c) ada++;
        });
        nav.style.display = q && !ada ? 'none' : '';
        var j = nav.previousElementSibling;
        if (j && j.classList.contains('sisi-grup')) j.style.display = q && !ada ? 'none' : '';
      });
    });
    cariMenu.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      var a = $$('.sisi .sisi-nav a').filter(function (x) { return x.style.display !== 'none'; })[0];
      if (a) location.href = a.href;
    });
  }

  /* Jendela dialog */
  var buka = function (t) {
    if (!t) return;
    t.hidden = false;
    document.body.style.overflow = 'hidden';
    var f = t.querySelector('[autofocus], input:not([type=hidden]):not([type=checkbox]), textarea, select');
    if (f) setTimeout(function () { f.focus(); }, 40);
  };
  var tutup = function (t) {
    if (!t) return;
    t.hidden = true;
    if (!$('.tirai:not([hidden])')) document.body.style.overflow = '';
  };
  var isi = function (t, data) {
    Object.keys(data).forEach(function (k) {
      var v = data[k] === null ? '' : data[k];
      $$('[name="' + k + '"]', t).forEach(function (el) {
        if (el.type === 'checkbox') el.checked = !!v && v !== '0';
        else if (el.type === 'radio') el.checked = String(el.value) === String(v);
        else el.value = v;
        el.dispatchEvent(new Event('change', { bubbles: true }));
      });
      $$('[data-teks="' + k + '"]', t).forEach(function (el) { el.textContent = v; });
    });
  };
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-tutup-notif]');
    if (el) { el.parentNode.remove(); return; }
    el = e.target.closest('[data-buka]');
    if (el) {
      e.preventDefault();
      var t = document.getElementById(el.getAttribute('data-buka'));
      if (!t) return;
      var f = t.querySelector('form');
      if (f && el.hasAttribute('data-reset')) f.reset();
      if (el.getAttribute('data-isi')) { try { isi(t, JSON.parse(el.getAttribute('data-isi'))); } catch (x) {} }
      var j = el.getAttribute('data-judul');
      if (j && t.querySelector('.modal-kepala h2')) t.querySelector('.modal-kepala h2').textContent = j;
      buka(t);
      return;
    }
    el = e.target.closest('[data-tutup]');
    if (el) { tutup(el.closest('.tirai')); return; }
    el = e.target.closest('[data-cetak]');
    if (el) { window.print(); return; }
    el = e.target.closest('[data-salin]');
    if (el) {
      var sumber = document.querySelector(el.getAttribute('data-salin'));
      if (!sumber) return;
      var teks = sumber.value !== undefined ? sumber.value : sumber.textContent;
      var sudah = function () { var a = el.innerHTML; el.textContent = 'Tersalin'; setTimeout(function () { el.innerHTML = a; }, 1500); };
      if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(teks).then(sudah);
      else { var ta = document.createElement('textarea'); ta.value = teks; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); sudah(); } catch (x) {} ta.remove(); }
    }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') $$('.tirai:not([hidden])').forEach(tutup); });

  /* Konfirmasi sebelum aksi penting */
  var konf = $('#tiraiKonfirmasi'), tunda = null;
  if (konf) $('#konfYa').addEventListener('click', function () { var a = tunda; tunda = null; tutup(konf); if (a) a(); });
  document.addEventListener('submit', function (e) {
    var f = e.target, s = e.submitter || null;
    var pesan = (s && s.getAttribute('data-konfirmasi')) || f.getAttribute('data-konfirmasi');
    if (!pesan || f.dataset.ok === '1' || !konf) return;
    e.preventDefault();
    $('#konfPesan').textContent = pesan;
    var utama = (s && s.getAttribute('data-gaya') === 'utama') || f.getAttribute('data-gaya') === 'utama';
    $('#konfYa').className = 'btn ' + (utama ? 'btn-utama' : 'btn-bahaya');
    tunda = function () {
      f.dataset.ok = '1';
      if (s && s.name) { var h = document.createElement('input'); h.type = 'hidden'; h.name = s.name; h.value = s.value; f.appendChild(h); }
      f.submit();
    };
    buka(konf);
  }, true);

  document.addEventListener('change', function (e) {
    var t = e.target;
    if (t.matches('[data-auto-kirim]') && t.form) { t.form.submit(); return; }
    if (t.matches('[data-pilih-semua]')) {
      var f = t.closest('form') || document;
      $$('input[type=checkbox][name="' + t.getAttribute('data-pilih-semua') + '"]', f).forEach(function (c) { c.checked = t.checked; });
      hitung();
      return;
    }
    if (t.type === 'checkbox' && /\[\]$/.test(t.name)) hitung();
    if (t.matches('[data-isi-bila]')) {
      /* pilihan tujuan surat mengisi sebutan, nama, dan alamat */
      var o = t.selectedOptions && t.selectedOptions[0];
      if (!o || !o.dataset.isian) return;
      try {
        var d = JSON.parse(o.dataset.isian);
        Object.keys(d).forEach(function (k) {
          $$('[name="' + k + '"]', t.form).forEach(function (el) {
            if (el.type === 'radio') {
              if (el.value === String(d[k]) && !el.checked) { el.checked = true; el.dispatchEvent(new Event('change', { bubbles: true })); }
            } else el.value = d[k];
          });
        });
      } catch (x) {}
    }
    /* jenis surat dipilih: sebutan penerima & perihal mengikuti templatnya */
    if (t.matches('[data-sebutan]') && t.form) {
      var s = t.form.querySelector('[name="tujuan_sebutan"]'), p = t.form.querySelector('[name="perihal"]');
      if (s) s.value = t.getAttribute('data-sebutan');
      if (p) p.value = t.getAttribute('data-perihal');
    }
  });
  var hitung = function () {
    $$('[data-jumlah-pilih]').forEach(function (el) {
      var n = $$('input[type=checkbox][name="' + el.getAttribute('data-jumlah-pilih') + '"]:checked').length;
      el.textContent = n;
      var f = el.closest('form');
      if (f) $$('[data-butuh-pilihan]', f).forEach(function (b) { b.disabled = n === 0; });
    });
  };
  hitung();

  /* Saring baris tabel langsung di layar */
  $$('[data-saring-tabel]').forEach(function (inp) {
    inp.addEventListener('input', function () {
      var q = inp.value.trim().toLowerCase();
      $$(inp.getAttribute('data-saring-tabel') + ' tbody tr').forEach(function (tr) { tr.hidden = q !== '' && tr.textContent.toLowerCase().indexOf(q) === -1; });
    });
  });

  /* Sisipkan variabel ke templat pesan */
  $$('[data-sisip]').forEach(function (b) {
    b.addEventListener('click', function () {
      var ta = document.querySelector(b.getAttribute('data-ke'));
      if (!ta) return;
      var a = ta.selectionStart || ta.value.length, z = ta.selectionEnd || a;
      ta.value = ta.value.slice(0, a) + b.getAttribute('data-sisip') + ta.value.slice(z);
      ta.focus();
      ta.selectionStart = ta.selectionEnd = a + b.getAttribute('data-sisip').length;
      ta.dispatchEvent(new Event('input'));
    });
  });
  var pilihTemplat = $('#pilihTemplat');
  if (pilihTemplat) pilihTemplat.addEventListener('change', function () {
    var o = pilihTemplat.selectedOptions[0], ta = $('#isiPesan');
    if (o && o.dataset.isi && ta) { ta.value = o.dataset.isi; ta.dispatchEvent(new Event('input')); }
  });
  var isiPesan = $('#isiPesan'), contoh = $('#contohPesan');
  if (isiPesan && contoh) {
    var data = {};
    try { data = JSON.parse(contoh.getAttribute('data-contoh') || '{}'); } catch (x) {}
    var gambar = function () { contoh.textContent = isiPesan.value.replace(/\{([a-z_]+)\}/g, function (m, k) { return data[k] !== undefined ? data[k] : m; }); };
    isiPesan.addEventListener('input', gambar);
    gambar();
  }

  /* Jam di kartu salam Beranda (waktu Batam/WIB) */
  var jam = $('#jamDigital');
  if (jam) {
    var HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    var BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    var dua = function (n) { return (n < 10 ? '0' : '') + n; };
    var tulis = function (k, v) { var el = jam.querySelector('[data-jd="' + k + '"]'); if (el) el.textContent = v; };
    var detak = function () {
      var kini = new Date(), w = new Date(kini.getTime() + (kini.getTimezoneOffset() + 420) * 60000);
      tulis('hari', HARI[w.getDay()]);
      tulis('jam', dua(w.getHours()) + ':' + dua(w.getMinutes()));
      tulis('detik', dua(w.getSeconds()));
      tulis('tanggal', w.getDate() + ' ' + BULAN[w.getMonth()] + ' ' + w.getFullYear());
    };
    detak();
    setInterval(detak, 1000);
  }

  /* Unduh otomatis (mis. setelah surat dibuat) */
  var unduh = $('a[data-unduh-otomatis]');
  if (unduh) setTimeout(function () { unduh.click(); }, 500);
})();

/* Cegah kirim ganda: menekan tombol simpan berulang kali tidak menggandakan data. */
document.addEventListener('submit', function (ev) {
  var f = ev.target;
  if (ev.defaultPrevented || !f || String(f.getAttribute('method') || '').toLowerCase() !== 'post' || f.target === '_blank') return;
  var kini = Date.now();
  if (f.dataset.dikirim && kini - Number(f.dataset.dikirim) < 8000) { ev.preventDefault(); return; }
  f.dataset.dikirim = String(kini);
});
