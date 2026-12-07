<?php

function ikon_jalur(string $nama): string
{
    static $daftar = [
        'beranda'    => '<path d="M3 10.2 12 3l9 7.2"/><path d="M5.4 9.3V21h13.2V9.3"/><path d="M9.6 21v-6.3h4.8V21"/>',
        'program'    => '<path d="M8 4H6a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2"/>'
                      . '<rect x="8.5" y="2.5" width="7" height="3.6" rx="1.2"/><path d="M8.6 11h6.8M8.6 15h4.4"/>',
        'anggaran'   => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 9.5h18"/>'
                      . '<path d="M7.6 14h3.2M15 14h1.8"/>',
        'monev'      => '<path d="M3.5 3.5v17h17"/><path d="M7 14.6 10.6 10l3 2.8L20 6.4"/>',
        'periksa'    => '<path d="M9 11.4 11.8 14 21.2 4.6"/>'
                      . '<path d="M20.4 12.2V19a2 2 0 0 1-2 2H5.6a2 2 0 0 1-2-2V5.4a2 2 0 0 1 2-2h10"/>',
        'verifikasi' => '<path d="M12 21.4s7.4-3.7 7.4-9.3V5.3L12 2.6 4.6 5.3v6.8c0 5.6 7.4 9.3 7.4 9.3z"/>'
                      . '<path d="M9.3 11.9 11.2 13.8 14.9 10.1"/>',
        'rekap'      => '<path d="M3.5 3.5v17h17"/><rect x="7" y="11.5" width="2.8" height="6"/>'
                      . '<rect x="11.6" y="7.6" width="2.8" height="9.9"/><rect x="16.2" y="13.6" width="2.8" height="3.9"/>',
        'acuan'      => '<path d="M4 19.2A2.4 2.4 0 0 1 6.4 16.8H20"/>'
                      . '<path d="M6.4 2.4H20v19.2H6.4A2.4 2.4 0 0 1 4 19.2V4.8a2.4 2.4 0 0 1 2.4-2.4z"/>'
                      . '<path d="M8.6 7.2h7.6M8.6 11h5"/>',
        'pengguna'   => '<path d="M16.8 20.8v-1.9a3.8 3.8 0 0 0-3.8-3.8H5.8A3.8 3.8 0 0 0 2 18.9v1.9"/>'
                      . '<circle cx="9.4" cy="7.4" r="3.8"/><path d="M22 20.8v-1.9a3.8 3.8 0 0 0-2.9-3.7"/>'
                      . '<path d="M15.6 3.5a3.8 3.8 0 0 1 0 7.4"/>',
        'kunci'      => '<circle cx="7.6" cy="15.6" r="4.4"/><path d="M10.8 12.4 20.4 2.8"/><path d="M17.2 6 20 8.8"/><path d="M14.8 8.4l2.4 2.4"/>',
        'profil'     => '<path d="M19.6 20.8v-1.9a3.8 3.8 0 0 0-3.8-3.8H8.2a3.8 3.8 0 0 0-3.8 3.8v1.9"/>'
                      . '<circle cx="12" cy="7.4" r="3.8"/>',
        'menu'       => '<path d="M3.5 6.5h17M3.5 12h17M3.5 17.5h17"/>',
        'panel'      => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/>',
        'keluar'     => '<path d="M9.6 21H5.4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4.2"/>'
                      . '<path d="M16.2 16.6 20.8 12l-4.6-4.6"/><path d="M20.8 12H9.4"/>',
        'tambah'     => '<path d="M12 5.2v13.6M5.2 12h13.6"/>',
        'simpan'     => '<path d="M19.6 21H4.4A1.4 1.4 0 0 1 3 19.6V4.4A1.4 1.4 0 0 1 4.4 3h11.8L21 7.8v11.8A1.4 1.4 0 0 1 19.6 21z"/>'
                      . '<path d="M16.8 21v-7.6H7.2V21"/><path d="M7.2 3v4.8h6.6"/>',
        'sunting'    => '<path d="M11.2 4.6H4.4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h13a2 2 0 0 0 2-2v-6.8"/>'
                      . '<path d="M17.6 3.1a2.1 2.1 0 0 1 3 3L12.4 14.3l-4 .9.9-4z"/>',
        'hapus'      => '<path d="M3.8 6.4h16.4"/><path d="M8.6 6.4V4.6a1.6 1.6 0 0 1 1.6-1.6h3.6a1.6 1.6 0 0 1 1.6 1.6v1.8"/>'
                      . '<path d="M18.4 6.4V20a1.6 1.6 0 0 1-1.6 1.6H7.2A1.6 1.6 0 0 1 5.6 20V6.4"/>'
                      . '<path d="M10.2 11v5.6M13.8 11v5.6"/>',
        'salin'      => '<rect x="8.6" y="8.6" width="12.4" height="12.4" rx="2"/>'
                      . '<path d="M5 15.4H4.4A1.4 1.4 0 0 1 3 14V4.4A1.4 1.4 0 0 1 4.4 3H14a1.4 1.4 0 0 1 1.4 1.4V5"/>',
        'tutup'      => '<path d="M17.6 6.4 6.4 17.6M6.4 6.4l11.2 11.2"/>',
        'centang'    => '<path d="M4.8 12.6 9.6 17.4 19.2 6.6"/>',
        'silang'     => '<circle cx="12" cy="12" r="9"/><path d="M14.8 9.2 9.2 14.8M9.2 9.2l5.6 5.6"/>',
        'seru'       => '<path d="M10.3 3.9 1.9 18a2 2 0 0 0 1.7 3h16.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/>'
                      . '<path d="M12 9.4v4.2M12 17.4h.01"/>',
        'info'       => '<circle cx="12" cy="12" r="9"/><path d="M12 16.2v-4.6M12 8.2h.01"/>',
        'unduh'      => '<path d="M20.4 15.6v3.8a1.6 1.6 0 0 1-1.6 1.6H5.2a1.6 1.6 0 0 1-1.6-1.6v-3.8"/>'
                      . '<path d="M7.4 10.6 12 15.2l4.6-4.6"/><path d="M12 15.2V3.8"/>',
        'cetak'      => '<path d="M6.4 9.2V3.4h11.2v5.8"/>'
                      . '<path d="M6.4 18.4H4.6a1.8 1.8 0 0 1-1.8-1.8V11a1.8 1.8 0 0 1 1.8-1.8h14.8A1.8 1.8 0 0 1 21.2 11v5.6a1.8 1.8 0 0 1-1.8 1.8h-1.8"/>'
                      . '<rect x="6.4" y="14.6" width="11.2" height="6"/>',
        'cari'       => '<circle cx="10.6" cy="10.6" r="7.1"/><path d="M20.5 20.5l-4.9-4.9"/>',
        'kiri'       => '<path d="M14.6 18.4 8.2 12l6.4-6.4"/>',
        'kanan'      => '<path d="M9.4 5.6 15.8 12l-6.4 6.4"/>',
        'kembali'    => '<path d="M19.6 12H4.4"/><path d="M10.6 5.8 4.4 12l6.2 6.2"/>',
        'kosong'     => '<path d="M21 14.4h-5l-1.6 2.4H9.6L8 14.4H3"/>'
                      . '<path d="M6.2 4.6 3 14.4v4.2a1.8 1.8 0 0 0 1.8 1.8h14.4a1.8 1.8 0 0 0 1.8-1.8v-4.2L17.8 4.6A1.8 1.8 0 0 0 16.2 3.4H7.8a1.8 1.8 0 0 0-1.6 1.2z"/>',
        'dokumen'    => '<path d="M14.2 2.6H6.6a2 2 0 0 0-2 2v14.8a2 2 0 0 0 2 2h10.8a2 2 0 0 0 2-2V7.8z"/>'
                      . '<path d="M14.2 2.6v5.2h5.2"/><path d="M8.6 13h6.8M8.6 17h4.4"/>',
        'dompet'     => '<path d="M20 7.4V6a2 2 0 0 0-2-2H5.6A2.6 2.6 0 0 0 3 6.6v10.8A2.6 2.6 0 0 0 5.6 20H18a2 2 0 0 0 2-2v-1.4"/>'
                      . '<path d="M21.2 10.4h-4.4a1.8 1.8 0 0 0 0 3.6h4.4z"/>',
        'kalender'   => '<rect x="3.4" y="5.2" width="17.2" height="16" rx="2"/><path d="M3.4 10h17.2"/>'
                      . '<path d="M8.2 2.8v4.4M15.8 2.8v4.4"/>',
        'gedung'     => '<path d="M4.4 21V5.4a2 2 0 0 1 2-2h11.2a2 2 0 0 1 2 2V21"/><path d="M2.6 21h18.8"/>'
                      . '<path d="M8.6 7.6h1.8M13.6 7.6h1.8M8.6 12h1.8M13.6 12h1.8"/><path d="M10 21v-4.4h4V21"/>',
        'gembok'     => '<rect x="4.2" y="10.4" width="15.6" height="10.4" rx="2"/>'
                      . '<path d="M7.8 10.4V7.2a4.2 4.2 0 0 1 8.4 0v3.2"/><path d="M12 14.6v2.2"/>',
        'mata'       => '<path d="M1.8 12S5.6 5.2 12 5.2 22.2 12 22.2 12 18.4 18.8 12 18.8 1.8 12 1.8 12z"/>'
                      . '<circle cx="12" cy="12" r="3.1"/>',
        'mata-tutup' => '<path d="M9.6 5.5A8.9 8.9 0 0 1 12 5.2c6.4 0 10.2 6.8 10.2 6.8a17 17 0 0 1-2.7 3.6"/>'
                      . '<path d="M6.3 6.4A17 17 0 0 0 1.8 12S5.6 18.8 12 18.8a9.4 9.4 0 0 0 4-.86"/>'
                      . '<path d="M10 10.1a3.1 3.1 0 0 0 4.3 4.3"/><path d="M3 3l18 18"/>',
        'masuk'      => '<path d="M14.4 3h4.2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4.2"/>'
                      . '<path d="M9.4 16.6 14 12 9.4 7.4"/><path d="M14 12H3.2"/>',
    ];
    return $daftar[$nama] ?? '';
}

function ikon(string $nama, int $ukuran = 18, string $kelas = ''): string
{
    $jalur = ikon_jalur($nama);
    if ($jalur === '') {
        return '';
    }
    return '<svg class="ikon' . ($kelas !== '' ? ' ' . $kelas : '') . '"'
         . ' width="' . $ukuran . '" height="' . $ukuran . '" viewBox="0 0 24 24"'
         . ' fill="none" stroke="currentColor" stroke-width="1.7"'
         . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"'
         . ' focusable="false">' . $jalur . '</svg>';
}
