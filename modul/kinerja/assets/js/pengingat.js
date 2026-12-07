/* Pengingat program RKAT (H-3 dan lewat jadwal): kotak pemberitahuan disertai alarm. */
(function () {
  'use strict';
  var wadah = document.getElementById('pengingatRkat');
  var sumber = document.getElementById('dataPengingat');
  if (!wadah || !sumber) return;

  var data;
  try { data = JSON.parse(sumber.textContent); } catch (e) { return; }

  var KUNCI = 'simkin.pengingat.' + data.pengguna;
  var tombolDiam = wadah.querySelector('[data-pengingat="diam"]');
  var petunjuk = wadah.querySelector('[data-pengingat="petunjuk"]');
  var konteks = null, ulang = null, hentiOtomatis = null, didiamkan = false;

  var baca = function () {
    try { return JSON.parse(localStorage.getItem(KUNCI) || '{}'); } catch (e) { return {}; }
  };
  var simpan = function (isi) {
    try { localStorage.setItem(KUNCI, JSON.stringify(isi)); } catch (e) {}
  };
  var hariIni = function () {
    var d = new Date();
    return d.getFullYear() + '-' + (d.getMonth() + 1) + '-' + d.getDate();
  };
  /* Tampil bila belum ditutup hari ini (atau daftarnya berubah) dan tidak sedang ditunda. */
  var perluTampil = function () {
    var s = baca();
    if (s.tunda && Date.now() < s.tunda) return false;
    return !(s.dilihat === hariIni() && s.tanda === data.tanda);
  };

  var nada = function () {
    if (!konteks || konteks.state !== 'running') return;
    [0, 0.22, 0.44, 0.9, 1.12, 1.34].forEach(function (mulai) {
      var o = konteks.createOscillator(), g = konteks.createGain(), t = konteks.currentTime + mulai;
      o.type = 'square';
      o.frequency.value = 988;
      g.gain.setValueAtTime(0.0001, t);
      g.gain.exponentialRampToValueAtTime(0.16, t + 0.02);
      g.gain.exponentialRampToValueAtTime(0.0001, t + 0.18);
      o.connect(g);
      g.connect(konteks.destination);
      o.start(t);
      o.stop(t + 0.2);
    });
  };
  var matikan = function () {
    didiamkan = true;
    if (ulang) { clearInterval(ulang); ulang = null; }
    if (hentiOtomatis) { clearTimeout(hentiOtomatis); hentiOtomatis = null; }
    if (konteks) { try { konteks.close(); } catch (e) {} konteks = null; }
    wadah.classList.remove('berbunyi');
    tombolDiam.hidden = true;
    petunjuk.hidden = true;
  };
  var bunyikan = function () {
    if (didiamkan || ulang || !konteks || konteks.state !== 'running') return;
    petunjuk.hidden = true;
    wadah.classList.add('berbunyi');
    nada();
    ulang = setInterval(nada, 2600);
    hentiOtomatis = setTimeout(matikan, 60000); /* alarm berhenti sendiri setelah 1 menit */
  };
  /* Peramban menahan suara sampai pengguna menyentuh halaman. */
  var siapkanSuara = function () {
    if (didiamkan || wadah.hidden) return;
    var C = window.AudioContext || window.webkitAudioContext;
    if (!C) return;
    if (!konteks) konteks = new C();
    if (konteks.state === 'running') { bunyikan(); return; }
    petunjuk.hidden = false;
    konteks.resume().then(bunyikan).catch(function () {});
  };

  var tampil = function () {
    didiamkan = false;
    tombolDiam.hidden = false;
    wadah.hidden = false;
    siapkanSuara();
  };
  var tutup = function () { matikan(); wadah.hidden = true; };

  wadah.addEventListener('click', function (ev) {
    var t = ev.target.closest('[data-pengingat]');
    if (!t) return;
    var aksi = t.getAttribute('data-pengingat');
    if (aksi === 'diam') matikan();
    if (aksi === 'tunda') { simpan({ tunda: Date.now() + 3600000 }); tutup(); }
    if (aksi === 'mengerti') { simpan({ dilihat: hariIni(), tanda: data.tanda }); tutup(); }
    if (aksi === 'buka') { simpan({ tunda: Date.now() + 3600000 }); matikan(); }
  });
  ['pointerdown', 'keydown'].forEach(function (jenis) {
    document.addEventListener(jenis, function (ev) {
      if (!wadah.hidden && !(ev.target && ev.target.closest && ev.target.closest('[data-pengingat]'))) siapkanSuara();
    }, true);
  });

  if (perluTampil()) tampil();
  /* halaman yang dibiarkan terbuka diingatkan lagi setelah masa tunda habis */
  setInterval(function () { if (wadah.hidden && perluTampil()) tampil(); }, 60000);
})();
