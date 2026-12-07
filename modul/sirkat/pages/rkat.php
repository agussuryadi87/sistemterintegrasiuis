<?php

$periode = periode_aktif();
$unitAkt = unit_aktif();

if (!$periode) {
    echo '<div class="notif notif-galat"><div>Belum ada periode anggaran aktif.</div></div>';
    return;
}
if (!$unitAkt) {
    echo '<div class="notif notif-warn"><div>Pilih unit perencana terlebih dahulu pada kotak di kanan atas.</div></div>';
    return;
}

$dok       = dokumen_unit((int) $periode['id'], (int) $unitAkt);
$dokId     = (int) $dok['id'];
$unit      = unit_get((int) $unitAkt);
$subjudul  = $unit['nama'] . ' · ' . label_periode($periode);
$bolehEdit = boleh_sunting($dok);
$aksi      = $_GET['aksi'] ?? 'lembar';

$indikator = indikator_unit((int) $unitAkt);
$kodeSah   = array_column($indikator, 'kode');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$bolehEdit) {
        flash(alasan_tolak_sunting($dok), 'galat');
        redirect(base_url('index.php?h=rkat'));
    }

    $op = $_POST['op'] ?? '';

    if (in_array($op, ['impor_unggah', 'impor_terapkan', 'impor_batal'], true)) {
        require_once __DIR__ . '/../lib/rkat_excel.php';
        $keImpor = base_url('index.php?h=rkat&aksi=impor');

        if ($op === 'impor_batal') {
            unset($_SESSION['impor_rkat']);
            flash('Impor dibatalkan. Tidak ada data yang diubah.');
            redirect($keImpor);
        }

        if ($op === 'impor_unggah') {
            $f = $_FILES['berkas'] ?? null;
            if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $kode = $f['error'] ?? UPLOAD_ERR_NO_FILE;
                flash($kode === UPLOAD_ERR_NO_FILE ? 'Pilih berkas Excel terlebih dahulu.'
                    : (in_array($kode, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                        ? 'Berkas terlalu besar.' : 'Berkas gagal diunggah, silakan ulangi.'), 'galat');
                redirect($keImpor);
            }
            if (strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION)) !== 'xlsx') {
                flash('Gunakan berkas Excel berformat <b>.xlsx</b> (hasil tombol Ekspor Excel).', 'galat');
                redirect($keImpor);
            }
            if ((int) $f['size'] > 20 * 1024 * 1024) {
                flash('Berkas lebih dari 20 MB.', 'galat');
                redirect($keImpor);
            }
            try {
                $dokPenuh = dokumen_get($dokId);
                $rencana  = xl_impor_baca($f['tmp_name'], $dokPenuh, $kodeSah);
                $rencana['nama_berkas'] = mb_substr(basename((string) $f['name']), 0, 120);
                $_SESSION['impor_rkat'] = $rencana;
                catat_log('impor_pratinjau', 'rkat', $dokId, $rencana['nama_berkas']);
            } catch (Throwable $e) {
                flash('Berkas tidak dapat diimpor: ' . e($e->getMessage()), 'galat');
            }
            redirect($keImpor);
        }

        $rencana = $_SESSION['impor_rkat'] ?? null;
        if (!$rencana || (int) $rencana['dok_id'] !== $dokId) {
            flash('Pratinjau impor tidak ditemukan atau milik unit lain. Unggah ulang berkasnya.', 'galat');
            redirect($keImpor);
        }
        if (time() - (int) $rencana['dibuat'] > 2 * 3600) {
            unset($_SESSION['impor_rkat']);
            flash('Pratinjau sudah lebih dari 2 jam. Unggah ulang berkasnya supaya memakai data terbaru.', 'galat');
            redirect($keImpor);
        }
        try {
            $h = xl_impor_terapkan($rencana, dokumen_get($dokId));
            unset($_SESSION['impor_rkat']);
            flash(sprintf('Impor berhasil. Program: <b>%d</b> ditambahkan, <b>%d</b> diperbarui. '
                . 'Item biaya: <b>%d</b> ditambahkan, <b>%d</b> diperbarui, <b>%d</b> dihapus.',
                $h['program_tambah'], $h['program_ubah'], $h['item_tambah'], $h['item_ubah'], $h['item_hapus']));
        } catch (Throwable $e) {
            error_log('Impor Excel gagal: ' . $e->getMessage());
            flash('Impor gagal dan seluruh perubahan dibatalkan; data tetap seperti semula. '
                . 'Keterangan: ' . e($e->getMessage()), 'galat');
            redirect($keImpor);
        }
        redirect(base_url('index.php?h=rkat'));
    }

    $angka = function ($v) {
        $v = trim((string) $v);
        return $v === '' ? null : (float) str_replace(',', '.', $v);
    };

    $jam = function ($v) use ($angka) {
        $n = $angka($v);
        return ($n === null || $n < 0) ? null : $n;
    };

    $rangkum = function (array $d) use ($angka, $jam): array {
        return [
            'kode_renop'         => trim($d['kode_renop'] ?? ''),
            'program'            => trim($d['program'] ?? ''),
            'justifikasi'        => trim($d['justifikasi'] ?? ''),
            'mekanisme'          => trim($d['mekanisme'] ?? ''),
            'analisis_risiko'    => trim($d['analisis_risiko'] ?? ''),
            'status_program'     => in_array($d['status_program'] ?? '', STATUS_PROGRAM, true)
                                    ? $d['status_program'] : 'Program Baru',
            'baseline'           => trim($d['baseline'] ?? ''),
            'indikator_keluaran' => trim($d['indikator_keluaran'] ?? ''),
            'kpi'                => trim($d['kpi'] ?? ''),
            'satuan'             => in_array($d['satuan'] ?? '', SATUAN_TARGET, true) ? $d['satuan'] : '',
            'tw1'                => $angka($d['tw1'] ?? ''),
            'tw2'                => $angka($d['tw2'] ?? ''),
            'tw3'                => $angka($d['tw3'] ?? ''),
            'tw4'                => $angka($d['tw4'] ?? ''),
            'lama_jam'           => $jam($d['lama_jam'] ?? ''),
        ];
    };

    $tanggalDari = static function (array $d): array {
        $t = $d['tanggal'] ?? [];
        return is_array($t) ? $t : [];
    };

    if ($op === 'simpan_lembar') {
        $dihapus = 0; $diubah = 0; $ditambah = 0; $ditolak = [];

        foreach ($_POST['hapus'] ?? [] as $id) {
            $id = (int) $id;
            if ((int) val('SELECT rkat_id FROM sirkat_rkat_program WHERE id = ?', [$id], 0) === $dokId) {
                q('DELETE FROM sirkat_rkat_program WHERE id = ?', [$id]);
                $dihapus++;
            }
        }

        foreach ($_POST['p'] ?? [] as $id => $d) {
            $id  = (int) $id;
            $lama = row('SELECT rkat_id, kode_renop FROM sirkat_rkat_program WHERE id = ?', [$id]);
            if (!$lama || (int) $lama['rkat_id'] !== $dokId) {
                continue;
            }
            $data = $rangkum((array) $d);
            $sah = in_array($data['kode_renop'], $kodeSah, true)
                || $data['kode_renop'] === $lama['kode_renop'];
            if (!$sah) {
                $ditolak[] = $data['kode_renop'] ?: '(kosong)';
                continue;
            }
            update('sirkat_rkat_program', $data, 'id = ?', [$id]);
            simpan_tanggal_program($id, $tanggalDari((array) $d));
            $diubah++;
        }

        $jml = (int) val('SELECT COUNT(*) FROM sirkat_rkat_program WHERE rkat_id = ?', [$dokId], 0);
        foreach ($_POST['baru'] ?? [] as $d) {
            $data = $rangkum((array) $d);
            if ($data['kode_renop'] === '') {
                continue;
            }
            if (!in_array($data['kode_renop'], $kodeSah, true)) {
                $ditolak[] = $data['kode_renop'];
                continue;
            }
            if ($jml >= MAX_PROGRAM_PER_UNIT) {
                $ditolak[] = 'melebihi batas ' . MAX_PROGRAM_PER_UNIT . ' baris';
                break;
            }
            $data['rkat_id'] = $dokId;
            $data['urut']    = urut_berikutnya($dokId);
            $idBaru = insert('sirkat_rkat_program', $data);
            simpan_tanggal_program($idBaru, $tanggalDari((array) $d));
            $jml++; $ditambah++;
        }

        perbarui_kode_program($dokId);
        catat_log('simpan_lembar', 'rkat', $dokId,
                  "tambah:$ditambah ubah:$diubah hapus:$dihapus");

        $pesan = [];
        if ($ditambah) $pesan[] = "<b>$ditambah</b> baris ditambahkan";
        if ($diubah)   $pesan[] = "<b>$diubah</b> baris diperbarui";
        if ($dihapus)  $pesan[] = "<b>$dihapus</b> baris dihapus";
        flash($pesan ? ('Lembar tersimpan: ' . implode(', ', $pesan) . '.') : 'Tidak ada perubahan untuk disimpan.');

        if ($ditolak) {
            flash('Kode Renop berikut ditolak karena bukan penugasan unit ini: '
                . e(implode(', ', array_unique($ditolak))) . '.', 'galat');
        }
        redirect(base_url('index.php?h=rkat'));
    }

    if ($op === 'simpan') {
        $id   = (int) ($_POST['id'] ?? 0);
        $data = $rangkum($_POST);

        $data['bukti'] = trim((string) ($_POST['bukti'] ?? ''));
        $data['pic_program'] = mb_substr(trim((string) ($_POST['pic_program'] ?? '')), 0, 190);
        $data['sumber_dana'] = in_array($_POST['sumber_dana'] ?? '', SUMBER_DANA, true)
            ? $_POST['sumber_dana'] : SUMBER_DANA[0];
        $data['cara_akumulasi'] = array_key_exists($_POST['cara_akumulasi'] ?? '', CARA_AKUMULASI)
            ? $_POST['cara_akumulasi'] : 'Jumlah (akumulasi TW)';

        if (!in_array($data['kode_renop'], $kodeSah, true)) {
            flash('Kode Renop <b>' . e($data['kode_renop']) . '</b> bukan penugasan unit ini.', 'galat');
            redirect(base_url('index.php?h=rkat&aksi=form' . ($id ? '&id=' . $id : '')));
        }

        if ($id > 0) {
            if ((int) val('SELECT rkat_id FROM sirkat_rkat_program WHERE id = ?', [$id], 0) !== $dokId) {
                flash('Program tidak ditemukan pada dokumen ini.', 'galat');
                redirect(base_url('index.php?h=rkat'));
            }
            update('sirkat_rkat_program', $data, 'id = ?', [$id]);
            catat_log('ubah_program', 'rkat_program', $id, $data['kode_renop']);
            flash('Program kerja berhasil diperbarui.');
        } else {
            if ((int) val('SELECT COUNT(*) FROM sirkat_rkat_program WHERE rkat_id = ?', [$dokId], 0) >= MAX_PROGRAM_PER_UNIT) {
                flash('Jumlah program telah mencapai batas ' . MAX_PROGRAM_PER_UNIT . ' baris.', 'galat');
                redirect(base_url('index.php?h=rkat'));
            }
            $data['rkat_id'] = $dokId;
            $data['urut']    = urut_berikutnya($dokId);
            $id = insert('sirkat_rkat_program', $data);
            catat_log('tambah_program', 'rkat_program', $id, $data['kode_renop']);
            flash('Program kerja ditambahkan. Lanjutkan dengan merinci anggarannya.');
        }
        simpan_tanggal_program($id, $tanggalDari($_POST));
        perbarui_kode_program($dokId);
        redirect(base_url('index.php?h=rkat'));
    }

    if ($op === 'hapus') {
        $id = (int) ($_POST['id'] ?? 0);
        if ((int) val('SELECT rkat_id FROM sirkat_rkat_program WHERE id = ?', [$id], 0) === $dokId) {
            q('DELETE FROM sirkat_rkat_program WHERE id = ?', [$id]);
            perbarui_kode_program($dokId);
            catat_log('hapus_program', 'rkat_program', $id);
            flash('Program kerja beserta seluruh item RAB-nya telah dihapus.');
        }
        redirect(base_url('index.php?h=rkat'));
    }
}

