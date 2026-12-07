/* Dipasang sebelum halaman digambar agar tema tidak berkedip. */
(function () {
  var t = 'kantor';
  try { t = localStorage.getItem('pmb.tema') || 'kantor'; } catch (e) {}
  var c = document.documentElement.classList;
  c.add('tema-kantor');
  if (t === 'hijau') c.add('tema-hijau');
})();
