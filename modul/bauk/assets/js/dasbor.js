/* Lapisan sorot grafik Beranda BAUK: kotak keterangan melayang. Teks selalu lewat textContent. */
(function () {
  'use strict';
  var semua = Array.prototype.slice.call(document.querySelectorAll('.dsb [data-tip]'));
  if (!semua.length) return;

  /* Baris pertama menjadi judul tebal, baris berikutnya keterangan */
  var apung = document.createElement('div');
  apung.className = 'dsb-tip apung';
  apung.hidden = true;
  document.body.appendChild(apung);

  var isi = function (el) {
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
  semua.forEach(function (el) {
    el.addEventListener('pointermove', function (e) { isi(el); letak(e.clientX, e.clientY); });
    el.addEventListener('pointerleave', tutup);
    el.addEventListener('focus', function () { var r = el.getBoundingClientRect(); isi(el); letak(r.left + r.width / 2, r.top); });
    el.addEventListener('blur', tutup);
  });
  window.addEventListener('scroll', tutup, true);
})();