$petaInd = [];
foreach ($indikator as $i) {
    $petaInd[$i['kode']] = [
        'indikator' => $i['indikator'],
        'target'    => $i['target'],
        'pic'       => $i['pic'],
        'prioritas' => $i['prioritas'],
    ];
}

if ($aksi === 'impor') {
    require __DIR__ . '/rkat_impor.php';
    return;
}

if ($aksi === 'form') {
    $id = (int) ($_GET['id'] ?? 0);
    $p  = $id ? program_get($id) : null;
    if ($p && (int) $p['rkat_id'] !== $dokId) {
        $p = null;
    }
    $kodeTerpilih = $p['kode_renop'] ?? '';
    require __DIR__ . '/rkat_form.php';
    return;
}

$program = program_list($dokId);
$rekap   = rekap_dokumen($dokId);
$penug   = rekap_penugasan((int) $unitAkt);

$layarPenuh = true;

$tglSah = static function (string $v): string {
    $d = DateTime::createFromFormat('Y-m-d', $v);
    return ($d && $d->format('Y-m-d') === $v) ? $v : '';
};
$dari   = $tglSah(trim((string) ($_GET['dari'] ?? '')));
$sampai = $tglSah(trim((string) ($_GET['sampai'] ?? '')));
$cari   = trim((string) ($_GET['q'] ?? ''));
$semula = count($program);

