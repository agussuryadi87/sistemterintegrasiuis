<?php
/** Siaran WhatsApp: variabel pesan, daftar penerima, pencatatan kontak, dan gateway pengiriman otomatis. */

const WA_VARIABEL = [
    'nama' => 'Nama', 'prodi' => 'Program studi', 'asal' => 'Asal sekolah', 'jurusan' => 'Jurusan sekolah', 'no_daftar' => 'No. pendaftaran',
    'status' => 'Status', 'prodi_lulus' => 'Prodi diterima', 'tahun_akademik' => 'Tahun akademik', 'link_daftar' => 'Link daftar', 'kontak_pmb' => 'Kontak PMB',
    'jadwal' => 'Nama jadwal tes', 'tanggal_tes' => 'Tanggal tes', 'jam_tes' => 'Jam tes', 'lokasi_tes' => 'Lokasi tes',
];

/** Preset penyedia gateway. Format permintaan tiap penyedia perlu dicocokkan dengan dokumentasinya. */
const WA_PENYEDIA = [
    'manual'  => ['label' => 'Tanpa gateway (kirim lewat WhatsApp Web, satu per satu)'],
    'fonnte'  => ['label' => 'Fonnte', 'url' => 'https://api.fonnte.com/send', 'header' => 'Authorization: {token}', 'format' => 'form', 'nomor' => 'target', 'pesan' => 'message', 'sukses' => 'status'],
    'wablas'  => ['label' => 'Wablas', 'url' => 'https://SERVER.wablas.com/api/send-message', 'header' => 'Authorization: {token}', 'format' => 'form', 'nomor' => 'phone', 'pesan' => 'message', 'sukses' => 'status'],
    'meta'    => ['label' => 'WhatsApp Cloud API (resmi Meta)', 'url' => 'https://graph.facebook.com/v20.0/ID_NOMOR/messages', 'header' => 'Authorization: Bearer {token}', 'format' => 'meta', 'nomor' => 'to', 'pesan' => 'body', 'sukses' => 'messages'],
    'khusus'  => ['label' => 'Gateway lain (atur sendiri)', 'url' => '', 'header' => 'Authorization: {token}', 'format' => 'json', 'nomor' => 'phone', 'pesan' => 'message', 'sukses' => ''],
];

function wa_gateway(): array
{
    $p = pengaturan('wa_penyedia', 'manual');
    $d = WA_PENYEDIA[$p] ?? WA_PENYEDIA['manual'];
    return [
        'penyedia' => isset(WA_PENYEDIA[$p]) ? $p : 'manual',
        'url' => pengaturan('wa_url', $d['url'] ?? ''), 'header' => pengaturan('wa_header', $d['header'] ?? ''),
        'format' => pengaturan('wa_format', $d['format'] ?? 'form'), 'nomor' => pengaturan('wa_kolom_nomor', $d['nomor'] ?? 'phone'),
        'pesan' => pengaturan('wa_kolom_pesan', $d['pesan'] ?? 'message'), 'sukses' => pengaturan('wa_kunci_sukses', $d['sukses'] ?? ''),
        'token' => pengaturan('wa_token'), 'jeda' => max(2, (int) pengaturan('wa_jeda', '8')), 'harian' => max(1, (int) pengaturan('wa_batas_harian', '200')),
    ];
}

function wa_gateway_siap(): bool
{
    $g = wa_gateway();
    return $g['penyedia'] !== 'manual' && $g['token'] !== '' && wa_url_sah($g['url']);
}

/** Hanya HTTPS; HTTP diizinkan khusus untuk server uji di komputer ini. */
function wa_url_sah(string $url): bool
{
    $u = parse_url($url);
    if (!$u || empty($u['host']) || isset($u['user'])) {
        return false;
    }
    return ($u['scheme'] ?? '') === 'https' || (($u['scheme'] ?? '') === 'http' && in_array($u['host'], ['127.0.0.1', 'localhost'], true));
}

