<?php
// Pemakaian: php alat/paritas-tema.php  (jalankan ulang setelah mengubah aturan ukuran di modul/*/assets/css/teks-hitam.css; aturan baru diletakkan SEBELUM blok PARITAS)
// Menyalin aturan UKURAN ke kedua tampilan (Kantor & Hijau klasik) dengan kekhususan tinggi agar keduanya sama persis.
const PENANDA = "/* === PARITAS KANTOR & HIJAU KLASIK (otomatis) === */";
const PENANDA_LAMA = "/* === PARITAS HIJAU KLASIK (otomatis) === */";
$awalHijau = 'html.tema-hijau.tema-hijau.tema-hijau.tema-hijau.tema-hijau:not(#_):not(#_):not(#_) body';
$props = '/^(font-size|line-height|font-weight|letter-spacing|padding(-top|-right|-bottom|-left)?|margin(-top|-right|-bottom|-left)?|width|min-width|max-width|height|min-height|max-height|gap|border(-top|-right|-bottom|-left)?(-width|-style)?|border-radius|box-sizing|white-space|text-align|vertical-align|display|align-items|justify-content|flex[a-z-]*|overflow|text-indent)$/';
foreach (['kinerja', 'bauk', 'sirkat'] as $m) {
    $f = "C:/xampp/htdocs/SistemTerintegrasiUIS/modul/$m/assets/css/teks-hitam.css";
    $s = file_get_contents($f);
    foreach ([PENANDA, PENANDA_LAMA] as $pn) { $p = strpos($s, $pn); if ($p !== false) { $s = rtrim(substr($s, 0, $p)) . "\n"; } }
    $awalKantor = $m === 'sirkat'
        ? 'html:not(.tema-hijau):not(.tema-hijau):not(.tema-hijau):not(#_):not(#_):not(#_) body'
        : 'html.tema-kantor:not(.tema-hijau):not(.tema-hijau):not(.tema-hijau):not(#_):not(#_):not(#_) body';
    $bersih = preg_replace('~/\*.*?\*/~s', '', $s);
    $kedalaman = 0; $buf = ''; $aturan = []; $isi = ''; $sel = ''; $at = false;
    $n = strlen($bersih);
    for ($i = 0; $i < $n; $i++) {
        $c = $bersih[$i];
        if ($c === '{') {
            if ($kedalaman === 0) { $sel = trim($buf); $buf = ''; $isi = ''; $kedalaman = 1; $at = ($sel !== '' && $sel[0] === '@'); continue; }
            $kedalaman++; $isi .= $c; continue;
        }
        if ($c === '}') {
            $kedalaman--;
            if ($kedalaman === 0) { if (!$at) $aturan[] = [$sel, $isi]; $isi = ''; continue; }
            $isi .= $c; continue;
        }
        if ($kedalaman === 0) { $buf .= $c; } else { $isi .= $c; }
    }
    $outH = []; $outK = [];
    foreach ($aturan as [$sel, $isi]) {
        $bagian = array_map('trim', explode(',', $sel));
        $okH = []; $okK = [];
        foreach ($bagian as $b) { if (strpos($b, 'html:not(#_) body') === 0) { $sisa = substr($b, strlen('html:not(#_) body')); $okH[] = $awalHijau . $sisa; $okK[] = $awalKantor . $sisa; } }
        if (count($okH) !== count($bagian)) continue;
        $dekl = [];
        foreach (array_filter(array_map('trim', explode(';', $isi))) as $d) {
            if (strpos($d, ':') === false) continue;
            [$k, $v] = array_map('trim', explode(':', $d, 2));
            if (preg_match($props, $k) && stripos($v, '!important') !== false) $dekl[] = "$k: $v";
        }
        if ($dekl) { $j = ' { ' . implode('; ', $dekl) . '; }'; $outH[] = implode(', ', $okH) . $j; $outK[] = implode(', ', $okK) . $j; }
    }
    $blok = "\n" . PENANDA . "\n" . implode("\n", $outK) . "\n" . implode("\n", $outH) . "\n";
    file_put_contents($f, $s . $blok);
    echo "$m: " . count($outH) . " aturan x2\n";
}