if ($dari !== '' || $sampai !== '') {
    $program = array_values(array_filter($program, static function (array $p) use ($dari, $sampai): bool {
        foreach ($p['tanggal'] as $t) {
            if ($dari !== '' && $t['tanggal'] < $dari) {
                continue;
            }
            if ($sampai !== '' && $t['tanggal'] > $sampai) {
                continue;
            }
            return true;
        }
        return false;
    }));
}

if ($cari !== '') {
    $kolomCari = ['kode_renop', 'kode_program', 'program',
                  'indikator_keluaran', 'kpi', 'pic_program', 'satuan'];
    $program = array_values(array_filter($program, static function (array $p) use ($cari, $kolomCari): bool {
        foreach ($kolomCari as $k) {
            if (mb_stripos((string) ($p[$k] ?? ''), $cari) !== false) {
                return true;
            }
        }
        return false;
    }));
}

$tersaring = $dari !== '' || $sampai !== '' || $cari !== '';

function opsi_kode(array $indikator, string $terpilih): string
{
    $grup = [];
    foreach ($indikator as $i) {
        $grup[$i['prioritas']][] = $i;
    }
    $html = '<option value="">Pilih</option>';

    if ($terpilih !== '' && !in_array($terpilih, array_column($indikator, 'kode'), true)) {
        $html .= '<optgroup label="Di luar penugasan unit">'
               . '<option value="' . e($terpilih) . '" selected>' . e($terpilih) . '</option>'
               . '</optgroup>';
    }

    foreach (['P1', 'P2', 'P3', 'Rutin', 'Non-Renop'] as $pri) {
        if (empty($grup[$pri])) {
            continue;
        }
        $html .= '<optgroup label="' . e(PRIORITAS[$pri]['label']) . '">';
        foreach ($grup[$pri] as $i) {
            $html .= '<option value="' . e($i['kode']) . '"'
                   . ($terpilih === $i['kode'] ? ' selected' : '') . '>'
                   . e($i['kode']) . '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html;
}

function baris_lembar(?array $p, string $awalan, array $indikator, bool $bolehEdit): string
{
    $nr   = $p ? is_non_renop($p['kode_renop']) : false;
    $mati = $bolehEdit ? '' : ' disabled';
    $n    = fn(string $f) => $awalan . '[' . $f . ']';
    $v    = fn(string $f) => $p ? e((string) $p[$f]) : '';
    $ang  = fn(string $f) => ($p && $p[$f] !== null) ? e(rtrim(rtrim((string) $p[$f], '0'), '.')) : '';

    $cara = $p ? (string) ($p['cara_akumulasi'] ?? '') : '';
    $h = '<tr data-baris' . ($p ? ' data-id="' . (int) $p['id'] . '"' : ' data-baru="1"')
       . ' data-cara="' . e($cara) . '">';

    $h .= '<td class="beku sel-no">' . ($p ? (int) $p['urut'] : '') . '</td>';

    $h .= '<td class="sel beku-kode"><select class="v-unit sel-kode" name="' . $n('kode_renop') . '"' . $mati . '>'
        . opsi_kode($indikator, $p['kode_renop'] ?? '') . '</select></td>';

    $h .= '<td class="baca sel-indikator"><div class="potong">'
        . ($p ? ($nr ? '<i>Usulan di luar Renop, rumusan ditulis sendiri oleh unit</i>' : e((string) $p['indikator'])) : '')
        . '</div></td>';
    $h .= '<td class="baca sel-target"><div class="potong">'
        . ($p ? ($nr ? '<i>ditetapkan unit</i>' : e((string) $p['target_renop'])) : '') . '</div></td>';
    $h .= '<td class="baca sel-pic"><div class="potong">'
        . ($p ? ($nr ? '(semua unit)' : e((string) $p['pic'])) : '') . '</div></td>';
    $h .= '<td class="tengah sel-prioritas">'
        . ($p ? '<span class="lc ' . kelas_prioritas($p['prioritas']) . '">' . e($p['prioritas']) . '</span>' : '')
        . '</td>';

    $h .= '<td class="sel beku-program"><textarea class="v-unit" spellcheck="false" name="' . $n('program') . '"'
        . ' placeholder="Nama kegiatan yang konkret beserta skalanya"' . $mati . '>' . $v('program') . '</textarea></td>';
    $h .= '<td class="sel"><textarea class="v-unit" spellcheck="false" name="' . $n('baseline') . '"'
        . ' placeholder="Capaian tahun lalu + tautan bukti"'
        . ' title="Boleh dikosongkan bila belum ada capaian. Bila diisi, wajib disertai'
        . ' tautan dokumen bukti (laporan, berita acara, sertifikat, atau tangkapan layar'
        . ' sistem) yang menunjukkan capaian itu memang ada."'
        . $mati . '>' . $v('baseline') . '</textarea></td>';

    $h .= '<td class="sel"><textarea class="v-unit" spellcheck="false" name="' . $n('justifikasi') . '"'
        . ' placeholder="Capaian sekarang, target Renop, dan penyebab jaraknya"' . $mati . '>' . $v('justifikasi') . '</textarea></td>';

    $h .= '<td class="sel"><textarea class="v-unit" spellcheck="false" name="' . $n('mekanisme') . '"'
        . ' placeholder="Tahapan pelaksanaan: siapa, kapan, bagaimana"' . $mati . '>' . $v('mekanisme') . '</textarea></td>';
    $h .= '<td class="sel"><textarea class="v-unit" spellcheck="false" name="' . $n('analisis_risiko') . '"'
        . ' placeholder="Risiko bila kegiatan tidak dilaksanakan"' . $mati . '>' . $v('analisis_risiko') . '</textarea></td>';

    $h .= '<td class="sel"><select class="v-unit" name="' . $n('status_program') . '"' . $mati . '>';
    foreach (STATUS_PROGRAM as $s) {
        $h .= '<option' . (($p['status_program'] ?? 'Program Baru') === $s ? ' selected' : '') . '>' . e($s) . '</option>';
    }
    $h .= '</select></td>';

    $h .= '<td class="sel"><textarea class="v-unit" spellcheck="false" name="' . $n('indikator_keluaran') . '"'
        . ' placeholder="Keluaran yang dapat dihitung dan diverifikasi"' . $mati . '>' . $v('indikator_keluaran') . '</textarea></td>';
    $h .= '<td class="sel"><textarea class="v-unit" spellcheck="false" name="' . $n('kpi') . '"'
        . ' placeholder="Ukuran keberhasilan program"' . $mati . '>' . $v('kpi') . '</textarea></td>';

    $h .= '<td class="sel"><select class="v-unit" name="' . $n('satuan') . '"' . $mati . '><option value="">—</option>';
    foreach (SATUAN_TARGET as $s) {
        $h .= '<option' . (($p['satuan'] ?? '') === $s ? ' selected' : '') . '>' . e($s) . '</option>';
    }
    $h .= '</select></td>';

    foreach (['tw1', 'tw2', 'tw3', 'tw4'] as $tw) {
        $h .= '<td class="sel"><input type="number" step="any" class="v-unit sel-tw" name="' . $n($tw)
            . '" value="' . $ang($tw) . '" placeholder="0"' . $mati . '></td>';
    }

    $h .= '<td class="hitung sel-tahunan">'
        . ($p && $p['target_tahunan'] !== null ? angka_target($p['target_tahunan']) : '—') . '</td>';

    $h .= '<td class="sel sel-lama"><input type="number" step="any" min="0"'
        . ' class="v-unit" name="' . $n('lama_jam') . '" value="' . $ang('lama_jam') . '"'
        . ' placeholder="jam" title="Perkiraan lama pekerjaan dalam satuan jam,'
        . ' boleh dikosongkan bila belum ditakar"' . $mati . '></td>';

    $h .= '<td class="sel sel-tanggal"><div class="daftar-tgl">';
    $daftarTanggal = $p['tanggal'] ?? [];
    foreach ($daftarTanggal as $t) {
        $h .= '<input type="date" class="v-unit tanggal' . ($t['perkiraan'] ? ' perkiraan' : '')
            . '" name="' . $n('tanggal') . '[]" value="' . e($t['tanggal']) . '"'
            . ($t['perkiraan'] ? ' title="Perkiraan dari jadwal triwulan lama, mohon dipersempit"' : '')
            . $mati . '>';
    }
    if ($bolehEdit) {
        $h .= '<input type="date" class="v-unit tanggal" name="' . $n('tanggal') . '[]" value="">'
            . '<button type="button" class="tambah-tanggal" title="Tambah tanggal kegiatan">'
            . '+ tanggal</button>';
    } elseif (!$daftarTanggal) {
        $h .= '<span class="lemah">—</span>';
    }
    $h .= '</div></td>';

    $h .= '<td class="hitung uang sel-pagu" title="Pagu dihitung dari menu Rincian Anggaran dan tidak dapat diubah di sini">';
    if ($p) {
        $h .= '<a class="tautan-pagu" href="' . e(base_url('index.php?h=rab&program=' . (int) $p['id'])) . '">'
            . rupiah($p['total_anggaran'] ?? 0) . '</a>';
    } else {
        $h .= '<span class="lemah">—</span>';
    }
    $h .= '</td>';

    $h .= '<td class="tengah" style="width:78px">';
    if ($p) {
        $h .= '<a class="btn btn-garis btn-kecil" style="padding:3px 7px"'
            . ' href="' . e(base_url('index.php?h=rkat&aksi=form&id=' . $p['id'])) . '"'
            . ' title="' . ($bolehEdit ? 'Buka formulir rinci' : 'Lihat rincian program (baca saja)') . '">'
            . ikon($bolehEdit ? 'sunting' : 'mata', 14) . '</a>';
    }
    if ($bolehEdit) {
        $h .= ' <button type="button" class="btn btn-bahaya btn-kecil hapus-baris"'
            . ' style="padding:3px 7px" title="Hapus baris">' . ikon('hapus', 14) . '</button>';
    }
    $h .= '</td></tr>';

    return $h;
}

?>

<?= notif_status_sunting($dok, $bolehEdit) ?>

<form method="get" id="formSaring" hidden>
  <input type="hidden" name="h" value="rkat">
  <?php if (can('lihat_semua_unit')): ?>
    <input type="hidden" name="unit" value="<?= (int) $unitAkt ?>">
  <?php endif; ?>
</form>

<?php if ($tersaring && !$program): ?>
  <div class="notif notif-info">
    <div>
      <?php if ($cari !== '' && ($dari !== '' || $sampai !== '')): ?>
        Tidak ada program yang cocok dengan kata <b><?= e($cari) ?></b> sekaligus
        berkegiatan pada rentang tanggal itu.
      <?php elseif ($cari !== ''): ?>
        Tidak ada program yang mengandung kata <b><?= e($cari) ?></b> pada kode,
        nama program, indikator keluaran, KPI, PIC, maupun satuan.
      <?php else: ?>
        Tidak ada program yang berkegiatan pada rentang tanggal itu.
      <?php endif; ?>
      Baris yang tersembunyi tetap utuh; menyimpan lembar dalam keadaan
      tersaring tidak menghapusnya.
    </div>
  </div>
<?php endif; ?>

<form method="post" id="formLembar">
  <?= csrf_field() ?>
  <input type="hidden" name="op" value="simpan_lembar">

  <div class="bar-simpan">
        <?php if ($bolehEdit): ?>
      <span class="rk-aksi">
        <button type="button" class="btn btn-garis btn-kecil" id="tambahBaris"><?= ikon('tambah', 15) ?> Tambah Baris</button>
        <button type="submit" class="btn btn-utama btn-kecil"><?= ikon('simpan', 15) ?> Simpan Lembar</button>
        <span class="status" id="statusUbah">Belum ada perubahan</span>
      </span>
    <?php endif; ?>

        <span class="rk-saring">
            <input type="search" name="q" form="formSaring" value="<?= e($cari) ?>"
             class="rk-cari" placeholder="Cari kode, program, PIC … lalu Enter"
             title="Cari pada kode, nama program, indikator keluaran, KPI, PIC, dan satuan. Tekan Enter."
             aria-label="Cari program kerja">
      <?php if ($tersaring): ?>
        <a class="btn btn-garis btn-kecil" title="Tampilkan semua program"
           href="<?= e(base_url('index.php?h=rkat' . (can('lihat_semua_unit') ? '&unit=' . (int) $unitAkt : ''))) ?>">
          <?= ikon('tutup', 14) ?>
        </a>
        <span class="rk-lemah"><b><?= count($program) ?></b>/<?= $semula ?></span>
      <?php endif; ?>
    </span>

    <span class="utilitas dorong-kanan">
            <div class="pilih-kolom">
        <button type="button" class="btn btn-garis btn-kecil" id="tombolKolom"
                title="Pilih kolom yang ditampilkan">
          <?= ikon('rekap', 15) ?> Kolom <span class="cacah-kolom" id="cacahKolom"></span>
        </button>
        <div class="panel-kolom" id="panelKolom" hidden>
          <div class="panel-kolom-kepala">
            <b>Tampilkan kolom</b>
            <button type="button" class="btn btn-garis btn-kecil" id="kolomSemua">Tampilkan semua</button>
          </div>
          <div class="panel-kolom-isi" id="daftarKolom"></div>
          <p class="bantuan mb0">Hanya memengaruhi tampilan di layar ini.
             Ekspor Excel dan cetak PDF tetap memuat seluruh kolom lembar.</p>
        </div>
      </div>
      <?php if ($bolehEdit): ?>
        <a class="btn btn-garis btn-kecil" href="<?= e(base_url('index.php?h=rkat&aksi=impor')) ?>"
           title="Isi Program Kerja dan Rincian Anggaran sekaligus dari berkas Excel"><?= ikon('masuk', 15) ?> Impor Excel</a>
      <?php endif; ?>
      <a class="btn btn-excel btn-kecil"
         href="<?= e(base_url('export/excel.php?rkat=' . $dokId)) ?>"><?= ikon('unduh', 15) ?> Ekspor Excel</a>
      <a class="btn btn-cetak btn-kecil" target="_blank"
         href="<?= e(base_url('export/pdf.php?rkat=' . $dokId)) ?>"><?= ikon('cetak', 15) ?> Cetak PDF</a>
    </span>
  </div>

  <div class="lembar">
    <table class="xl">
      <colgroup>
        <col style="width:40px">
                <col style="width:112px">        <col style="width:150px">        <col style="width:108px">        <col style="width:84px">        <col style="width:74px">
                <col style="width:190px">        <col style="width:110px">        <col style="width:220px">        <col style="width:220px">        <col style="width:110px">        <col style="width:116px">
                <col style="width:150px">        <col style="width:140px">        <col style="width:122px">
                <col style="width:50px"><col style="width:50px">
        <col style="width:50px"><col style="width:50px">        <col style="width:70px">        <col style="width:74px">
                <col style="width:136px">
        <col style="width:120px">
        <col style="width:76px">      </colgroup>

      <thead>
                <tr class="grup">
          <th class="beku"></th>
          <th colspan="5">A. IDENTITAS INDIKATOR RENOP</th>
          <th colspan="6">B. PROGRAM KERJA YANG DIUSULKAN</th>
          <th colspan="9">C. TARGET TERUKUR</th>
                    <th colspan="1">D. JADWAL PELAKSANAAN</th>
          <th colspan="1">E. ANGGARAN</th>
          <th></th>
        </tr>
        <tr class="kepala">
          <th class="beku">No</th>
          <th class="beku-kode">Kode Renop</th><th>Indikator Renop</th><th>Target Renop</th>
          <th>PIC / Unit Pengampu</th><th>Skala Prioritas</th>
          <th class="beku-program">Program yang Diusulkan</th><th>Baseline</th>
          <th>Deskripsi Kegiatan</th>
          <th>Tahapan Kegiatan</th><th>Analisis Risiko</th>
          <th>Status</th>
          <th>Indikator Keluaran Program</th>
          <th>Key Performance Indicator (KPI)</th>
          <th>Satuan</th>
          <th>TW1<br>Sep–Nov</th><th>TW2<br>Des–Feb</th><th>TW3<br>Mar–Mei</th><th>TW4<br>Jun–Agu</th>
          <th>Target<br>Tahunan</th>
          <th>Lama Pekerjaan<br>(satuan jam)</th>
          <th>Tanggal Pelaksanaan</th>
          <th title="Diisi otomatis dari menu Rincian Anggaran">Pagu Dana<br><span class="kecil">(dari Rincian Anggaran)</span></th>
                    <th>Aksi</th>
        </tr>
      </thead>

      <tbody id="isiLembar">
        <?php foreach ($program as $p): ?>
          <?= baris_lembar($p, 'p[' . (int) $p['id'] . ']', $indikator, $bolehEdit) ?>
        <?php endforeach; ?>
      </tbody>

      <tfoot>
        <tr>
          <td class="beku"></td>
                    <td colspan="5" style="text-align:center">TOTAL USULAN ANGGARAN UNIT</td>
                    <td class="hitung beku-program" data-total-nilai
              style="background:var(--hijau-100);text-align:right;padding-right:8px"><?= rupiah($rekap['total']) ?></td>
          <td colspan="17"></td>
        </tr>
      </tfoot>
    </table>
  </div>

  <?php if (!$program): ?>
    <div class="notif notif-info mt12">
      <div>Lembar masih kosong. Tekan <b>+ Tambah Baris</b> untuk mulai mengisi,
           pilih Kode Renop pada kolom B, lalu isi sel berwarna biru dari kiri ke kanan.</div>
    </div>
  <?php endif; ?>

  </form>

<?php if ($bolehEdit): ?>
<template id="cetakanBaris">
  <?= baris_lembar(null, 'baru[__N__]', $indikator, true) ?>
</template>
<?php endif; ?>

<script>
  window.PETA_INDIKATOR  = <?= json_encode($petaInd, JSON_UNESCAPED_UNICODE) ?>;
  window.KELAS_PRIORITAS = <?= json_encode(
      array_map(fn($v) => ['label' => $v['label'], 'kelas' => 'pri-' . $v['warna']], PRIORITAS),
      JSON_UNESCAPED_UNICODE
  ) ?>;
  window.MAKS_BARIS = <?= MAX_PROGRAM_PER_UNIT ?>;
</script>
