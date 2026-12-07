<?php
/**
 * Ikon portal.
 *  - ikon_modul(): ilustrasi berwarna (viewBox 48) untuk kartu Daftar Modul.
 *  - ikon():       ikon garis sederhana (viewBox 24) untuk tombol & menu.
 */

function ikon_modul(string $nama, string $warna = '#0b4ea2', int $ukuran = 52): string
{
    $w = e($warna);
    $isi = [
        'kinerja' => '<rect x="6" y="8" width="30" height="34" rx="4" fill="#e6f4ee"/><rect x="6" y="8" width="30" height="34" rx="4" fill="none" stroke="' . $w . '" stroke-width="2.4"/>'
            . '<rect x="14" y="4" width="14" height="8" rx="2.5" fill="' . $w . '"/><path d="M12 21h12M12 28h9M12 35h6" stroke="' . $w . '" stroke-width="2.4" stroke-linecap="round"/>'
            . '<circle cx="35" cy="34" r="9" fill="#d9a63e"/><path d="M31 34.5l3 3 5.5-6" fill="none" stroke="#fff" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>',
        'anggaran' => '<rect x="5" y="12" width="38" height="28" rx="5" fill="' . $w . '"/><rect x="5" y="18" width="38" height="5" fill="#073a7a"/>'
            . '<rect x="10" y="28" width="12" height="4" rx="2" fill="#cfe0f7"/><circle cx="35" cy="31" r="6" fill="#d9a63e"/><path d="M35 28v6M33 30h3.2a1.2 1.2 0 010 2.4H33" stroke="#7a4f00" stroke-width="1.6" fill="none" stroke-linecap="round"/>'
            . '<path d="M14 6l10 6M34 6l-10 6" stroke="#9cc0ee" stroke-width="2.4" stroke-linecap="round"/>',
        'akademik' => '<path d="M24 6L3 16l21 10 21-10z" fill="' . $w . '"/><path d="M11 21v10c0 3 6 7 13 7s13-4 13-7V21l-13 6z" fill="#7fb0ec"/>'
            . '<path d="M41 17v12" stroke="#d9a63e" stroke-width="2.6" stroke-linecap="round"/><circle cx="41" cy="31" r="3" fill="#d9a63e"/>',
        'pegawai' => '<circle cx="24" cy="15" r="7" fill="' . $w . '"/><path d="M11 40c0-8 6-13 13-13s13 5 13 13z" fill="' . $w . '"/>'
            . '<circle cx="10" cy="19" r="5" fill="#ffb26b"/><path d="M2 38c0-6 4-10 8-10 2 0 4 .6 5 1.6" fill="#ffb26b"/>'
            . '<circle cx="38" cy="19" r="5" fill="#ffb26b"/><path d="M46 38c0-6-4-10-8-10-2 0-4 .6-5 1.6" fill="#ffb26b"/>',
        'keuangan' => '<rect x="6" y="30" width="7" height="12" rx="2" fill="#a8dcbc"/><rect x="17" y="22" width="7" height="20" rx="2" fill="#5cbf84"/>'
            . '<rect x="28" y="14" width="7" height="28" rx="2" fill="' . $w . '"/><path d="M6 20l10-8 8 5 14-11" fill="none" stroke="#d9a63e" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>'
            . '<path d="M34 6h5v5" fill="none" stroke="#d9a63e" stroke-width="2.6" stroke-linecap="round"/>',
        'mutu' => '<path d="M24 4l16 6v12c0 10-7 17-16 21C15 39 8 32 8 22V10z" fill="' . $w . '"/><path d="M24 9l11 4v9c0 7-5 12-11 15z" fill="#e2675a"/>'
            . '<path d="M17 23l5 5 9-10" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>',
        'riset' => '<path d="M18 5h12M20 5v13L9 38a3 3 0 002.6 4.5h24.8A3 3 0 0039 38L28 18V5" fill="#efe7fb" stroke="' . $w . '" stroke-width="2.4" stroke-linejoin="round"/>'
            . '<path d="M13 31h22l3.3 6.2a2 2 0 01-1.8 3H11.5a2 2 0 01-1.8-3z" fill="' . $w . '"/><circle cx="20" cy="35" r="2" fill="#fff"/><circle cx="27" cy="33" r="1.4" fill="#fff"/>',
        'pmb' => '<circle cx="17" cy="14" r="6.5" fill="' . $w . '"/><path d="M5 40c0-8 5-14 12-14s12 6 12 14z" fill="' . $w . '"/>'
            . '<circle cx="33" cy="12" r="5.5" fill="#1f8fd1"/><path d="M27 23c2-1 4-1.5 6-1.5 6 0 10 5 10 12v6H31" fill="#1f8fd1"/>'
            . '<circle cx="38" cy="38" r="7" fill="#d9a63e"/><path d="M38 34.5v7M34.5 38h7" stroke="#fff" stroke-width="2.4" stroke-linecap="round"/>',
        'modul' => '<rect x="6" y="6" width="16" height="16" rx="4" fill="' . $w . '"/><rect x="26" y="6" width="16" height="16" rx="4" fill="#9cc0ee"/>'
            . '<rect x="6" y="26" width="16" height="16" rx="4" fill="#9cc0ee"/><rect x="26" y="26" width="16" height="16" rx="4" fill="#d9a63e"/>',
        'pengguna' => '<circle cx="20" cy="15" r="8" fill="' . $w . '"/><path d="M5 41c0-9 7-15 15-15s15 6 15 15z" fill="' . $w . '"/>'
            . '<circle cx="36" cy="33" r="9" fill="#d9a63e"/><path d="M36 28v3.5M36 34.5V38M31.5 33H35M37 33h3.5" stroke="#7a4f00" stroke-width="2" stroke-linecap="round"/><circle cx="36" cy="33" r="2.4" fill="#fff"/>',
        'unit' => '<rect x="18" y="4" width="12" height="10" rx="2.5" fill="' . $w . '"/><path d="M24 14v7M10 21h28M10 21v6M24 21v6M38 21v6" stroke="#9cc0ee" stroke-width="2.4" fill="none" stroke-linecap="round"/>'
            . '<rect x="4" y="27" width="12" height="10" rx="2.5" fill="#5cbf84"/><rect x="18" y="27" width="12" height="10" rx="2.5" fill="#5cbf84"/><rect x="32" y="27" width="12" height="10" rx="2.5" fill="#d9a63e"/>',
        'integrasi' => '<circle cx="12" cy="24" r="8" fill="#0b8a5f"/><circle cx="36" cy="24" r="8" fill="#0b4ea2"/><path d="M20 24h8" stroke="#d9a63e" stroke-width="3.4" stroke-linecap="round"/>'
            . '<path d="M12 16V9a3 3 0 013-3h18a3 3 0 013 3v7M12 32v7a3 3 0 003 3h18a3 3 0 003-3v-7" fill="none" stroke="#9cc0ee" stroke-width="2.4" stroke-dasharray="3 3"/>',
        'log' => '<rect x="8" y="4" width="28" height="38" rx="4" fill="#e9eef7"/><rect x="8" y="4" width="28" height="38" rx="4" fill="none" stroke="' . $w . '" stroke-width="2.4"/>'
            . '<path d="M14 14h16M14 21h16M14 28h9" stroke="' . $w . '" stroke-width="2.4" stroke-linecap="round"/><circle cx="35" cy="35" r="9" fill="#d9a63e"/><path d="M35 30.5V35l3 2" stroke="#fff" stroke-width="2.4" fill="none" stroke-linecap="round"/>',
        'pengumuman' => '<path d="M8 19h6l18-10v30L14 29H8a3 3 0 01-3-3v-4a3 3 0 013-3z" fill="' . $w . '"/><path d="M14 29l3 11h5l-2-11" fill="#7fb0ec"/>'
            . '<path d="M37 17c3 2 3 12 0 14M41 13c5 4 5 18 0 22" stroke="#d9a63e" stroke-width="2.6" fill="none" stroke-linecap="round"/>',
        'kalender' => '<rect x="6" y="9" width="36" height="33" rx="5" fill="#e9eef7"/><path d="M6 14a5 5 0 015-5h26a5 5 0 015 5v6H6z" fill="' . $w . '"/>'
            . '<path d="M15 5v8M33 5v8" stroke="#9cc0ee" stroke-width="3" stroke-linecap="round"/><rect x="12" y="25" width="7" height="6" rx="1.5" fill="#9cc0ee"/>'
            . '<rect x="21" y="25" width="7" height="6" rx="1.5" fill="#9cc0ee"/><rect x="30" y="25" width="7" height="6" rx="1.5" fill="#d9a63e"/><rect x="12" y="33" width="7" height="5" rx="1.5" fill="#9cc0ee"/>',
    ];
    $svg = $isi[$nama] ?? $isi['modul'];
    return '<svg class="ikon-modul" width="' . $ukuran . '" height="' . $ukuran . '" viewBox="0 0 48 48" aria-hidden="true">' . $svg . '</svg>';
}

