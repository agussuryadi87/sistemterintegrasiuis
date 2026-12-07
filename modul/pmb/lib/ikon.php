<?php
/** Ikon garis tambahan modul PMB; selebihnya memakai ikon() inti. */
function pmb_ikon(string $nama, int $ukuran = 18): string
{
    static $p = [
        'kirim'   => '<path d="M21 3L10 14"/><path d="M21 3l-7 18-4-7-7-4z"/>',
        'unggah'  => '<path d="M12 20V9M7 13l5-5 5 5M4 4h16"/>',
        'cetak'   => '<path d="M7 9V3h10v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M7 14h10v7H7z"/>',
        'telepon' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A15 15 0 013 6a2 2 0 012-2z"/>',
        'pesan'   => '<path d="M4 5h16v11H8l-4 4z"/><path d="M8 9h8M8 12h5"/>',
        'medis'   => '<path d="M12 21s-8-4.6-8-11a4.5 4.5 0 018-2.8A4.5 4.5 0 0120 10c0 6.4-8 11-8 11z"/><path d="M12 9v6M9 12h6"/>',
        'target'  => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
        'salin'   => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 012-2h8"/>',
        'kosong'  => '<path d="M3 13l3-8h12l3 8v6H3z"/><path d="M3 13h5a4 4 0 008 0h5"/>',
        'topi'    => '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c0 1.5 3 3 6 3s6-1.5 6-3v-5M22 9v5"/>',
        'gedung'  => '<path d="M4 21V5a2 2 0 012-2h8a2 2 0 012 2v16M16 9h3a1 1 0 011 1v11M2 21h20"/><path d="M8 7h4M8 11h4M8 15h4"/>',
        'surat'   => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'qr'      => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><path d="M14 14h3v3h-3zM18 18h3v3h-3zM18 14h3M14 18v3"/>',
        'ulang'   => '<path d="M4 12a8 8 0 0113.7-5.6L20 9M20 4v5h-5M20 12a8 8 0 01-13.7 5.6L4 15M4 20v-5h5"/>',
        'putar'   => '<path d="M7 5l12 7-12 7z"/>',
        'jeda'    => '<path d="M8 5v14M16 5v14"/>',
        'panel'   => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/>',
        'kiri'    => '<path d="M15 18l-6-6 6-6"/>',
        'kanan'   => '<path d="M9 18l6-6-6-6"/>',
        'tutup'   => '<path d="M6 6l12 12M18 6L6 18"/>',
        'mata'    => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/>',
        'simpan'  => '<path d="M5 3h11l3 3v15H5z"/><path d="M8 3v6h8V3M8 21v-7h8v7"/>',
        'impor'   => '<path d="M12 3v10M8 9l4 4 4-4"/><path d="M4 15v4a2 2 0 002 2h12a2 2 0 002-2v-4"/>',
        'ekspor'  => '<path d="M12 13V3M8 7l4-4 4 4"/><path d="M4 15v4a2 2 0 002 2h12a2 2 0 002-2v-4"/>',
        'seru'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 16.5v.5"/>',
        'atur'    => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.9 4.9L7 7M17 17l2.1 2.1M2 12h3M19 12h3M4.9 19.1L7 17M17 7l2.1-2.1"/>',
    ];
    if (!isset($p[$nama])) {
        return ikon($nama, $ukuran);
    }
    return '<svg class="ikon" width="' . $ukuran . '" height="' . $ukuran . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
        . 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p[$nama] . '</svg>';
}
