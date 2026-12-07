<?php

require __DIR__ . '/config.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/helpers.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/model.php';

mulai_sesi();
wajib_bisa('lihat_rkat');

$tolak = static function (int $kode, string $pesan): void {
    http_response_code($kode);
    exit('<p style="font-family:Segoe UI,sans-serif;padding:40px">' . e($pesan) . '</p>');
};

$programId = (int) ($_GET['program'] ?? 0);
$berkas    = (string) ($_GET['berkas'] ?? '');

$program = $programId > 0 ? program_untuk_bukti($programId) : null;
if (!$program || !nama_berkas_bukti_sah($berkas)) {
    $tolak(404, 'Berkas bukti tidak ditemukan.');
}
if (!can('lihat_semua_unit') && (int) $program['unit_id'] !== (int) unit_id()) {
    $tolak(403, 'Anda tidak memiliki hak akses untuk berkas ini.');
}

$jalur = folder_bukti($programId) . '/' . $berkas;
if (!is_file($jalur)) {
    $tolak(404, 'Berkas bukti tidak ditemukan atau sudah dihapus.');
}

session_write_close();

$nama  = substr($berkas, 24, -7);
$ext   = strtolower(pathinfo($nama, PATHINFO_EXTENSION));
$jenis = BUKTI_JENIS[$ext] ?? 'application/octet-stream';
$cara  = in_array($ext, BUKTI_TAMPIL_LANGSUNG, true) ? 'inline' : 'attachment';

if ($ext === 'pdf') {
    header_remove('Content-Security-Policy');
}
header('Content-Type: ' . $jenis);
header('Content-Length: ' . filesize($jalur));
header('Content-Disposition: ' . $cara . '; filename="' . $nama . '"; filename*=UTF-8\'\'' . rawurlencode($nama));
header('Cache-Control: private, no-store');

while (ob_get_level() > 0) {
    ob_end_clean();
}
readfile($jalur);