function ikon(string $nama, int $ukuran = 18): string
{
    $p = [
        'profil'   => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8"/>',
        'keluar'   => '<path d="M15 4h3a2 2 0 012 2v12a2 2 0 01-2 2h-3"/><path d="M10 17l-5-5 5-5M5 12h11"/>',
        'kembali'  => '<path d="M15 18l-6-6 6-6"/>',
        'cari'     => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
        'tambah'   => '<path d="M12 5v14M5 12h14"/>',
        'ubah'     => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
        'hapus'    => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
        'kunci'    => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/>',
        'gembok'   => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/>',
        'panah'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.5"/>',
        'centang'  => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'silang'   => '<path d="M6 6l12 12M18 6L6 18"/>',
        'jam'      => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'unit'     => '<path d="M4 21V8l8-5 8 5v13"/><path d="M9 21v-6h6v6"/>',
        'tautan'   => '<path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/>',
        'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'database' => '<ellipse cx="12" cy="5.5" rx="7" ry="2.5"/><path d="M5 5.5v13c0 1.4 3.1 2.5 7 2.5s7-1.1 7-2.5v-13M5 12c0 1.4 3.1 2.5 7 2.5s7-1.1 7-2.5"/>',
        'perisai'  => '<path d="M12 3l7 3v6c0 4.5-3 8-7 9-4-1-7-4.5-7-9V6z"/>',
        'beranda'  => '<path d="M3 11l9-8 9 8v9a1 1 0 01-1 1h-5v-6H9v6H4a1 1 0 01-1-1z"/>',
        'tabel'    => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 4v16"/>',
        'laporan'  => '<path d="M7 3h8l4 4v14H7z"/><path d="M15 3v4h4M10 12h6M10 16h6"/>',
        'grafik'   => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'uang'     => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="3"/>',
        'buku'     => '<path d="M4 4h10a4 4 0 014 4v12H8a4 4 0 01-4-4z"/><path d="M4 16a4 4 0 014-4h10"/>',
        'dokumen'  => '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5"/>',
        'kalender' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'grup'     => '<circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-3.6 3-6 7-6s7 2.4 7 6"/><circle cx="17" cy="9" r="2.5"/><path d="M17 14c3 0 5 1.8 5 4.5"/>',
        'bintang'  => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>',
        'unduh'    => '<path d="M12 4v11M7 11l5 5 5-5M4 20h16"/>',
        'saring'   => '<path d="M3 5h18l-7 8v6l-4-2v-4z"/>',
    ];
    return '<svg class="ikon" width="' . $ukuran . '" height="' . $ukuran . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
        . 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$nama] ?? $p['info']) . '</svg>';
}
