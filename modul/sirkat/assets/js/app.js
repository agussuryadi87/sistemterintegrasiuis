(function () {
  'use strict';

  const $  = (sel, induk) => (induk || document).querySelector(sel);
  const $$ = (sel, induk) => Array.from((induk || document).querySelectorAll(sel));

  const rupiah = (n) =>
    'Rp ' + (Number(n) || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 });

  function siapkanFormProgram() {
    const pilih = $('#kode_renop');
    if (!pilih || !window.PETA_INDIKATOR) return;

    const kotak     = $('#kotakIndikator');
    const vInd      = $('#vIndikator');
    const vTarget   = $('#vTarget');
    const vPic      = $('#vPic');
    const vPri      = $('#vPrioritas');
    const vKetPri   = $('#vKetPrioritas');
    const bantuanJs = $('#bantuanJustifikasi');

    const catatanPrioritas = {
      'P1': 'Wajib dianggarkan lebih dahulu. Penundaan hanya dengan persetujuan Rektor.',
      'P2': 'Harus dilaksanakan dan dilaporkan pada monev triwulanan.',
      'P3': 'Program pengembangan biasa.',
      'Rutin': 'Indikator layanan yang berjalan sepanjang tahun.',
      'Non-Renop': 'Tidak boleh menggeser pendanaan program P1 dan dibatasi ambang porsi anggaran.'
    };

    function perbarui() {
      const data = window.PETA_INDIKATOR[pilih.value];
      if (!data) { kotak.style.display = 'none'; return; }

      kotak.style.display = '';
      const nonRenop = pilih.value.indexOf('NR.') === 0;

      vInd.value    = nonRenop
        ? 'Usulan di luar Renop, rumusan indikator keluaran dan targetnya ditulis sendiri oleh unit pada bagian C.'
        : data.indikator;
      vTarget.value = nonRenop ? '(ditetapkan unit; wajib terukur)' : data.target;
      vPic.value    = nonRenop ? '(semua unit)' : data.pic;

      const info = (window.KELAS_PRIORITAS || {})[data.prioritas] || { label: data.prioritas, kelas: 'pri-p3' };
      vPri.innerHTML = '<span class="lc ' + info.kelas + '">' + info.label + '</span>';
      vKetPri.textContent = catatanPrioritas[data.prioritas] || '';

      if (bantuanJs) {
        bantuanJs.innerHTML = nonRenop
          ? '<b style="color:var(--merah)">Usulan Non-Renop:</b> wajib menyebutkan dasar usulan '
            + '(surat edaran, kebijakan baru, temuan audit, atau instruksi pimpinan) '
            + 'serta konsekuensi bila kegiatan tidak dilaksanakan.'
          : 'Justifikasi yang hanya berbunyi “untuk meningkatkan mutu” akan dikembalikan pada tahap validasi.';
      }
    }

    pilih.addEventListener('change', perbarui);
    perbarui();
  }

  function siapkanTargetTahunan() {
    const keluaran = $('#targetTahunan');
    const cara     = $('#cara_akumulasi');
    if (!keluaran || !cara) return;

    const medan = ['#tw1', '#tw2', '#tw3', '#tw4'].map((s) => $(s)).filter(Boolean);

    function hitung() {
      const angka = medan
        .map((m) => (m.value.trim() === '' ? null : parseFloat(m.value)))
        .filter((v) => v !== null && !isNaN(v));

      if (!angka.length) {
        keluaran.value = '';
        keluaran.placeholder = 'belum ada target';
        return;
      }
      const kumulatif = cara.value.toLowerCase().indexOf('kumulatif') === 0;
      const hasil = kumulatif ? Math.max.apply(null, angka) : angka.reduce((a, b) => a + b, 0);
      keluaran.value = hasil.toLocaleString('id-ID', { maximumFractionDigits: 2 });
    }

    medan.forEach((m) => m.addEventListener('input', hitung));
    cara.addEventListener('change', hitung);
    hitung();
  }

  let sbmTerpilih = null;
  let timerCari   = null;
  let uraianOto   = '';

  function isiUraianOtomatis(s) {
    const kotak = $('#rabUraian');
    if (!kotak) return;
    const baru = s.uraian + (s.satuan ? ' - [' + s.satuan + ']' : '') + ' = Rp. ' + formatAngka(s.harga || 0);
    const baris = kotak.value.split('\n');
    const otomatis = baris[0] === uraianOto || /= Rp\. [\d.,]+\s*$/.test(baris[0]);
    if (kotak.value.trim() === '') {
      baris.length = 0;
      baris.push(baru);
    } else if (otomatis) {
      baris[0] = baru;
    } else {
      baris.unshift(baru);
    }
    kotak.value = baris.join('\n');
    uraianOto = baru;
  }

  function terapkanSbm(sbm) {
    const tanpaRujukan = !sbm.id && !sbm.virtual;
    if (!sbm.id) { sbm = Object.assign({}, sbm, { at_cost: true }); }

    sbmTerpilih = sbm;

    const satuan  = $('#rabSatuan');
    const harga   = $('#rabHarga');

    const setel = function (el, manual) {
      el.readOnly = !manual;
      el.classList.toggle('isi-manual', manual);
      el.classList.toggle('isi-auto', !manual);
      el.title = manual
        ? (el.id === 'rabHarga' ? 'Ketik harga satuan, boleh dengan titik ribuan, mis. 1.500.000' : '')
        : 'Terisi otomatis dari Standar Biaya Masukan. Untuk mengetik sendiri, pilih item AT COST.';
    };
    if (sbm.at_cost) {
      setel(satuan, true);
      setel(harga, true);
      if (!satuan.value) satuan.value = '';
      if (!(angkaId(harga.value) > 0)) harga.value = '';
    } else {
      setel(satuan, false);
      setel(harga, false);
      satuan.value = sbm.satuan || '';
      harga.value  = formatAngka(sbm.harga || 0);
    }

    const kotak = $('#rabTerpilih');
    kotak.style.display = '';
    $('#rabTerpilihTeks').innerHTML =
      '<b>' + (sbm.uraian || (sbm.virtual ? 'AT COST — di luar standar biaya' : 'Tanpa rujukan SBM')) + '</b>'
      + '<br><span class="kecil">'
      + [sbm.kategori, sbm.program, sbm.kelompok].filter(Boolean).join(' · ')
      + (sbm.at_cost
          ? ' · <b style="color:#8a6a20">AT COST</b>'
          : ' · ' + (sbm.satuan || '—') + ' · ' + rupiah(sbm.harga))
      + (tanpaRujukan
          ? '<br>Tarifnya tidak ada lagi pada standar yang berlaku. Volume dan'
            + ' harga tetap dapat disunting; pilih item dari daftar di atas bila'
            + ' ingin menautkannya ke standar baru.'
          : '')
      + '</span>';

    const cari  = $('#rabCari');
    const hasil = $('#rabHasil');
    if (cari)  { cari.value = ''; }
    if (hasil) { hasil.classList.remove('buka'); }
    hitungJumlahRab();
  }

  let sbmSemua = [];
  const simpulData = $('#dataSbm');
  if (simpulData) {
    try { sbmSemua = JSON.parse(simpulData.textContent) || []; }
    catch (e) { sbmSemua = []; }
  }

  const selKelompok = $('#rabKelompok');
  const selAkun     = $('#rabAkun');
  const selItem     = $('#rabSbm');

  function isiPilihan(sel, daftar, kosong) {
    sel.innerHTML = '';
    const o0 = document.createElement('option');
    o0.value = '';
    o0.textContent = kosong;
    sel.appendChild(o0);
    daftar.forEach(d => {
      const o = document.createElement('option');
      o.value = d.nilai;
      o.textContent = d.teks;
      sel.appendChild(o);
    });
    sel.disabled = daftar.length === 0;
  }

  function teksItem(s) {
    if (s.at_cost) { return s.uraian; }
    const ekor = [s.satuan ? '[' + s.satuan + ']' : '', s.harga_fmt].filter(Boolean).join(' · ');
    return ekor ? s.uraian + ' · ' + ekor : s.uraian;
  }

  function muatAkun(kelompok, akunTerpilih) {
    if (!kelompok) {
      isiPilihan(selAkun, [], 'Pilih kelompok biaya terlebih dahulu');
      isiPilihan(selItem, [], 'Pilih akun terlebih dahulu');
      return;
    }
    const akun = [...new Set(sbmSemua.filter(s => s.kelompok === kelompok).map(s => s.akun))];
    isiPilihan(selAkun, akun.map(a => ({ nilai: a, teks: a })), 'Pilih akun');
    if (akunTerpilih && akun.indexOf(akunTerpilih) !== -1) {
      selAkun.value = akunTerpilih;
      muatItem(kelompok, akunTerpilih);
    } else {
      isiPilihan(selItem, [], 'Pilih akun terlebih dahulu');
    }
  }

  function muatItem(kelompok, akun, idTerpilih) {
    const item = sbmSemua.filter(s => s.kelompok === kelompok && s.akun === akun);
    isiPilihan(selItem, item.map(s => ({ nilai: String(s.id), teks: teksItem(s) })), 'Pilih item');
    if (item.length && !item.some(s => s.at_cost)) {
      const o = document.createElement('option');
      o.value = 'ac:' + akun;
      o.textContent = 'AT COST — di luar standar, satuan dan harga diisi sendiri';
      selItem.appendChild(o);
    }
    if (idTerpilih) { selItem.value = String(idTerpilih); }
  }

  if (selKelompok && selAkun && selItem) {
    selKelompok.addEventListener('change', function () {
      muatAkun(this.value);
      if (!this.value) { pakaiTanpaRujukan(); }
    });

    selAkun.addEventListener('change', function () {
      muatItem(selKelompok.value, this.value);
      const pilihan = [...selItem.options].filter((o) => o.value !== '');
      if (pilihan.length === 1) {
        selItem.value = pilihan[0].value;
        selItem.dispatchEvent(new Event('change'));
      }
    });

    selItem.addEventListener('change', function () {
      if (this.value.indexOf('ac:') === 0) {
        const akun = this.value.slice(3);
        terapkanSbm({
          id: null, virtual: true, uraian: '', kelompok: selKelompok.value,
          kategori: akun, program: '', satuan: $('#rabSatuan').value,
          harga: $('#rabHarga').value, at_cost: true
        });
        return;
      }
      const s = sbmSemua.find(x => String(x.id) === this.value);
      if (!s) { pakaiTanpaRujukan(); return; }
      terapkanSbm({
        id: s.id, kode: null, uraian: s.uraian, kelompok: s.kelompok,
        kategori: s.akun, program: s.program, satuan: s.satuan,
        harga: s.harga, harga_fmt: s.harga_fmt, at_cost: s.at_cost
      });
      if (!s.at_cost) { isiUraianOtomatis(s); }
    });
  }

  function pakaiTanpaRujukan() {
    terapkanSbm({
      id: null, kode: null, uraian: $('#rabUraian') ? $('#rabUraian').value : '',
      kelompok: '', kategori: '', program: '',
      satuan: $('#rabSatuan') ? $('#rabSatuan').value : '',
      harga: $('#rabHarga') ? $('#rabHarga').value : 0, at_cost: true
    });
  }

  function angkaId(s) {
    let v = String(s == null ? '' : s).replace(/\s| /g, '').replace(/rp/gi, '');
    if (v === '') return NaN;
    if (/^\d{1,3}(\.\d{3})+(,\d+)?$/.test(v) || v.indexOf(',') !== -1) {
      v = v.replace(/\./g, '').replace(',', '.');
    }
    return /^\d*\.?\d+$|^\d+\.$/.test(v) ? parseFloat(v) : NaN;
  }
  function formatAngka(n) {
    n = Number(n);
    return Number.isFinite(n) ? n.toLocaleString('id-ID', { maximumFractionDigits: 2 }) : '';
  }

  function hitungJumlahRab() {
    const medanJumlah = $('#rabJumlah');
    if (!medanJumlah) return;
    let vol = angkaId($('#rabVolume').value);
    if (!(vol > 0)) { vol = 1; }
    const hrg = angkaId($('#rabHarga').value) || 0;
    const medanFrek = $('#rabFrekuensi');
    let frek = medanFrek ? angkaId(medanFrek.value) : 1;
    if (!(frek > 0)) { frek = 1; }
    medanJumlah.value = rupiah(vol * hrg * frek);
  }

  function gambarHasil(daftar) {
    const kotak = $('#rabHasil');
    if (!daftar.length) {
      kotak.innerHTML = '<div class="kosong-hasil">Tidak ada item yang cocok. '
                      + 'Coba kata kunci lain, atau pilih item AT COST sesuai kelompok biayanya.</div>';
      kotak.classList.add('buka');
      return;
    }
    kotak.innerHTML = daftar.map((s, i) =>
      '<div class="item" data-i="' + i + '">'
      + '<div class="ur">' + s.uraian + '</div>'
      + '<div class="mt">' + (s.kelompok || '') + ' · ' + (s.satuan || '—')
      + ' · <span class="hg">' + s.harga_fmt + '</span>'
      + (s.at_cost ? ' · <b>AT COST</b>' : '') + '</div></div>'
    ).join('');
    kotak.classList.add('buka');

    $$('.item', kotak).forEach((el) => {
      el.addEventListener('click', () => terapkanSbm(daftar[Number(el.dataset.i)]));
    });
  }

  function siapkanFormRab() {
    const vol = $('#rabVolume');
    if (!vol) return;

    vol.addEventListener('input', hitungJumlahRab);
    $('#rabHarga').addEventListener('input', hitungJumlahRab);
    if ($('#rabFrekuensi')) { $('#rabFrekuensi').addEventListener('input', hitungJumlahRab); }

    const formRab = $('#formRab');

    formRab.addEventListener('keydown', function (ev) {
      if (ev.key !== 'Enter') return;
      const t = ev.target;
      if (ev.ctrlKey || ev.metaKey) {
        ev.preventDefault();
        formRab.requestSubmit ? formRab.requestSubmit() : formRab.submit();
        return;
      }
      if (t.tagName === 'TEXTAREA' || t.tagName === 'BUTTON') return;
      ev.preventDefault();
      const urutan = $$('input, select, textarea', formRab).filter((m) =>
        m.type !== 'hidden' && !m.disabled && !m.readOnly && m.offsetParent !== null);
      const i = urutan.indexOf(t);
      const lanjut = urutan[i + 1];
      if (lanjut) {
        lanjut.focus();
        if (lanjut.select && lanjut.tagName === 'INPUT') { lanjut.select(); }
      } else {
        const simpan = $('button[type=submit]', formRab);
        if (simpan) simpan.focus();
      }
    });

    $$('input.angka-rab', formRab).forEach(function (m) {
      let baruMasuk = false;
      m.addEventListener('focus', function () {
        if (m.readOnly) return;
        baruMasuk = true;
        try { m.select(); } catch (e) { }
      });
      m.addEventListener('mouseup', function (ev) {
        if (baruMasuk) { ev.preventDefault(); baruMasuk = false; }
      });
      m.addEventListener('input', function () {
        const bersih = m.value.replace(/[^\d.,]/g, '');
        if (bersih !== m.value) { m.value = bersih; }
      });
      m.addEventListener('blur', function () {
        baruMasuk = false;
        if (m.readOnly) return;
        const n = angkaId(m.value);
        if (Number.isFinite(n)) { m.value = formatAngka(n); }
        hitungJumlahRab();
      });
    });

    formRab.addEventListener('submit', function (ev) {
      if (ev.defaultPrevented) return;
      $$('input.angka-rab', formRab).forEach(function (m) {
        const n = angkaId(m.value);
        m.value = Number.isFinite(n) ? String(n) : '';
      });
      const tombol = $('button[type=submit]', formRab);
      if (tombol) { setTimeout(() => { tombol.disabled = true; tombol.textContent = 'Menyimpan…'; }, 0); }
    });

    const cari = $('#rabCari');
    if (!cari) return;

    cari.addEventListener('input', function () {
      clearTimeout(timerCari);
      const q = cari.value.trim();
      if (q.length < 2) { $('#rabHasil').classList.remove('buka'); return; }

      timerCari = setTimeout(function () {
        fetch(window.API_URL + '?aksi=cari_sbm&q=' + encodeURIComponent(q), {
          credentials: 'same-origin'
        })
          .then((r) => r.json())
          .then((d) => gambarHasil(d.hasil || []))
          .catch(() => {
            $('#rabHasil').innerHTML =
              '<div class="kosong-hasil">Gagal memuat daftar SBM. Periksa koneksi lalu coba lagi.</div>';
            $('#rabHasil').classList.add('buka');
          });
      }, 220);
    });

    document.addEventListener('click', function (ev) {
      const bungkus = cari.closest('.cari-sbm');
      if (bungkus && !bungkus.contains(ev.target)) {
        $('#rabHasil').classList.remove('buka');
      }
    });

  }

  document.addEventListener('wheel', function (ev) {
    const t = ev.target;
    if (t && t.tagName === 'INPUT' && t.type === 'number' && document.activeElement === t) {
      t.blur();
    }
  }, { passive: true });

  let kegiatanProgram = {};
  try {
    const sumber = $('#dataKegiatan');
    if (sumber) { kegiatanProgram = JSON.parse(sumber.textContent || '{}') || {}; }
  } catch (e) { kegiatanProgram = {}; }

  function isiDaftarKegiatan() {
    const daftar = $('#rabDaftarKegiatan');
    const prog   = $('#rabProgram');
    if (!daftar || !prog) return;
    daftar.innerHTML = '';
    (kegiatanProgram[prog.value] || []).forEach(function (nama) {
      const o = document.createElement('option');
      o.value = nama;
      daftar.appendChild(o);
    });
  }
  if ($('#rabProgram')) { $('#rabProgram').addEventListener('change', isiDaftarKegiatan); }

  window.mintaNamaKegiatan = function (form) {
    const baru = window.prompt('Nama kegiatan baru (kosongkan untuk melepas item dari kegiatan ini):',
                               form.elements.lama.value);
    if (baru === null) return false;
    if (!baru.trim() && !confirm('Lepaskan seluruh item dari kegiatan ini?')) return false;
    form.elements.baru.value = baru.trim();
    return true;
  };

  window.bukaHapusKegiatan = function (d) {
    const tirai = $('#tiraiHapusKeg');
    const form  = $('#formHapusKeg');
    if (!tirai || !form) return;
    form.elements.program_id.value = d.program_id;
    form.elements.kegiatan.value   = d.kegiatan;
    $('#hapusKegNama').textContent   = d.kegiatan;
    $('#hapusKegJumlah').textContent = d.jumlah;
    $('#hapusKegNilai').textContent  = d.nilai;
    tirai.classList.add('buka');
  };
  window.tutupHapusKegiatan = function () {
    const tirai = $('#tiraiHapusKeg');
    if (tirai) tirai.classList.remove('buka');
  };

  (function siapkanPilihItem() {
    const bar = $('#formKelompok');
    if (!bar) return;
    const hitung = function () {
      const n = $$('.centang-item:checked').length;
      $('#jumlahPilih').textContent = n;
      bar.classList.toggle('ada-pilihan', n > 0);
    };
    document.addEventListener('change', function (ev) {
      const t = ev.target;
      if (t.classList.contains('centang-semua')) {
        $$('.centang-item, .centang-program').forEach((c) => { c.checked = t.checked; });
      } else if (t.classList.contains('centang-program')) {
        $$('.centang-item[data-program="' + t.dataset.program + '"]').forEach((c) => { c.checked = t.checked; });
      }
      if (t.matches('.centang-semua, .centang-program, .centang-item')) { hitung(); }
    });
    bar.addEventListener('submit', function (ev) {
      if (!$$('.centang-item:checked').length) {
        ev.preventDefault();
        alert('Centang dahulu item yang akan dimasukkan ke kegiatan.');
        return;
      }
      if (!bar.elements.kegiatan.value.trim()
          && !confirm('Nama kegiatan kosong: item terpilih akan dilepas dari kegiatannya. Lanjutkan?')) {
        ev.preventDefault();
      }
    }, true);
    hitung();
  })();

  window.bukaFormRab = function (data, awal) {
    const tirai = $('#tiraiRab');
    if (!tirai) return;

    $('#formRab').reset();
    sbmTerpilih = null;
    uraianOto = '';
    const tombolSimpan = $('#formRab button[type=submit]');
    if (tombolSimpan) { tombolSimpan.disabled = false; tombolSimpan.textContent = 'Simpan Item'; }
    if (selKelompok) { selKelompok.value = ''; }
    if (selAkun && selItem) { muatAkun(''); }
    $('#rabTerpilih').style.display = 'none';
    const hasilLama = $('#rabHasil');
    if (hasilLama) { hasilLama.classList.remove('buka'); }

    if (data) {
      $('#rabJudul').textContent = 'Sunting Item Biaya';
      $('#rabId').value      = data.id;
      $('#rabProgram').value = data.program_id;
      $('#rabUraian').value  = data.uraian || '';
      $('#rabVolume').value  = formatAngka(data.volume);
      $('#rabTw').value      = data.tw_penarikan || '';
      $('#rabCatatan').value = data.catatan || '';
      const tersimpan = data.sbm_id
        ? sbmSemua.find(x => String(x.id) === String(data.sbm_id))
        : null;

      if (tersimpan) {
        selKelompok.value = tersimpan.kelompok;
        muatAkun(tersimpan.kelompok, tersimpan.akun);
        muatItem(tersimpan.kelompok, tersimpan.akun, tersimpan.id);
        terapkanSbm({
          id: tersimpan.id, uraian: tersimpan.uraian, kelompok: tersimpan.kelompok,
          kategori: tersimpan.akun, program: tersimpan.program,
          satuan: tersimpan.satuan, harga: tersimpan.harga,
          harga_fmt: tersimpan.harga_fmt, at_cost: tersimpan.at_cost
        });
      } else {
        if (data.kelompok && selKelompok) {
          selKelompok.value = data.kelompok;
          muatAkun(selKelompok.value);
        }
        terapkanSbm({
          id: null, uraian: data.uraian, kelompok: data.kelompok,
          kategori: data.kategori, program: data.program,
          satuan: data.satuan, harga: data.harga_satuan,
          harga_fmt: rupiah(data.harga_satuan), at_cost: true
        });
      }
      $('#rabSatuan').value = data.satuan || '';
      $('#rabHarga').value  = formatAngka(data.harga_satuan);
      if ($('#rabFrekuensi')) {
        $('#rabFrekuensi').value = formatAngka((data.frekuensi > 0) ? data.frekuensi : 1);
      }
    } else {
      $('#rabJudul').textContent = 'Tambah Item Biaya';
      $('#rabId').value     = 0;
      $('#rabVolume').value = 1;
      if ($('#rabFrekuensi')) { $('#rabFrekuensi').value = 1; }
      if (awal && awal.program_id) { $('#rabProgram').value = awal.program_id; }
    }

    isiDaftarKegiatan();
    if ($('#rabKegiatan')) {
      $('#rabKegiatan').value = data ? (data.kegiatan || '') : ((awal && awal.kegiatan) || '');
    }

    hitungJumlahRab();
    tirai.classList.add('buka');
    setTimeout(() => {
      const awal = $('#rabSbm') || $('#rabProgram');
      if (awal) { awal.focus(); }
    }, 60);
  };

  window.tutupFormRab = function () {
    const tirai = $('#tiraiRab');
    if (tirai) tirai.classList.remove('buka');
  };

  const BAGIAN_ACUAN = { indikator: '.acuan-indikator', sbm: '.acuan-sbm', program: '.acuan-program' };
  const NAMA_ACUAN   = { indikator: 'Indikator Renop', sbm: 'Item SBM', program: 'Program Kegiatan' };

  function setelBagianAcuan(jenis) {
    Object.keys(BAGIAN_ACUAN).forEach(function (k) {
      const aktif = k === jenis;
      $$(BAGIAN_ACUAN[k]).forEach(function (blok) {
        blok.style.display = aktif ? '' : 'none';
        $$('input, select, textarea', blok).forEach((m) => { m.disabled = !aktif; });
      });
    });
  }

  let jenisAcuan = 'indikator';

  window.bukaAcuan = function (jenis, data) {
    const tirai = $('#tiraiAcuan');
    if (!tirai || !BAGIAN_ACUAN[jenis]) return;
    jenisAcuan = jenis;
    const baru = !Number(data.id);

    setelBagianAcuan(jenis);
    $('#acuanOp').value = 'simpan_' + jenis;
    $('#acuanId').value = data.id || 0;
    $('#acuanJudul').textContent = (baru ? 'Tambah ' : 'Sunting ') + NAMA_ACUAN[jenis]
      + (baru ? '' : ': ' + data.kode);
    $('#acuanSimpan').textContent = baru ? 'Tambahkan' : 'Simpan Perubahan';

    const kode = $('#acuanKode');
    kode.value = data.kode || '';
    kode.required = !(jenis === 'sbm' && baru);
    $('#acuanKodeWajib').style.display = kode.required ? '' : 'none';
    kode.maxLength   = jenis === 'indikator' ? 40 : 20;
    kode.placeholder = { indikator: 'mis. RN27.FAK.10', sbm: 'mis. SBM.580', program: 'enam digit, mis. 110101' }[jenis];
    $('#acuanKodeBantu').innerHTML = {
      indikator: 'Kode unik indikator; dipakai program kerja untuk menautkan diri.',
      sbm: baru ? 'Sudah diisi nomor berikutnya. Kode ini tidak tampil di tabel, tetapi tetap '
                  + 'menjadi penanda unik item pada pemilih RAB dan berkas cetak.'
                : 'Penanda unik item; tidak tampil di tabel.',
      program: 'Jenjang dibaca dari angka nol di belakang: <b>100000</b> program, '
               + '<b>110000</b> kegiatan, <b>110100</b> sub kegiatan, <b>110101</b> rincian.'
    }[jenis];
    $('#acuanKodeBantu').style.display = '';

    if (jenis === 'sbm') {
      $('#acuanKategori').value   = data.kategori || '';
      $('#acuanProgramKeg').value = data.program_kegiatan || '';
      $('#acuanKelompok').value   = data.kelompok || '';
      $('#acuanUraian').value     = data.uraian   || '';
      $('#acuanSatuan').value     = data.satuan   || '';
      $('#acuanHarga').value      = data.harga    || 0;
      $('#acuanKelompok').required = true;
      $('#acuanUraian').required   = true;
    } else if (jenis === 'program') {
      $('#acuanTahun').value = data.tahun || new Date().getFullYear();
      $('#acuanNama').value  = data.nama  || '';
      $('#acuanTahun').required = true;
      $('#acuanNama').required  = true;
      kode.pattern = '\\d{6}';
    } else {
      $('#acuanStrategis').value = data.strategis || '';
      $('#acuanIndikator').value = data.indikator || '';
      $('#acuanTarget').value    = data.target    || '';
      $('#acuanPic').value       = data.pic       || '';
      $('#acuanPrioritas').value = data.prioritas || 'P3';
    }
    if (jenis !== 'program') { kode.removeAttribute('pattern'); }

    const kotak = $('#acuanPakai');
    const n = Number(data.dipakai || 0);
    if (n > 0) {
      kotak.style.display = '';
      $('#acuanPakaiTeks').innerHTML = {
        sbm: 'Item ini sudah dipakai <b>' + n + '</b> baris RAB. Mengubah kode atau uraian aman, '
             + 'tautannya memakai nomor dalam, bukan kodenya. Harga yang sudah tersalin ke baris '
             + 'itu tidak ikut berubah. Item yang sudah dipakai tidak dapat dihapus.',
        indikator: 'Kode ini dipakai <b>' + n + '</b> program kerja. Bila kodenya diubah, kode pada '
             + 'program-program itu ikut diperbarui agar tidak ada yang menggantung. '
             + 'Indikator yang sudah dipakai tidak dapat dihapus.',
        program: 'Kode ini disebut <b>' + n + '</b> item SBM. Bila kode atau namanya diubah, item '
             + 'SBM yang menyebut nama lengkap yang sama ikut diperbarui. '
             + 'Program yang sudah dipakai tidak dapat dihapus.'
      }[jenis];
    } else {
      kotak.style.display = 'none';
    }

    $('#acuanHapus').style.display = (!baru && n === 0) ? '' : 'none';

    tirai.classList.add('buka');
    (jenis === 'sbm' && baru ? $('#acuanKategori') : kode).focus();
  };

  window.hapusAcuan = function () {
    const form = $('#formAcuan');
    if (!form || !Number($('#acuanId').value)) return;
    if (!confirm('Hapus ' + NAMA_ACUAN[jenisAcuan] + ' ini secara permanen?')) return;
    $('#acuanOp').value = 'hapus_' + jenisAcuan;
    form.noValidate = true;
    form.submit();
  };

  window.tutupAcuan = function () {
    const tirai = $('#tiraiAcuan');
    if (tirai) tirai.classList.remove('buka');
  };

  function siapkanTelaahKomite() {
    const kotak = $$('.putus-telaah textarea');
    if (!kotak.length) return;
    const DIAM  = 78;
    const BATAS = 340;
    kotak.forEach(function (ta) {
      const pas = function (disunting) {
        ta.style.height = 'auto';
        const isi = ta.scrollHeight;
        ta.style.height = (disunting ? Math.min(Math.max(DIAM, isi), BATAS)
                                     : Math.min(isi, DIAM)) + 'px';
        ta.classList.toggle('terpangkas', !disunting && isi > DIAM + 2);
      };
      pas(false);
      ta.addEventListener('input', function () { pas(true); });
      ta.addEventListener('focus', function () { pas(true); });
      ta.addEventListener('blur',  function () { pas(false); });
    });
  }

  function pasangTambahTanggal(akar) {
    $$('.tambah-tanggal', akar || document).forEach(function (tombol) {
      if (tombol.dataset.siap) return;
      tombol.dataset.siap = '1';
      tombol.addEventListener('click', function () {
        const sel    = tombol.parentElement;
        const contoh = sel.querySelector('input[type=date]');
        if (!contoh) return;
        const baru = document.createElement('input');
        baru.type      = 'date';
        baru.name      = contoh.name;
        baru.className = contoh.classList.contains('isi-unit')
          ? 'isi-unit tanggal' : 'v-unit tanggal';
        sel.insertBefore(baru, tombol);
        baru.focus();
        baru.dispatchEvent(new Event('input', { bubbles: true }));
      });
    });
  }

  function siapkanLembar() {
    const tubuh = $('#isiLembar');
    const form  = $('#formLembar');
    if (!tubuh || !form) return;

    const cetakan = $('#cetakanBaris');
    const status  = $('#statusUbah');
    let nomorBaru = 0;
    let kotor     = 0;

    function isiIdentitas(tr) {
      const pilih = $('.sel-kode', tr);
      if (!pilih) return;

      const data = (window.PETA_INDIKATOR || {})[pilih.value];
      const nonRenop = pilih.value.indexOf('NR.') === 0;

      const setTeks = (sel, isi) => {
        const el = $(sel, tr);
        if (el) el.innerHTML = '<div class="potong">' + isi + '</div>';
      };

      if (!data) {
        setTeks('.sel-indikator', '');
        setTeks('.sel-target', '');
        setTeks('.sel-pic', '');
        const pr = $('.sel-prioritas', tr);
        if (pr) pr.innerHTML = '';
        return;
      }

      setTeks('.sel-indikator', nonRenop
        ? '<i>Usulan di luar Renop, rumusan ditulis sendiri oleh unit</i>'
        : escHtml(data.indikator));
      setTeks('.sel-target', nonRenop ? '<i>ditetapkan unit</i>' : escHtml(data.target));
      setTeks('.sel-pic', nonRenop ? '(semua unit)' : escHtml(data.pic));

      const info = (window.KELAS_PRIORITAS || {})[data.prioritas]
                || { label: data.prioritas, kelas: 'pri-p3' };
      const pr = $('.sel-prioritas', tr);
      if (pr) pr.innerHTML = '<span class="lc ' + info.kelas + '">' + escHtml(data.prioritas) + '</span>';
    }

    function hitungTahunan(tr) {
      const sel = $('.sel-tahunan', tr);
      if (!sel) return;

      const angka = $$('.sel-tw', tr)
        .map((m) => (m.value.trim() === '' ? null : parseFloat(m.value)))
        .filter((v) => v !== null && !isNaN(v));

      if (!angka.length) { sel.textContent = '—'; return; }

      const cara = ($('.sel-cara', tr) || {}).value || tr.dataset.cara || '';
      const hasil = cara.toLowerCase().indexOf('kumulatif') === 0
        ? Math.max.apply(null, angka)
        : angka.reduce((a, b) => a + b, 0);

      sel.textContent = hasil.toLocaleString('id-ID', { maximumFractionDigits: 2 });
    }

    function escHtml(s) {
      const d = document.createElement('div');
      d.textContent = s == null ? '' : s;
      return d.innerHTML;
    }

    function tandaiBerubah(tr) {
      if (!tr.classList.contains('berubah')) {
        tr.classList.add('berubah');
        kotor++;
        perbaruiStatus();
      }
    }
    function perbaruiStatus() {
      if (!status) return;
      status.innerHTML = kotor === 0
        ? 'Belum ada perubahan'
        : '<b>' + kotor + ' baris</b> belum disimpan';
    }

    function nomoriUlang() {
      let n = 0;
      $$('tr[data-baris]', tubuh).forEach(function (tr) {
        if (tr.classList.contains('ditandai')) return;
        n++;
        const sel = $('.sel-no', tr);
        if (sel) sel.childNodes[0]
          ? (sel.childNodes[0].nodeValue = String(n))
          : (sel.textContent = String(n));
      });
      const tambah = $('#tambahBaris');
      const tambah2 = $('#tambahBaris2');
      const penuh = n >= (window.MAKS_BARIS || 100);
      [tambah, tambah2].forEach((b) => { if (b) b.classList.toggle('mati', penuh); });
    }

    function pasTinggi(ta) {
      ta.style.height = 'auto';
      ta.style.height = Math.max(38, ta.scrollHeight) + 'px';
      ta.classList.remove('terpangkas');
    }

    function siapkanBaris(tr) {
      pasangTambahTanggal(tr);

      $$('textarea', tr).forEach(function (ta) {
        pasTinggi(ta);
        ta.addEventListener('input', () => pasTinggi(ta));
        ta.addEventListener('focus', () => pasTinggi(ta));
        ta.addEventListener('blur',  () => pasTinggi(ta));
      });

      const pilih = $('.sel-kode', tr);
      if (pilih) pilih.addEventListener('change', () => isiIdentitas(tr));

      $$('.sel-tw', tr).forEach((m) => m.addEventListener('input', () => hitungTahunan(tr)));
      const cara = $('.sel-cara', tr);
      if (cara) cara.addEventListener('change', () => hitungTahunan(tr));

      tr.addEventListener('input',  () => tandaiBerubah(tr));
      tr.addEventListener('change', () => tandaiBerubah(tr));

      const hapus = $('.hapus-baris', tr);
      if (hapus) {
        hapus.addEventListener('click', function () {
          const id = tr.dataset.id;
          if (!id) {
            tr.remove();
            nomoriUlang();
            return;
          }
          if (!confirm('Hapus baris ini beserta seluruh item RAB-nya saat lembar disimpan?')) return;
          tr.classList.add('ditandai');
          $$('input, select, textarea', tr).forEach((m) => { m.disabled = true; });
          const tanda = document.createElement('input');
          tanda.type = 'hidden';
          tanda.name = 'hapus[]';
          tanda.value = id;
          tr.appendChild(tanda);
          tandaiBerubah(tr);
          nomoriUlang();
        });
      }
    }

    function tambahBaris() {
      if (!cetakan) return;
      const terpakai = $$('tr[data-baris]:not(.ditandai)', tubuh).length;
      if (terpakai >= (window.MAKS_BARIS || 100)) {
        alert('Jumlah baris sudah mencapai batas ' + (window.MAKS_BARIS || 100) + '. '
            + 'Bila unit Anda memang memerlukan lebih banyak, hubungi administrator '
            + 'untuk menaikkan batasnya.');
        return;
      }
      const sementara = document.createElement('tbody');
      sementara.innerHTML = cetakan.innerHTML.replace(/__N__/g, String(nomorBaru++));
      const tr = sementara.querySelector('tr');
      if (!tr) return;

      tubuh.appendChild(tr);
      siapkanBaris(tr);
      nomoriUlang();
      tandaiBerubah(tr);

      const tabelIni = tubuh.closest('table.xl');
      if (tabelIni && tabelIni.__terapkanKolom) { tabelIni.__terapkanKolom(); }

      const pilih = $('.sel-kode', tr);
      if (pilih) pilih.focus();
      tr.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    [$('#tambahBaris'), $('#tambahBaris2')].forEach(function (b) {
      if (b) b.addEventListener('click', tambahBaris);
    });

    $$('tr[data-baris]', tubuh).forEach(siapkanBaris);
    nomoriUlang();

    tubuh.addEventListener('keydown', function (ev) {
      if (ev.key !== 'Enter') return;
      const m = ev.target;
      if (m.tagName !== 'INPUT' || m.type !== 'number') return;

      ev.preventDefault();
      const td = m.closest('td');
      const tr = m.closest('tr');
      if (!td || !tr) return;

      const kolom = Array.prototype.indexOf.call(tr.children, td);
      let berikut = tr.nextElementSibling;
      while (berikut && berikut.classList.contains('ditandai')) {
        berikut = berikut.nextElementSibling;
      }
      if (!berikut) return;

      const sasaran = berikut.children[kolom];
      const isian = sasaran && sasaran.querySelector('input, select, textarea');
      if (isian) { isian.focus(); isian.select && isian.select(); }
    });

    document.addEventListener('keydown', function (ev) {
      if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 's') {
        ev.preventDefault();
        form.requestSubmit ? form.requestSubmit() : form.submit();
      }
    });

    let mengirim = false;
    form.addEventListener('submit', function () { mengirim = true; });
    window.addEventListener('beforeunload', function (ev) {
      if (kotor > 0 && !mengirim) { ev.preventDefault(); ev.returnValue = ''; }
    });
  }

  function pitaStatus(skor) {
    if (skor === null)  return { label: 'Belum dinilai', warna: 'abu' };
    if (skor >= 3.5)    return { label: 'Sangat Baik',   warna: 'hijau' };
    if (skor >= 2.5)    return { label: 'Baik',          warna: 'biru' };
    if (skor >= 1.5)    return { label: 'Cukup',         warna: 'kuning' };
    return { label: 'Kurang', warna: 'merah' };
  }

  function siapkanBiayaMonev() {
    const bacaRupiah = (teks) => {
      const bersih = String(teks).replace(/[^0-9,]/g, '').replace(',', '.');
      const n = parseFloat(bersih);
      return Number.isFinite(n) ? n : 0;
    };

    const rapikan = (teks) => {
      const bersih = String(teks).replace(/[^0-9,]/g, '');
      const pisah = bersih.split(',');
      const utuh = pisah[0].replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
      return pisah.length > 1 ? utuh + ',' + pisah.slice(1).join('').slice(0, 2) : utuh;
    };

    $$('input.monev-biaya').forEach(function (medan) {
      const kotak = medan.parentElement.querySelector('.monev-sisa');
      const pagu  = parseFloat(medan.dataset.pagu) || 0;

      function perbaruiSisa() {
        if (!kotak) return;
        const real = bacaRupiah(medan.value);
        const sisa = pagu - real;
        let kode = 'sisa', label = 'Sisa dana', nilai = sisa;
        if (real <= 0)                 { kode = 'belum'; }
        else if (Math.abs(sisa) < 0.005) { kode = 'pas'; label = 'Sesuai pagu'; }
        else if (sisa < 0)             { kode = 'kurang'; label = 'Kekurangan dana'; nilai = -sisa; }
        kotak.className = 'monev-sisa sisa-' + kode;
        $('.sisa-label', kotak).textContent = label;
        $('.sisa-nilai', kotak).textContent = kode === 'pas' ? '' : rupiah(nilai);
      }

      medan.addEventListener('input', function () {
        const dariKanan = medan.value.length - (medan.selectionStart || 0);
        medan.value = rapikan(medan.value);
        const posisi = Math.max(0, medan.value.length - dariKanan);
        try { medan.setSelectionRange(posisi, posisi); } catch (e) {}
        perbaruiSisa();
      });
    });
  }

  function siapkanMonev() {
    $$('tr[data-target]').forEach(function (baris) {
      const target  = parseFloat(baris.dataset.target);
      const cara    = (baris.dataset.cara || '').toLowerCase();
      const medan   = $$('input.realisasi', baris);
      const selCap  = $('.capaian', baris);
      const selSkor = $('.skor', baris);
      const selPita = $('.status-monev', baris);
      if (!medan.length || !selCap) return;

      function pasangPita(skor) {
        if (!selPita) return;
        const s = pitaStatus(skor);
        selPita.textContent = s.label;
        selPita.className = 'status-monev lc lc-' + s.warna;
      }

      function hitung() {
        const angka = medan
          .map((m) => (m.value.trim() === '' ? null : parseFloat(m.value)))
          .filter((v) => v !== null && !isNaN(v));

        if (!angka.length || !target) {
          selCap.textContent = '—';
          if (selSkor) { selSkor.textContent = '–'; selSkor.className = 'skor skor-titik skor-x'; }
          pasangPita(null);
          return;
        }
        const total = cara.indexOf('kumulatif') === 0
          ? Math.max.apply(null, angka)
          : angka.reduce((a, b) => a + b, 0);

        const p = total / target;
        selCap.textContent = (p * 100).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + '%';

        const skor = p >= 1 ? 4 : p >= 0.75 ? 3 : p >= 0.5 ? 2 : p >= 0.25 ? 1 : 0;
        if (selSkor) {
          selSkor.textContent = skor;
          selSkor.className = 'skor skor-titik skor-' + skor;
        }
        pasangPita(skor);
      }
      medan.forEach((m) => m.addEventListener('input', hitung));
    });
  }

  function siapkanUmum() {
    const ciut = $('#tombolCiut');
    const tata = $('#tataLetak');
    if (ciut && tata) {
      const perbaruiJudul = () => {
        ciut.title = tata.classList.contains('ringkas')
          ? 'Lebarkan menu'
          : 'Ciutkan menu agar tabel lebih lega';
      };
      perbaruiJudul();
      ciut.addEventListener('click', function () {
        const aktif = tata.classList.toggle('ringkas');
        try { localStorage.setItem('sirkat.ciut', aktif ? '1' : '0'); } catch (e) {}
        perbaruiJudul();
      });
    }

    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') $$('.tirai.buka').forEach((t) => t.classList.remove('buka'));
    });
    $$('.tirai').forEach(function (t) {
      t.addEventListener('click', function (ev) {
        if (ev.target === t) t.classList.remove('buka');
      });
    });

    $$('form[data-jaga]').forEach(function (f) {
      let kotor = false;
      f.addEventListener('input', () => { kotor = true; });
      f.addEventListener('submit', () => { kotor = false; });
      window.addEventListener('beforeunload', function (ev) {
        if (kotor) { ev.preventDefault(); ev.returnValue = ''; }
      });
    });

    $$('.notif-ok').forEach(function (n) {
      if (!n.querySelector('.tutup')) return;
      setTimeout(() => { n.style.transition = 'opacity .4s'; n.style.opacity = '0';
                         setTimeout(() => n.remove(), 400); }, 6000);
    });
  }

  function siapkanPutusKomite() {
    const form = $('#formPutus');
    if (!form) return;
    const token = (form.querySelector('input[name="_csrf"]') || {}).value || '';

    function selaraskan(programId, hasil) {
      $$('.putus[data-program="' + programId + '"]').forEach(function (sel) {
        sel.dataset.status = hasil.status;
        const lencana = $('.putus-lencana', sel);
        if (lencana) {
          lencana.className   = 'lc lc-' + hasil.warna + ' putus-lencana';
          lencana.textContent = hasil.label;
        }
        $$('.putus-tombol .btn', sel).forEach(function (b) {
          const aktif = b.dataset.status === hasil.status;
          b.classList.toggle('aktif', aktif);
          b.setAttribute('aria-pressed', aktif ? 'true' : 'false');
        });
      });

      $$('[data-lencana="' + programId + '"] .lc').forEach(function (l) {
        l.className   = 'lc lc-' + hasil.warna;
        l.textContent = hasil.label;
      });

      if (typeof hasil.catatan === 'string') {
        $$('[data-keputusan="' + programId + '"]').forEach(function (c) {
          const teks = hasil.catatan.trim();
          if (teks) {
            c.textContent = teks;
            c.title = teks;
          } else {
            c.innerHTML = '<span class="lemah">belum ada catatan</span>';
            c.removeAttribute('title');
          }
        });
        $$('.putus[data-program="' + programId + '"]').forEach(function (s) {
          s.dataset.catatan = hasil.catatan.trim();
        });
      }

      const menu = $('.sisi-nav a[href*="h=komite"] .lencana');
      if (menu) {
        if (hasil.menunggu > 0) { menu.textContent = hasil.menunggu; }
        else { menu.remove(); }
      }
    }

    document.addEventListener('click', function (ev) {
      const tombol = ev.target.closest('.putus-tombol .btn');
      if (!tombol) return;
      ev.preventDefault();

      const sel = tombol.closest('.putus');
      if (!sel || sel.dataset.sibuk === '1') return;
      const status = tombol.dataset.status;

      let catatan = null;
      if (status === 'tolak') {
        catatan = window.prompt('Alasan penolakan (wajib diisi):', sel.dataset.catatan || '');
        if (catatan === null) { return; }
        if (!catatan.trim()) { alert('Alasan penolakan wajib diisi.'); return; }
      }

      sel.dataset.sibuk = '1';
      const data = new FormData();
      data.append('program_id', sel.dataset.program);
      data.append('status', status);
      if (catatan !== null) { data.append('catatan', catatan); }

      fetch(window.API_URL + '?aksi=putus_komite', {
        method: 'POST', body: data, credentials: 'same-origin',
        headers: { 'X-CSRF-Token': token }
      })
        .then((r) => r.json().then((j) => ({ ok: r.ok, j: j })))
        .then(function (hasil) {
          if (!hasil.ok || !hasil.j.ok) {
            alert(String(hasil.j.galat || hasil.j.pesan || 'Keputusan gagal disimpan.')
                  .replace(/<[^>]*>/g, ''));
            return;
          }
          if (catatan !== null) { sel.dataset.catatan = catatan.trim(); }
          selaraskan(sel.dataset.program, hasil.j);
        })
        .catch(function () {
          alert('Tidak dapat menghubungi peladen. Muat ulang halaman lalu ulangi.');
        })
        .then(function () { delete sel.dataset.sibuk; });
    });
  }

  function siapkanSaranKomite() {
    const tirai = $('#tiraiSaran');
    if (!tirai) return;
    const kotak  = $('#saranTeks');
    const cacah  = $('#saranCacah');
    const judul  = $('#saranProgram');
    const token  = ($('input[name="_csrf"]') || {}).value || '';
    let sasaran  = null;

    const hitung = () => { cacah.textContent = kotak.value.length.toLocaleString('id-ID'); };
    const tutup  = function () {
      tirai.classList.remove('buka');
      if (sasaran) { sasaran.querySelector('.saran-sunting').focus(); }
      sasaran = null;
    };

    kotak.addEventListener('input', hitung);
    $('#saranTutup').addEventListener('click', tutup);
    $('#saranBatal').addEventListener('click', tutup);
    tirai.addEventListener('click', function (ev) { if (ev.target === tirai) tutup(); });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && tirai.classList.contains('buka')) tutup();
    });

    document.addEventListener('click', function (ev) {
      const pensil = ev.target.closest('.saran-sunting');
      if (!pensil) return;
      ev.preventDefault();

      sasaran = pensil.closest('.saran');
      judul.textContent = sasaran.dataset.nama || '';

      const teks = $('.saran-teks', sasaran);
      kotak.value = teks.querySelector('.lemah') ? '' : (teks.getAttribute('title') || teks.innerText).trim();
      hitung();
      tirai.classList.add('buka');
      kotak.focus();
    });

    $('#saranSimpan').addEventListener('click', function () {
      if (!sasaran || sasaran.dataset.sibuk === '1') return;
      const sel = sasaran;
      sel.dataset.sibuk = '1';

      const data = new FormData();
      data.append('program_id', sel.dataset.program);
      data.append('teks', kotak.value);

      fetch(window.API_URL + '?aksi=simpan_saran', {
        method: 'POST', body: data, credentials: 'same-origin',
        headers: { 'X-CSRF-Token': token }
      })
        .then((r) => r.json().then((j) => ({ ok: r.ok, j: j })))
        .then(function (hasil) {
          if (!hasil.ok || !hasil.j.ok) {
            alert(String(hasil.j.galat || hasil.j.pesan || 'Saran gagal disimpan.')
                  .replace(/<[^>]*>/g, ''));
            return;
          }
          $$('.saran[data-program="' + sel.dataset.program + '"] .saran-teks')
            .forEach(function (t) {
              if (hasil.j.teks) {
                t.textContent = hasil.j.teks;
                t.setAttribute('title', hasil.j.teks);
              } else {
                t.innerHTML = '<span class="lemah">belum ada saran</span>';
                t.removeAttribute('title');
              }
            });
          tutup();
        })
        .catch(function () {
          alert('Tidak dapat menghubungi peladen. Muat ulang halaman lalu ulangi.');
        })
        .then(function () { delete sel.dataset.sibuk; });
    });
  }

  function siapkanCatatanKeputusan() {
    const tirai = $('#tiraiCatKep');
    if (!tirai) return;
    const kotak  = $('#catKepTeks');
    const cacah  = $('#catKepCacah');
    const judul  = $('#catKepProgram');
    const token  = ($('input[name="_csrf"]') || {}).value || '';
    let sasaran  = null;

    const hitung = () => { cacah.textContent = kotak.value.length.toLocaleString('id-ID'); };
    const tutup  = function () {
      tirai.classList.remove('buka');
      if (sasaran) { sasaran.querySelector('.catatan-sunting').focus(); }
      sasaran = null;
    };

    kotak.addEventListener('input', hitung);
    $('#catKepTutup').addEventListener('click', tutup);
    $('#catKepBatal').addEventListener('click', tutup);
    tirai.addEventListener('click', function (ev) { if (ev.target === tirai) tutup(); });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && tirai.classList.contains('buka')) tutup();
    });

    document.addEventListener('click', function (ev) {
      const pensil = ev.target.closest('.catatan-sunting');
      if (!pensil) return;
      ev.preventDefault();

      sasaran = pensil.closest('.catatan-kep');
      judul.textContent = sasaran.dataset.nama || '';
      const teks = $('[data-keputusan]', sasaran);
      kotak.value = teks.querySelector('.lemah') ? '' : (teks.getAttribute('title') || teks.innerText).trim();
      hitung();
      tirai.classList.add('buka');
      kotak.focus();
    });

    $('#catKepSimpan').addEventListener('click', function () {
      if (!sasaran || sasaran.dataset.sibuk === '1') return;
      const sel = sasaran;
      const id  = sel.dataset.program;
      sel.dataset.sibuk = '1';

      const data = new FormData();
      data.append('program_id', id);
      data.append('teks', kotak.value);

      fetch(window.API_URL + '?aksi=simpan_catatan', {
        method: 'POST', body: data, credentials: 'same-origin',
        headers: { 'X-CSRF-Token': token }
      })
        .then((r) => r.json().then((j) => ({ ok: r.ok, j: j })))
        .then(function (hasil) {
          if (!hasil.ok || !hasil.j.ok) {
            alert(String(hasil.j.galat || hasil.j.pesan || 'Catatan gagal disimpan.')
                  .replace(/<[^>]*>/g, ''));
            return;
          }
          const isi = hasil.j.teks || '';
          $$('[data-keputusan="' + id + '"]').forEach(function (t) {
            if (isi) {
              t.textContent = isi;
              t.setAttribute('title', isi);
            } else {
              t.innerHTML = '<span class="lemah">belum ada catatan</span>';
              t.removeAttribute('title');
            }
          });
          $$('.putus[data-program="' + id + '"]').forEach(function (s) {
            s.dataset.catatan = isi;
          });
          tutup();
        })
        .catch(function () {
          alert('Tidak dapat menghubungi peladen. Muat ulang halaman lalu ulangi.');
        })
        .then(function () { delete sel.dataset.sibuk; });
    });
  }

  function siapkanSuntingNarasi() {
    const MEDAN = {
      program:     'nrProgram',
      baseline:    'nrBaseline',
      mekanisme:   'nrMekanisme',
      kpi:         'nrKpi',
      pic_program: 'nrPic'
    };
    const token = ($('input[name="_csrf"]') || {}).value || '';

    const kunciData = (m) => 'f' + m.replace(/(^|_)([a-z])/g, (s, a, h) => h.toUpperCase());

    function tulis(tr, medan, isi) {
      const td = $('[data-medan="' + medan + '"]', tr);
      if (!td) return;
      const span = $('.nilai-medan', td);
      if (!span) return;
      span.textContent = isi || (medan === 'program' ? '(tanpa nama)' : '');
      if (isi) { span.setAttribute('title', isi); } else { span.removeAttribute('title'); }
    }

    const tirai = $('#tiraiNarasi');
    if (tirai) {
      let sasaran = null;
      const tutup = function () {
        tirai.classList.remove('buka');
        if (sasaran) { sasaran.focus(); }
        sasaran = null;
      };
      $('#narasiTutup').addEventListener('click', tutup);
      $('#narasiBatal').addEventListener('click', tutup);
      tirai.addEventListener('click', (ev) => { if (ev.target === tirai) tutup(); });

      document.addEventListener('click', function (ev) {
        const pensil = ev.target.closest('.sunting-narasi');
        if (!pensil) return;
        ev.preventDefault();
        sasaran = pensil;
        Object.keys(MEDAN).forEach(function (m) {
          $('#' + MEDAN[m]).value = pensil.dataset[kunciData(m)] || '';
        });
        tirai.classList.add('buka');
        $('#' + MEDAN.program).focus();
      });

      $('#narasiSimpan').addEventListener('click', function () {
        if (!sasaran) return;
        const pensil = sasaran;
        const sel = pensil.closest('td');
        if (sel.dataset.sibuk === '1') return;
        sel.dataset.sibuk = '1';

        const data = new FormData();
        data.append('program_id', pensil.dataset.programId);
        Object.keys(MEDAN).forEach((m) => data.append(m, $('#' + MEDAN[m]).value));

        fetch(window.API_URL + '?aksi=simpan_narasi', {
          method: 'POST', body: data, credentials: 'same-origin',
          headers: { 'X-CSRF-Token': token }
        })
          .then((r) => r.json().then((j) => ({ ok: r.ok, j: j })))
          .then(function (hasil) {
            if (!hasil.ok || !hasil.j.ok) {
              alert(String(hasil.j.galat || hasil.j.pesan || 'Narasi gagal disimpan.')
                    .replace(/<[^>]*>/g, ''));
              return;
            }
            const tr = pensil.closest('tr');
            Object.keys(hasil.j.medan).forEach(function (m) {
              tulis(tr, m, hasil.j.medan[m]);
              pensil.dataset[kunciData(m)] = hasil.j.medan[m];
            });
            tutup();
          })
          .catch(function () {
            alert('Tidak dapat menghubungi peladen. Muat ulang halaman lalu ulangi.');
          })
          .then(function () { delete sel.dataset.sibuk; });
      });
    }

    const tirai2 = $('#tiraiAktivitas');
    if (tirai2) {
      let sasaran2 = null;
      const tutup2 = function () {
        tirai2.classList.remove('buka');
        if (sasaran2) { sasaran2.focus(); }
        sasaran2 = null;
      };
      $('#aktTutup').addEventListener('click', tutup2);
      $('#aktBatal').addEventListener('click', tutup2);
      tirai2.addEventListener('click', (ev) => { if (ev.target === tirai2) tutup2(); });

      document.addEventListener('click', function (ev) {
        const pensil = ev.target.closest('.sunting-aktivitas');
        if (!pensil) return;
        ev.preventDefault();
        sasaran2 = pensil;
        const teks = $('.nilai-aktivitas', pensil.closest('.aktivitas-rab'));
        $('#aktTeks').value = (teks ? teks.textContent : '').trim();
        let tr = pensil.closest('tr');
        while (tr && !tr.classList.contains('awal-program')) { tr = tr.previousElementSibling; }
        const nm = tr ? $('[data-medan="program"] .nilai-medan', tr) : null;
        $('#aktProgram').textContent = nm ? nm.textContent.trim() : '';
        tirai2.classList.add('buka');
        $('#aktTeks').focus();
      });

      $('#aktSimpan').addEventListener('click', function () {
        if (!sasaran2) return;
        const pensil = sasaran2;
        const blok = pensil.closest('.aktivitas-rab');
        if (blok.dataset.sibuk === '1') return;
        blok.dataset.sibuk = '1';

        const data = new FormData();
        data.append('item_id', pensil.dataset.item);
        data.append('teks', $('#aktTeks').value);

        fetch(window.API_URL + '?aksi=simpan_aktivitas', {
          method: 'POST', body: data, credentials: 'same-origin',
          headers: { 'X-CSRF-Token': token }
        })
          .then((r) => r.json().then((j) => ({ ok: r.ok, j: j })))
          .then(function (hasil) {
            if (!hasil.ok || !hasil.j.ok) {
              alert(String(hasil.j.galat || hasil.j.pesan || 'Aktivitas gagal disimpan.')
                    .replace(/<[^>]*>/g, ''));
              return;
            }
            const teks = $('.nilai-aktivitas', blok);
            if (teks) { teks.textContent = hasil.j.teks; }
            tutup2();
          })
          .catch(function () {
            alert('Tidak dapat menghubungi peladen. Muat ulang halaman lalu ulangi.');
          })
          .then(function () { delete blok.dataset.sibuk; });
      });
    }

    document.addEventListener('keydown', function (ev) {
      if (ev.key !== 'Escape') return;
      if (tirai  && tirai.classList.contains('buka'))  { $('#narasiBatal').click(); }
      if (tirai2 && tirai2.classList.contains('buka')) { $('#aktBatal').click(); }
    });
  }

  function siapkanLaporan() {
    const tirai = $('#tiraiLaporan');
    if (!tirai) return;

    const token    = ($('input[name="_csrf"]') || {}).value || '';
    const tautan   = $('#lapTautan');
    const tanggal  = $('#lapTanggal');
    const tglKet   = $('#lapTanggalKet');
    const akar     = $('#lapAkar');
    const akarBar  = $('#lapAkarBaris');
    const lencana  = $('#lapStatus');
    const ket      = $('#lapStatusKet');
    const acuan    = $('#lapAcuan');
    const judul    = $('#lapProgram');
    const simpan   = $('#lapSimpan');
    let sasaran = null;

    const hariIni = tirai.dataset.hariIni || '';

    let isoTanggal = '';
    let sudahLapor = false;

    const tglId = (s) => {
      if (!s) return '';
      const b = ['Januari','Februari','Maret','April','Mei','Juni','Juli',
                 'Agustus','September','Oktober','November','Desember'];
      const [t, m, h] = s.split('-');
      return Number(h) + ' ' + b[Number(m) - 1] + ' ' + t;
    };

    function hitungStatus(batas, unggah) {
      if (!unggah) return { kode: 'belum', label: 'Belum dilaporkan', warna: 'abu' };
      if (!batas)  return { kode: 'tanpa_acuan', label: 'Tanpa acuan tanggal', warna: 'biru' };
      const hari = Math.round((Date.parse(unggah) - Date.parse(batas)) / 86400000);
      if (hari <= 0) return { kode: 'tepat', label: 'Tepat waktu', warna: 'hijau', hari: hari };
      return { kode: 'terlambat', label: 'Terlambat ' + hari + ' hari', warna: 'merah', hari: hari };
    }

    function perbarui() {
      const batas     = sasaran ? (sasaran.dataset.batas || '')  : '';
      const tersimpan = sasaran ? (sasaran.dataset.unggah || '') : '';
      const adaTautan = tautan.value.trim() !== '';
      sudahLapor = tersimpan !== '';

      isoTanggal = !adaTautan ? '' : (sudahLapor ? tersimpan : hariIni);

      tanggal.value = isoTanggal ? tglId(isoTanggal) : '—';
      tglKet.textContent = !adaTautan
        ? 'Tanggal dicatat sendiri begitu tautan laporan diisi dan disimpan.'
        : (sudahLapor
            ? 'Tercatat saat laporan ini pertama kali disimpan; membetulkan '
              + 'tautan tidak menggesernya.'
            : 'Terisi sendiri dari tanggal sistem. Dicatat saat Anda menekan Simpan.');

      const st = hitungStatus(batas, isoTanggal);

      const tampil = (!sudahLapor && st.kode === 'tepat')
        ? { kode: 'belum', label: 'Belum dilaporkan', warna: 'abu' }
        : st;

      lencana.className = 'lc lc-' + tampil.warna;
      lencana.textContent = tampil.label;

      if (tampil.kode === 'tanpa_acuan') {
        ket.textContent = 'Program ini belum punya tanggal pelaksanaan, '
                        + 'jadi keterlambatannya tidak dapat dinilai.';
      } else if (tampil.kode === 'terlambat') {
        ket.textContent = sudahLapor
          ? 'Melewati tanggal pelaksanaan terakhir.'
          : 'Bila disimpan hari ini, laporan ini terlambat ' + st.hari + ' hari.';
      } else if (tampil.kode === 'tepat') {
        ket.textContent = 'Diunggah pada atau sebelum tanggal pelaksanaan terakhir.';
      } else {
        ket.textContent = '';
      }

      akarBar.hidden = tampil.kode !== 'terlambat';
      if (tampil.kode === 'terlambat') { akar.setAttribute('required', 'required'); }
      else { akar.removeAttribute('required'); }
    }

    const tutup = function () {
      tirai.classList.remove('buka');
      if (sasaran) { $('.laporan-buka', sasaran).focus(); }
      sasaran = null;
    };
    $('#lapTutup').addEventListener('click', tutup);
    $('#lapBatal').addEventListener('click', tutup);
    tirai.addEventListener('click', (ev) => { if (ev.target === tirai) tutup(); });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && tirai.classList.contains('buka')) tutup();
    });
    tautan.addEventListener('input', perbarui);
    tautan.addEventListener('change', perbarui);

    document.addEventListener('click', function (ev) {
      const tombol = ev.target.closest('.laporan-buka');
      if (!tombol) return;
      sasaran = tombol.closest('.laporan');

      judul.textContent = sasaran.dataset.nama || '';
      tautan.value  = sasaran.dataset.tautan || '';
      akar.value    = sasaran.dataset.akar   || '';

      const batas = sasaran.dataset.batas || '';
      acuan.textContent = batas
        ? 'Acuan keterlambatan: tanggal pelaksanaan terakhir ' + tglId(batas) + '.'
        : 'Program ini belum punya tanggal pelaksanaan.';

      const boleh = sasaran.dataset.boleh === '1';
      [tautan, akar].forEach((el) => { el.readOnly = !boleh; });
      simpan.hidden = !boleh;

      perbarui();
      tirai.classList.add('buka');
      if (boleh) tautan.focus();
    });

    simpan.addEventListener('click', function () {
      if (!sasaran || sasaran.dataset.sibuk === '1') return;
      const sel = sasaran;
      sel.dataset.sibuk = '1';

      const data = new FormData();
      data.append('program_id', sel.dataset.program);
      data.append('tautan', tautan.value);
      data.append('akar_masalah', akar.value);

      fetch(window.API_URL + '?aksi=simpan_laporan', {
        method: 'POST', body: data, credentials: 'same-origin',
        headers: { 'X-CSRF-Token': token }
      })
        .then((r) => r.json().then((j) => ({ ok: r.ok, j: j })))
        .then(function (hasil) {
          if (!hasil.ok || !hasil.j.ok) {
            alert(String(hasil.j.galat || hasil.j.pesan || 'Laporan gagal disimpan.')
                  .replace(/<[^>]*>/g, ''));
            return;
          }
          const st  = hasil.j.status;
          const row = hasil.j.laporan || {};
          sel.dataset.tautan = row.tautan || '';
          sel.dataset.unggah = row.tanggal_unggah || '';
          sel.dataset.akar   = row.akar_masalah || '';

          const lc = $('.laporan-status', sel);
          lc.className = 'lc lc-' + st.warna + ' laporan-status';
          lc.textContent = st.label;

          let a = $('.laporan-tautan', sel);
          if (sel.dataset.tautan) {
            if (!a) {
              a = document.createElement('a');
              a.className = 'laporan-tautan kecil';
              a.target = '_blank'; a.rel = 'noopener';
              a.textContent = 'buka berkas';
              sel.appendChild(a);
            }
            a.href = sel.dataset.tautan;
          } else if (a) {
            a.remove();
          }
          tutup();
        })
        .catch(function () {
          alert('Tidak dapat menghubungi peladen. Muat ulang halaman lalu ulangi.');
        })
        .then(function () { delete sel.dataset.sibuk; });
    });
  }

  function aturBekuLembar(tabel) {
    tabel = tabel || $('table.xl');
    if (!tabel) return;
    // getBoundingClientRect() memakai piksel layar; bagi dengan skala tampilan (CSS zoom pada <html>)
    const skala = parseFloat(getComputedStyle(document.documentElement).zoom) || 1;
    const lebar = function (sel) {
      const el = $(sel, tabel);
      return el && el.style.display !== 'none' ? el.getBoundingClientRect().width / skala : 0;
    };
    const no   = lebar('thead tr.kepala th.beku');
    const kode = lebar('thead tr.kepala th.beku-kode');
    tabel.style.setProperty('--kiri-kode', no + 'px');
    tabel.style.setProperty('--kiri-program', (no + kode) + 'px');
  }

  function siapkanPilihKolom() {
    const tabel = $('table.xl');
    const tombol = $('#tombolKolom');
    const panel  = $('#panelKolom');
    const daftar = $('#daftarKolom');
    if (!tabel || !tombol || !panel || !daftar) return;

    const kepala = $('thead tr.kepala', tabel);
    if (!kepala) return;
    const judul = $$('th', kepala);
    const n = judul.length;
    const kolom = $$('colgroup col', tabel);

    const terkunci = new Set([1, n]);

    const petaRentang = (baris) => {
      const hasil = [];
      let i = 1;
      $$('th,td', baris).forEach(function (sel) {
        const lebar = parseInt(sel.getAttribute('colspan') || '1', 10);
        hasil.push({ sel: sel, dari: i, sampai: i + lebar - 1, asli: lebar });
        i += lebar;
      });
      return hasil;
    };
    const barisRentang = [];
    const grup = $('thead tr.grup', tabel);
    if (grup) barisRentang.push(petaRentang(grup));
    $$('tfoot tr', tabel).forEach((tr) => barisRentang.push(petaRentang(tr)));

    const KUNCI = 'sirkat.kolom.lembar';
    let sembunyi = new Set();
    try {
      const simpan = JSON.parse(localStorage.getItem(KUNCI) || '[]');
      if (Array.isArray(simpan)) {
        sembunyi = new Set(simpan.filter((x) => Number.isInteger(x) && x >= 1 && x <= n));
      }
    } catch (e) { }
    terkunci.forEach((k) => sembunyi.delete(k));

    function terapkan() {
      for (let i = 1; i <= n; i++) {
        const tutup = sembunyi.has(i);
        if (kolom[i - 1]) kolom[i - 1].style.display = tutup ? 'none' : '';
        if (judul[i - 1]) judul[i - 1].style.display = tutup ? 'none' : '';
      }
      $$('tbody tr', tabel).forEach(function (tr) {
        const sel = tr.children;
        for (let i = 1; i <= n && i <= sel.length; i++) {
          sel[i - 1].style.display = sembunyi.has(i) ? 'none' : '';
        }
      });
      barisRentang.forEach(function (baris) {
        baris.forEach(function (r) {
          let tampak = 0;
          for (let i = r.dari; i <= r.sampai; i++) { if (!sembunyi.has(i)) tampak++; }
          if (tampak === 0) { r.sel.style.display = 'none'; return; }
          r.sel.style.display = '';
          if (r.asli > 1 || tampak > 1) r.sel.setAttribute('colspan', String(tampak));
        });
      });

      let kolomTampak = 0;
      for (let i = 1; i <= n; i++) { if (!sembunyi.has(i)) kolomTampak++; }

      $$('tfoot tr', tabel).forEach(function (tr) {
        const nilai = $('[data-total-nilai]', tr);
        if (!nilai) return;
        nilai.style.display = '';
        nilai.setAttribute('colspan', '1');

        const sel = [...tr.children];
        const penutup = sel[sel.length - 1];
        if (penutup === nilai) return;

        let dipakai = 0;
        sel.forEach(function (s) {
          if (s === penutup || s.style.display === 'none') return;
          dipakai += parseInt(s.getAttribute('colspan') || '1', 10);
        });
        const sisa = kolomTampak - dipakai;
        if (sisa <= 0) { penutup.style.display = 'none'; return; }
        penutup.style.display = '';
        penutup.setAttribute('colspan', String(sisa));
      });

      const tutupBanyak = sembunyi.size;
      $('#cacahKolom').textContent = tutupBanyak ? '(' + tutupBanyak + ' disembunyikan)' : '';
      try { localStorage.setItem(KUNCI, JSON.stringify([...sembunyi])); } catch (e) {}
      aturBekuLembar(tabel);
    }

    tabel.__terapkanKolom = terapkan;

    judul.forEach(function (th, k) {
      const i = k + 1;
      const nama = (th.textContent || '').replace(/\s+/g, ' ').trim() || 'Kolom ' + i;
      const lab = document.createElement('label');
      lab.className = 'cek-kolom' + (terkunci.has(i) ? ' terkunci' : '');
      const c = document.createElement('input');
      c.type = 'checkbox';
      c.checked = !sembunyi.has(i);
      c.disabled = terkunci.has(i);
      c.addEventListener('change', function () {
        if (c.checked) sembunyi.delete(i); else sembunyi.add(i);
        terapkan();
      });
      lab.appendChild(c);
      lab.appendChild(document.createTextNode(nama));
      daftar.appendChild(lab);
    });

    tombol.addEventListener('click', function (ev) {
      ev.stopPropagation();
      panel.hidden = !panel.hidden;
    });
    panel.addEventListener('click', (ev) => ev.stopPropagation());
    document.addEventListener('click', function () { panel.hidden = true; });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') panel.hidden = true;
    });

    const semua = $('#kolomSemua');
    if (semua) semua.addEventListener('click', function () {
      sembunyi.clear();
      $$('input[type=checkbox]', daftar).forEach((c) => { c.checked = true; });
      terapkan();
    });

    terapkan();
  }

  function siapkanPohonSbm() {
    const pohon = $('#pohonSbm');
    if (!pohon) return;
    const KUNCI = 'sirkat.pohonSbm';
    const semua = () => $$('details[data-kunci]', pohon);

    if (pohon.dataset.paksaBuka !== '1') {
      let terbuka = [];
      try { terbuka = JSON.parse(localStorage.getItem(KUNCI) || '[]'); } catch (e) { }
      const set = new Set(terbuka);
      semua().forEach(function (d) { if (set.has(d.dataset.kunci)) d.open = true; });
    }

    const simpan = function () {
      if (pohon.dataset.paksaBuka === '1') return;
      try {
        localStorage.setItem(KUNCI, JSON.stringify(semua().filter((d) => d.open).map((d) => d.dataset.kunci)));
      } catch (e) { }
    };
    pohon.addEventListener('toggle', simpan, true);

    $$('[data-pohon]').forEach(function (b) {
      b.addEventListener('click', function () {
        const buka = b.dataset.pohon === 'buka';
        semua().forEach(function (d) { d.open = buka; });
        simpan();
      });
    });
  }

  function siapkanPosisiGulir() {
    const KUNCI = 'sirkat.posisiGulir';
    const WADAH = '.lembar, .tabel-bungkus';
    const halaman = () => location.pathname + '?h=' + (new URLSearchParams(location.search).get('h') || '');
    let jangan = false;

    document.addEventListener('change', function (ev) {
      if (ev.target.matches && ev.target.matches('.pilih-unit')) jangan = true;
    });

    window.addEventListener('pagehide', function () {
      try {
        if (jangan) { sessionStorage.removeItem(KUNCI); return; }
        sessionStorage.setItem(KUNCI, JSON.stringify({
          halaman: halaman(),
          x: window.scrollX,
          y: window.scrollY,
          kotak: $$(WADAH).map((el) => [el.scrollLeft, el.scrollTop]),
          waktu: Date.now()
        }));
      } catch (e) { }
    });

    let d = null;
    try {
      d = JSON.parse(sessionStorage.getItem(KUNCI) || 'null');
      sessionStorage.removeItem(KUNCI);
    } catch (e) { return; }
    if (!d || d.halaman !== halaman() || Date.now() - d.waktu > 120000) return;

    const jangkar = location.hash.length > 1
      && document.getElementById(decodeURIComponent(location.hash.slice(1)));

    let disentuh = false;
    ['wheel', 'touchstart', 'keydown', 'mousedown'].forEach(function (t) {
      window.addEventListener(t, function () { disentuh = true; }, { once: true, passive: true });
    });

    const terapkan = function () {
      if (disentuh) return;
      $$(WADAH).forEach(function (el, i) {
        const k = d.kotak && d.kotak[i];
        if (k) { el.scrollLeft = k[0]; el.scrollTop = k[1]; }
      });
      if (!jangkar) window.scrollTo(d.x, d.y);
    };
    terapkan();
    requestAnimationFrame(terapkan);
    window.addEventListener('load', terapkan, { once: true });

    if (!jangkar && d.y > 80) {
      const pesan = $$('main.isi > .notif');
      if (pesan.length) {
        const apung = document.createElement('div');
        apung.className = 'pesan-apung';
        apung.setAttribute('role', 'status');
        pesan.forEach((n) => apung.appendChild(n));
        document.body.appendChild(apung);
      }
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    siapkanFormProgram();
    siapkanTargetTahunan();
    pasangTambahTanggal();
    siapkanTelaahKomite();
    siapkanLembar();
    siapkanFormRab();
    siapkanMonev();
    siapkanBiayaMonev();
    siapkanPutusKomite();
    siapkanSaranKomite();
    siapkanCatatanKeputusan();
    siapkanSuntingNarasi();
    siapkanLaporan();
    siapkanPilihKolom();
    aturBekuLembar();
    siapkanUmum();
    siapkanPohonSbm();
    siapkanPosisiGulir();
  });
})();

/* Cegah kirim ganda: menekan tombol simpan berulang kali tidak menggandakan data. */
document.addEventListener('submit', function (ev) {
  var f = ev.target;
  if (ev.defaultPrevented || !f || String(f.getAttribute('method') || '').toLowerCase() !== 'post' || f.target === '_blank') return;
  var kini = Date.now();
  if (f.dataset.dikirim && kini - Number(f.dataset.dikirim) < 8000) { ev.preventDefault(); return; }
  f.dataset.dikirim = String(kini);
});
