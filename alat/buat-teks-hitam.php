<?php
// Pemakaian: php alat/buat-teks-hitam.php kinerja|bauk|sirkat  (membuat ulang assets/css/teks-hitam.css; jalankan setelah mengubah CSS tema)
// Membuat teks-hitam.css: salin semua aturan yang mewarnai TEKS dengan abu-abu menjadi hitam pekat.
$modul = $argv[1];
$base = "C:/xampp/htdocs/SistemTerintegrasiUIS/modul/$modul/assets/css/";
$berkas = $modul === 'sirkat' ? ['app.css', 'tema-macos.css', 'tema-hijau.css'] : ['app.css', 'tema-kantor.css', 'tema-hijau.css'];
$PROP = '/^(color|fill|-webkit-text-fill-color)\s*:/i';

function hsl3(float $r, float $g, float $b): array {
    $r/=255; $g/=255; $b/=255; $mx=max($r,$g,$b); $mn=min($r,$g,$b); $l=($mx+$mn)/2; $d=$mx-$mn;
    if ($d==0) return [0,0,$l];
    $s = $l>0.5 ? $d/(2-$mx-$mn) : $d/($mx+$mn); return [0,$s,$l];
}
function abu(int $r, int $g, int $b, ?float $a = null): bool {
    [, $s, $l] = hsl3($r, $g, $b);
    if ($s >= 0.22) return false;
    if ($a !== null && $a < 1) return $l < 0.35;              // hitam/abu transparan
    return $l >= 0.28 && $l <= 0.80;
}
function hitamkan(string $v): string {
    $v = preg_replace_callback('/#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/', function ($m) {
        $x = $m[1]; if (strlen($x)==3) $x = $x[0].$x[0].$x[1].$x[1].$x[2].$x[2];
        return abu(hexdec(substr($x,0,2)), hexdec(substr($x,2,2)), hexdec(substr($x,4,2))) ? '#111111' : $m[0];
    }, $v);
    return preg_replace_callback('/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(?:,\s*([\d.]+)\s*)?\)/', function ($m) {
        return abu((int)$m[1], (int)$m[2], (int)$m[3], isset($m[4]) && $m[4] !== '' ? (float)$m[4] : null) ? '#111111' : $m[0];
    }, $v);
}
function pisah(string $s): array { $o=[]; $d=0; $b=''; foreach (str_split($s) as $c) { if ($c=='('||$c=='[') $d++; if ($c==')'||$c==']') $d--; if ($c==','&&$d==0){$o[]=$b;$b='';} else $b.=$c; } $o[]=$b; return $o; }
function sel(string $s): ?string {
    $s = trim($s);
    if (strpos($s, '::placeholder') !== false || strpos($s, ':disabled') !== false || strpos($s, '.nol') !== false) return null;
    if (preg_match('/^html\.tema-kantor\.tema-hijau:not\(#_\)(.*)$/s', $s, $m)) return $s;
    if (preg_match('/^html\.tema-kantor:not\(#_\)(.*)$/s', $s)) return $s;
    if (preg_match('/^html\.tema-kantor(.*)$/s', $s, $m)) return 'html.tema-kantor:not(#_)' . $m[1];
    if (preg_match('/^html\.tema-hijau:not\(#_\)(.*)$/s', $s)) return $s;
    if (preg_match('/^(:where\(html\.tema-kantor\)|html:where\(\.tema-kantor\))(:not\(#_\))?(.*)$/s', $s, $m)) return 'html.tema-kantor:not(#_)' . $m[3];
    if (preg_match('/^(html|:root)(?![\w.#-])(.*)$/s', $s, $m)) return 'html:not(#_)' . $m[2];
    if (preg_match('/^body\b(.*)$/s', $s, $m)) return 'html:not(#_) body' . $m[1];
    return 'html:not(#_) ' . $s;
}
function proses(string $css, string $PROP): string {
    $out=''; $i=0; $n=strlen($css);
    while ($i<$n) {
        $a = strpos($css, '{', $i); if ($a===false) break;
        $kepala = trim(substr($css, $i, $a-$i));
        $d=1; $j=$a+1; while ($j<$n && $d>0) { if ($css[$j]=='{') $d++; elseif ($css[$j]=='}') $d--; $j++; }
        $isi = substr($css, $a+1, $j-$a-2); $i=$j;
        if ($kepala==='') continue;
        if ($kepala[0]==='@') {
            if (preg_match('/^@(media|container|supports)/', $kepala)) { $dalam = proses($isi, $PROP); if (trim($dalam)!=='') $out .= "$kepala {\n$dalam}\n"; }
            continue;
        }
        $decl=[];
        foreach (preg_split('/;(?![^(]*\))/', $isi) as $dk) {
            $dk = trim($dk); if ($dk==='' || !preg_match($PROP, $dk)) continue;
            $baru = hitamkan($dk); if ($baru===$dk) continue;
            $baru = preg_replace('/\s*!important\s*$/i', '', $baru) . ' !important';
            $decl[] = $baru;
        }
        if (!$decl) continue;
        $sels=[]; foreach (pisah($kepala) as $s) { $t = sel($s); if ($t!==null) $sels[]=$t; }
        if (!$sels) continue;
        $out .= implode(",\n", $sels) . ' { ' . implode('; ', $decl) . "; }\n";
    }
    return $out;
}
$hasil = "/* Teks hitam pekat (dibuat otomatis, 14 Nov 2026): semua warna teks abu-abu diganti #111. Dimuat TERAKHIR. */\n";
foreach ($berkas as $b) {
    $css = preg_replace('~/\*.*?\*/~s', '', file_get_contents($base . $b));
    $hasil .= "/* dari $b */\n" . proses($css, $PROP);
}
$hasil .= "\nhtml:not(#_) body { --teks: #111; --teks-2: #111; --teks-3: #1c1c1c; --teks-4: #333; --teks-data: #000; }\n";
file_put_contents($base . 'teks-hitam.css', $hasil);
echo "$modul: " . strlen($hasil) . " byte\n";
