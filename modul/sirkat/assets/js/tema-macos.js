/* SIRKAT — pencarian menu samping (desain macOS) */
(function () {
  'use strict';
  var input = document.getElementById('cariMenu');
  if (!input) return;
  input.addEventListener('input', function () {
    var kata = input.value.toLowerCase().trim();
    var sisi = document.getElementById('sisi');
    sisi.querySelectorAll('.sisi-nav a').forEach(function (a) {
      a.style.display = a.textContent.toLowerCase().indexOf(kata) === -1 ? 'none' : '';
    });
    sisi.querySelectorAll('.sisi-grup').forEach(function (g) {
      var nav = g.nextElementSibling, ada = false;
      if (nav && nav.classList.contains('sisi-nav')) {
        nav.querySelectorAll('a').forEach(function (a) { if (a.style.display !== 'none') ada = true; });
      }
      g.style.display = ada || !kata ? '' : 'none';
      if (nav && nav.classList.contains('sisi-nav')) nav.style.display = ada || !kata ? '' : 'none';
    });
  });
})();

/* SIRKAT — menu pengguna & pilihan tampilan (Kantor / Hijau klasik) */
(function () {
  'use strict';
  var menu = document.getElementById('penggunaMenu');
  var chip = document.getElementById('penggunaChip');
  if (menu && chip) {
    chip.addEventListener('click', function (ev) {
      ev.stopPropagation();
      var buka = menu.classList.toggle('buka');
      chip.setAttribute('aria-expanded', buka ? 'true' : 'false');
    });
    document.addEventListener('click', function (ev) {
      if (!menu.contains(ev.target)) { menu.classList.remove('buka'); chip.setAttribute('aria-expanded', 'false'); }
    });
  }
  var akar = document.documentElement;
  var grup = document.getElementById('pilihTema');
  if (grup) {
    var tandai = function () {
      var kini = akar.classList.contains('tema-hijau') ? 'hijau' : 'kantor';
      grup.querySelectorAll('button[data-tema]').forEach(function (b) { b.classList.toggle('aktif', b.getAttribute('data-tema') === kini); });
    };
    tandai();
    grup.addEventListener('click', function (ev) {
      var b = ev.target.closest('button[data-tema]');
      if (!b) return;
      ev.stopPropagation();
      var t = b.getAttribute('data-tema');
      akar.classList.toggle('tema-hijau', t === 'hijau');
      try { localStorage.setItem('sirkat.tema', t); } catch (e) {}
      tandai();
    });
  }
})();

/* SIRKAT — tombol hijau: layar penuh (sama dengan SIM Kinerja & BAUK) */
(function () {
  'use strict';
  var $ = function (s) { return document.querySelector(s); };
  var layarPenuh = $('#macLayarPenuh');
  if (layarPenuh) {
    var dalamBingkai = window.top !== window.self;
    if (dalamBingkai) {
      layarPenuh.title = 'Keluar dari layar penuh';
      layarPenuh.addEventListener('click', function (ev) {
        ev.stopPropagation();
        try { window.parent.postMessage({ sirkat: 'keluar-penuh' }, location.origin); } catch (e) {}
      });
    } else {
      layarPenuh.title = 'Layar penuh';
      var wadahPenuh = null, framePenuh = null;
      var keluarPenuh = function () {
        if (!wadahPenuh) return;
        var tujuan = location.href;
        try { tujuan = framePenuh.contentWindow.location.href; } catch (e) {}
        var w = wadahPenuh;
        wadahPenuh = null;
        framePenuh = null;
        if (document.fullscreenElement) { try { document.exitFullscreen(); } catch (e) {} }
        if (tujuan && tujuan !== location.href && tujuan.indexOf(location.origin) === 0) { location.href = tujuan; return; }
        w.remove();
        document.documentElement.classList.remove('bingkai-aktif');
      };
      layarPenuh.addEventListener('click', function (ev) {
        ev.stopPropagation();
        if (wadahPenuh) { keluarPenuh(); return; }
        wadahPenuh = document.createElement('div');
        wadahPenuh.className = 'bingkai-penuh';
        framePenuh = document.createElement('iframe');
        framePenuh.title = document.title;
        framePenuh.src = location.href;
        wadahPenuh.appendChild(framePenuh);
        document.body.appendChild(wadahPenuh);
        document.documentElement.classList.add('bingkai-aktif');
        framePenuh.addEventListener('load', function () {
          try {
            var lok = framePenuh.contentWindow.location;
            if (lok.origin === location.origin) history.replaceState(null, '', lok.href);
            document.title = framePenuh.contentDocument.title;
          } catch (e) {}
        });
        if (wadahPenuh.requestFullscreen) {
          try { var p = wadahPenuh.requestFullscreen(); if (p && p.catch) p.catch(function () {}); } catch (e) {}
        }
      });
      window.addEventListener('message', function (ev) {
        if (ev.origin === location.origin && ev.data && ev.data.sirkat === 'keluar-penuh') keluarPenuh();
      });
      document.addEventListener('fullscreenchange', function () {
        if (!document.fullscreenElement && wadahPenuh) keluarPenuh();
      });
    }
  }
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