/** @return array{0:bool,1:string} */
function wa_kirim(string $hp, string $pesan): array
{
    $g = wa_gateway();
    if (!wa_gateway_siap()) {
        return [false, 'Gateway belum diatur'];
    }
    $header = array_values(array_filter(array_map('trim', explode("\n", str_replace(['{token}', "\r"], [$g['token'], ''], $g['header'])))));
    if ($g['format'] === 'meta') {
        $badan = json_encode(['messaging_product' => 'whatsapp', 'to' => $hp, 'type' => 'text', 'text' => ['body' => $pesan]], JSON_UNESCAPED_UNICODE);
        $header[] = 'Content-Type: application/json';
    } elseif ($g['format'] === 'json') {
        $badan = json_encode([$g['nomor'] => $hp, $g['pesan'] => $pesan], JSON_UNESCAPED_UNICODE);
        $header[] = 'Content-Type: application/json';
    } else {
        $badan = http_build_query([$g['nomor'] => $hp, $g['pesan'] => $pesan]);
    }
    $c = curl_init($g['url']);
    curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $badan, CURLOPT_HTTPHEADER => $header, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false]);
    $ca = ini_get('curl.cainfo') ?: (is_file('C:/xampp/php/extras/ssl/cacert.pem') ? 'C:/xampp/php/extras/ssl/cacert.pem' : '');
    if ($ca === '' && is_file('C:/xampp/apache/bin/curl-ca-bundle.crt')) {
        $ca = 'C:/xampp/apache/bin/curl-ca-bundle.crt';
    }
    if ($ca !== '') {
        curl_setopt($c, CURLOPT_CAINFO, $ca);
    }
    $jawab = curl_exec($c);
    $kode = (int) curl_getinfo($c, CURLINFO_HTTP_CODE);
    $galat = curl_error($c);
    curl_close($c);
    if ($jawab === false) {
        return [false, 'Tidak terhubung: ' . mb_substr($galat, 0, 180)];
    }
    if ($kode < 200 || $kode >= 300) {
        return [false, "HTTP $kode: " . mb_substr(strip_tags((string) $jawab), 0, 180)];
    }
    if ($g['sukses'] !== '') {
        $j = json_decode((string) $jawab, true);
        if (empty($j[$g['sukses']])) {
            return [false, 'Ditolak gateway: ' . mb_substr((string) $jawab, 0, 180)];
        }
    }
    return [true, 'Terkirim'];
}

function wa_terkirim_hari_ini(): int
{
    return (int) val("SELECT COUNT(*) FROM pmb_siaran_penerima p JOIN pmb_siaran s ON s.id = p.siaran_id AND s.mode = 'gateway' WHERE p.status = 'terkirim' AND p.waktu >= CURDATE()");
}

function wa_isi(string $templat, array $data): string
{
    $ganti = [];
    foreach (array_keys(WA_VARIABEL) as $k) {
        $ganti['{' . $k . '}'] = (string) ($data[$k] ?? '');
    }
    return trim(strtr(str_replace("\r", '', $templat), $ganti));
}

function wa_data_umum(array $periode): array
{
    return ['tahun_akademik' => $periode['tahun_akademik'] ?? '', 'link_daftar' => pmb_info('link_daftar'), 'kontak_pmb' => tampil_hp(norm_hp(pmb_info('kontak_pmb')))];
}

/**
 * Daftar penerima siaran (unik per nomor).
 * Peminat hanya yang bersedia dihubungi; pendaftar memakai nomor yang mereka daftarkan sendiri.
 * @return array<int, array{peminat_id:?int, pendaftar_id:?int, nama:string, hp:string, data:array}>
 */
