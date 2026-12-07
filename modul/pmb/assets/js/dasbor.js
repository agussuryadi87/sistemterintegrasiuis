/* Lapisan sorot grafik Beranda PMB: kotak keterangan dan garis bidik. Teks selalu lewat textContent. */
(function () {
  'use strict';
  var semua = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  /* Kotak keterangan melayang untuk donat, corong, dan batang: baris pertama angka, berikutnya keterangan */
  var apung = document.createElement('div');
  apung.className = 'dsb-tip apung';
  apung.hidden = true;
  document.body.appendChild(apung);

  var isiApung = function (el) {
    apung.textContent = '';
    (el.getAttribute('data-tip') || '').split('\n').forEach(function (t, i) {
      var b = document.createElement(i ? 'span' : 'b');
      b.textContent = t;
      apung.appendChild(b);
    });
    apung.hidden = false;
  };
  var letak = function (x, y) {
    /* Penunjuk memakai piksel layar, left/top memakai piksel sebelum skala tampilan: bagi dengan zoom <html> */
    var skala = parseFloat(getComputedStyle(document.documentElement).zoom) || 1;
    x /= skala; y /= skala;
    var w = apung.offsetWidth, h = apung.offsetHeight;
    var kiri = x + 14, atas = y - h - 12;
    if (kiri + w > window.innerWidth / skala - 8) kiri = x - w - 14;
    if (atas < 8) atas = y + 18;
    apung.style.left = Math.max(8, kiri) + 'px';
    apung.style.top = atas + 'px';
  };
  var tutup = function () { apung.hidden = true; };
  semua('.dsb [data-tip]').forEach(function (el) {
    el.addEventListener('pointermove', function (e) { isiApung(el); letak(e.clientX, e.clientY); });
    el.addEventListener('pointerleave', tutup);
    el.addEventListener('focus', function () { var r = el.getBoundingClientRect(); isiApung(el); letak(r.left + r.width / 2, r.top); });
    el.addEventListener('blur', tutup);
  });
  window.addEventListener('scroll', tutup, true);

  /* Grafik area: garis bidik menempel pada titik waktu terdekat */
  semua('.dsb-area').forEach(function (g) {
    var data;
    try { data = JSON.parse(g.getAttribute('data-titik') || '[]'); } catch (x) { return; }
    var puncak = Number(g.getAttribute('data-puncak')) || 1;
    var plot = g.querySelector('.dsb-plot'), bidik = g.querySelector('.dsb-bidik'), kotak = plot.querySelector('.dsb-tip');
    var titik = [plot.querySelector('.dsb-titik.sorot.peminat'), plot.querySelector('.dsb-titik.sorot.pendaftar')];
    var SERI = [['Peminat', 'var(--dsb-peminat)'], ['Pendaftar', 'var(--dsb-utama)']];
    var kini = data.length - 1;
    if (kini < 0) return;

    var tampil = function (i) {
      kini = Math.max(0, Math.min(data.length - 1, i));
      var d = data[kini];
      bidik.style.left = d[0] + '%';
      bidik.hidden = false;
      kotak.textContent = '';
      var judul = document.createElement('span');
      judul.textContent = d[1];
      kotak.appendChild(judul);
      SERI.forEach(function (s, k) {
        var nilai = d[2 + k];
        titik[k].style.left = d[0] + '%';
        titik[k].style.top = (100 - nilai / puncak * 100) + '%';
        titik[k].hidden = false;
        var baris = document.createElement('span'), kunci = document.createElement('i'), b = document.createElement('b'), n = document.createElement('span');
        baris.className = 'baris';
        kunci.style.background = s[1];
        b.textContent = nilai.toLocaleString('id-ID');
        n.textContent = s[0];
        baris.appendChild(kunci); baris.appendChild(b); baris.appendChild(n);
        kotak.appendChild(baris);
      });
      kotak.hidden = false;
      var lebar = plot.clientWidth, x = d[0] / 100 * lebar;
      var kiri = x + 12;
      if (kiri + kotak.offsetWidth > lebar) kiri = x - kotak.offsetWidth - 12;
      kotak.style.left = Math.max(0, kiri) + 'px';
    };
    var sembunyi = function () {
      bidik.hidden = true; kotak.hidden = true;
      titik.forEach(function (t) { t.hidden = true; });
    };
    var terdekat = function (e) {
      var r = plot.getBoundingClientRect(), x = (e.clientX - r.left) / r.width * 100, i = 0;
      data.forEach(function (d, k) { if (Math.abs(d[0] - x) < Math.abs(data[i][0] - x)) i = k; });
      tampil(i);
    };
    plot.addEventListener('pointermove', terdekat);
    plot.addEventListener('pointerdown', terdekat);
    plot.addEventListener('pointerleave', sembunyi);
    g.addEventListener('focus', function () { tampil(kini); });
    g.addEventListener('blur', sembunyi);
    g.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
      e.preventDefault();
      tampil(kini + (e.key === 'ArrowRight' ? 1 : -1));
    });
  });
})();
