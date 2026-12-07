/* Memilih penyedia mengisi alamat & format bawaannya. */
(function () {
  var s = document.getElementById('penyedia');
  if (!s) return;
  s.addEventListener('change', function () {
    var d = {};
    try { d = JSON.parse(s.selectedOptions[0].dataset.isian || '{}'); } catch (e) {}
    Object.keys(d).forEach(function (k) {
      var el = s.form.querySelector('[name="' + k + '"]');
      if (el) el.value = d[k];
    });
  });
})();