function wa_penerima(string $sasaran, array $f, array $periode): array
{
    $umum = wa_data_umum($periode);
    $hasil = [];
    if ($sasaran === 'peminat') {
        [$w, $v] = saring_peminat($f, (int) $periode['id']);
        $daftar = rows("SELECT m.*, x.nama AS mitra FROM pmb_peminat m LEFT JOIN pmb_mitra x ON x.id = m.mitra_id
                         WHERE $w AND m.hp <> '' AND m.setuju = 1 AND m.status <> 'tidak_valid' ORDER BY m.nama", $v);
        foreach ($daftar as $m) {
            $hasil[$m['hp']] ??= ['peminat_id' => (int) $m['id'], 'pendaftar_id' => null, 'nama' => $m['nama'], 'hp' => $m['hp'], 'data' => $umum + [
                'nama' => $m['nama'], 'prodi' => prodi_nama($m['prodi_id'], 'pilihanmu'), 'asal' => $m['asal'] ?: (string) $m['mitra'], 'jurusan' => $m['jurusan_asal'],
                'status' => STATUS_PEMINAT[$m['status']]['label'] ?? '']];
        }
        return array_values($hasil);
    }
    [$w, $v] = saring_pendaftar($f, (int) $periode['id']);
    $jadwal = null;
    if (!empty($f['jadwal'])) {
        $jadwal = row('SELECT * FROM pmb_jadwal WHERE id = ?', [(int) $f['jadwal']]);
        $w .= ' AND p.id IN (SELECT pendaftar_id FROM pmb_peserta WHERE jadwal_id = ?)';
        $v[] = (int) $f['jadwal'];
    }
    $daftar = rows("SELECT p.* FROM pmb_pendaftar p WHERE $w AND p.hp <> '' ORDER BY p.nama", $v);
    // tanpa saringan jadwal: pakai jadwal tes terdekat yang akan datang milik tiap pendaftar
    $milik = [];
    if (!$jadwal && $daftar) {
        $ids = array_column($daftar, 'id');
        foreach (rows('SELECT s.pendaftar_id, j.nama, j.tanggal, j.jam_mulai, j.lokasi FROM pmb_peserta s JOIN pmb_jadwal j ON j.id = s.jadwal_id
                        WHERE s.pendaftar_id IN (' . in_placeholder($ids) . ') AND j.tanggal >= CURDATE() ORDER BY j.tanggal DESC, j.jam_mulai DESC', $ids) as $r) {
            $milik[$r['pendaftar_id']] = $r; // baris terakhir = yang paling dekat
        }
    }
    foreach ($daftar as $p) {
        $j = $jadwal ?: ($milik[$p['id']] ?? null);
        $hasil[$p['hp']] ??= ['peminat_id' => null, 'pendaftar_id' => (int) $p['id'], 'nama' => $p['nama'], 'hp' => $p['hp'], 'data' => $umum + [
            'nama' => $p['nama'], 'prodi' => prodi_nama($p['prodi_id'], $p['prodi_teks']), 'asal' => $p['asal_sekolah'], 'jurusan' => $p['jurusan_asal'], 'no_daftar' => $p['no_daftar'],
            'status' => STATUS_PENDAFTAR[$p['status']]['label'], 'prodi_lulus' => prodi_nama($p['prodi_lulus_id'] ?: $p['prodi_id'], ''),
            'jadwal' => $j['nama'] ?? '(belum dijadwalkan)', 'tanggal_tes' => $j ? tgl_indo($j['tanggal']) : '-',
            'jam_tes' => $j && $j['jam_mulai'] ? substr($j['jam_mulai'], 0, 5) . ' WIB' : '-', 'lokasi_tes' => $j && $j['lokasi'] !== '' ? $j['lokasi'] : '-']];
    }
    return array_values($hasil);
}

/** Catat satu kontak keluar dan perbarui peminat terkait. */
function catat_kontak(?int $peminatId, ?int $pendaftarId, string $kanal, string $hasil, string $catatan = '', string $statusBaru = '', ?string $berikutnya = null, string $suhu = ''): void
{
    if ($pendaftarId && !$peminatId) {
        $peminatId = (int) val('SELECT peminat_id FROM pmb_pendaftar WHERE id = ?', [$pendaftarId], 0) ?: null;
    }
    insert('pmb_kontak', ['peminat_id' => $peminatId, 'pendaftar_id' => $pendaftarId, 'petugas_id' => pid() ?: null, 'kanal' => $kanal, 'hasil' => $hasil,
        'status_baru' => $statusBaru, 'catatan' => mb_substr($catatan, 0, 1000), 'berikutnya' => $berikutnya]);
    if (!$peminatId) {
        return;
    }
    $m = row('SELECT * FROM pmb_peminat WHERE id = ?', [$peminatId]);
    if (!$m) {
        return;
    }
    $status = isset(STATUS_PEMINAT[$statusBaru]) ? $statusBaru
        : ($hasil === 'salah_nomor' ? 'tidak_valid' : ($m['status'] === 'baru' ? 'dihubungi' : $m['status']));
    $tutup = !in_array($status, STATUS_PEMINAT_TERBUKA, true);
    $ubah = ['status' => $status, 'terakhir_kontak' => date('Y-m-d H:i:s'), 'jumlah_kontak' => $m['jumlah_kontak'] + 1,
        'tindak_lanjut' => $tutup ? null : ($berikutnya ?? ($m['tindak_lanjut'] && $m['tindak_lanjut'] > date('Y-m-d') ? $m['tindak_lanjut'] : date('Y-m-d', strtotime('+3 days')))),
        'petugas_id' => $m['petugas_id'] ?: (pid() ?: null)];
    if (isset(SUHU_PEMINAT[$suhu])) {
        $ubah['suhu'] = $suhu;
    }
    update('pmb_peminat', $ubah, 'id = ?', [$peminatId]);
}

/** Formulir catat hasil kontak peminat (halaman peminat & tindak lanjut). */
function form_kontak(array $m, string $kembali = ''): string
{
    ob_start(); ?>
    <form method="post" action="<?= e(pmb_url('peminat')) ?>">
      <?= csrf_field() ?><input type="hidden" name="op" value="kontak"><input type="hidden" name="id" value="<?= (int) ($m['id'] ?? 0) ?>"><input type="hidden" name="kembali" value="<?= e($kembali) ?>">
      <div class="form-grid">
        <div class="form-baris"><label class="fl">Kanal</label><select name="kanal"><?= opsi(['whatsapp' => 'WhatsApp', 'telepon' => 'Telepon', 'email' => 'Email', 'kunjungan' => 'Tatap muka', 'lainnya' => 'Lainnya'], 'whatsapp') ?></select></div>
        <div class="form-baris"><label class="fl">Hasil</label><select name="hasil"><?= opsi(['pesan_terkirim' => 'Pesan terkirim', 'terhubung' => 'Terhubung / dibalas', 'tidak_diangkat' => 'Tidak diangkat / belum dibalas', 'janji_temu' => 'Janji temu', 'salah_nomor' => 'Salah nomor', 'lainnya' => 'Lainnya'], 'pesan_terkirim') ?></select></div>
        <div class="form-baris"><label class="fl">Status peminat</label><select name="status"><?= opsi(STATUS_PEMINAT, '', 'Tetap / otomatis') ?></select></div>
        <div class="form-baris"><label class="fl">Suhu minat</label><select name="suhu"><?= opsi(SUHU_PEMINAT, '', 'Tidak diubah') ?></select></div>
        <div class="form-baris"><label class="fl">Tindak lanjut berikutnya</label><input type="date" name="berikutnya" value="<?= date('Y-m-d', strtotime('+3 days')) ?>"></div>
        <div class="form-baris penuh"><label class="fl">Catatan percakapan</label><textarea name="catatan" rows="2" maxlength="1000"></textarea></div>
      </div>
      <button class="btn btn-utama btn-kecil" type="submit"><?= pmb_ikon('simpan', 14) ?> Simpan hasil kontak</button>
    </form>
    <?php return (string) ob_get_clean();
}

function siaran_hitung(int $id): array
{
    $h = ['antre' => 0, 'terkirim' => 0, 'gagal' => 0, 'dilewati' => 0];
    foreach (rows('SELECT status, COUNT(*) AS n FROM pmb_siaran_penerima WHERE siaran_id = ? GROUP BY status', [$id]) as $r) {
        $h[$r['status']] = (int) $r['n'];
    }
    $h['total'] = array_sum($h);
    return $h;
}

function siaran_tandai(array $r, string $status, string $ket = ''): void
{
    update('pmb_siaran_penerima', ['status' => $status, 'waktu' => date('Y-m-d H:i:s'), 'keterangan' => mb_substr($ket, 0, 255)], 'id = ?', [$r['id']]);
    if ($status === 'terkirim') {
        catat_kontak($r['peminat_id'] ? (int) $r['peminat_id'] : null, $r['pendaftar_id'] ? (int) $r['pendaftar_id'] : null, 'whatsapp', 'pesan_terkirim',
            'Siaran: ' . val('SELECT judul FROM pmb_siaran WHERE id = ?', [$r['siaran_id']]));
    }
    if (!val("SELECT 1 FROM pmb_siaran_penerima WHERE siaran_id = ? AND status = 'antre' LIMIT 1", [$r['siaran_id']])) {
        update('pmb_siaran', ['status' => 'selesai'], 'id = ?', [$r['siaran_id']]);
    }
}
