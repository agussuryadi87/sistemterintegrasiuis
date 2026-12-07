<?php
/**
 * Memasang / memperbarui tabel & data awal modul PMB. Idempotent (aman dijalankan berulang).
 *   php alat/pasang-pmb.php
 */

if (PHP_SAPI !== 'cli') {
    exit("Hanya untuk CLI.\n");
}
require __DIR__ . '/../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli(UIS_DB_HOST, UIS_DB_USER, UIS_DB_PASS, UIS_DB_NAME, (int) UIS_DB_PORT);
$db->set_charset(UIS_DB_CHARSET);

foreach (['skema.sql', 'data-awal.sql'] as $berkas) {
    $db->multi_query((string) file_get_contents(__DIR__ . '/../modul/pmb/database/' . $berkas));
    do {
        if ($hasil = $db->store_result()) {
            $hasil->free();
        }
    } while ($db->more_results() && $db->next_result());
    echo "ok $berkas\n";
}
$jml = $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'pmb\\_%'")->fetch_row()[0];
echo "Tabel PMB: $jml\n";
