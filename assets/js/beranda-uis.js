/* Jam WIB pada pita identitas Beranda (SIM Kinerja & SIRKAT). */
(function () {
  var wadah = document.getElementById('buJam');
  if (!wadah) return;
  var HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
  var BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  var dua = function (n) { return (n < 10 ? '0' : '') + n; };
  var el = function (k) { return wadah.querySelector('[data-bu="' + k + '"]'); };
  var perbarui = function () {
    var k = new Date();
    var w = new Date(k.getTime() + (k.getTimezoneOffset() + 420) * 60000);
    el('hari').textContent = HARI[w.getDay()];
    el('jam').textContent = dua(w.getHours()) + ':' + dua(w.getMinutes());
    el('tanggal').textContent = w.getDate() + ' ' + BULAN[w.getMonth()] + ' ' + w.getFullYear();
  };
  perbarui();
  setInterval(perbarui, 15000);
})();
