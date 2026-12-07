<?php
// Pemakaian: php alat/buat-tema-hijau.php kinerja|bauk  (membuat ulang assets/css/tema-hijau.css dari tema-kantor.css; blok tambahan banner/jam di akhir berkas perlu ditambahkan ulang)
// Membuat tema-hijau.css dari tema-kantor.css: salin aturan berwarna biru/navy dengan warna diganti hijau #0c2c25.
$modul = $argv[1];
$src = "C:/xampp/htdocs/SistemTerintegrasiUIS/modul/$modul/assets/css/tema-kantor.css";
$css = file_get_contents($src);
$css = preg_replace('~/\*.*?\*/~s', '', $css);

function hsl(float $r, float $g, float $b): array {
    $r/=255; $g/=255; $b/=255; $mx=max($r,$g,$b); $mn=min($r,$g,$b); $l=($mx+$mn)/2; $d=$mx-$mn;
    if ($d==0) return [0,0,$l];
    $s = $l>0.5 ? $d/(2-$mx-$mn) : $d/($mx+$mn);
    if ($mx==$r) $h=fmod((($g-$b)/$d),6); elseif ($mx==$g) $h=($b-$r)/$d+2; else $h=($r-$g)/$d+4;
    $h*=60; if ($h<0) $h+=360; return [$h,$s,$l];
}
function rgb(float $h, float $s, float $l): array {
    $c=(1-abs(2*$l-1))*$s; $x=$c*(1-abs(fmod($h/60,2)-1)); $m=$l-$c/2;
    if ($h<60){[$r,$g,$b]=[$c,$x,0];} elseif($h<120){[$r,$g,$b]=[$x,$c,0];} elseif($h<180){[$r,$g,$b]=[0,$c,$x];} elseif($h<240){[$r,$g,$b]=[0,$x,$c];} elseif($h<300){[$r,$g,$b]=[$x,0,$c];} else {[$r,$g,$b]=[$c,0,$x];}
    return [round(($r+$m)*255), round(($g+$m)*255), round(($b+$m)*255)];
}
function hijau(int $r, int $g, int $b): ?array {
    [$h,$s,$l] = hsl($r,$g,$b);
    if ($h < 190 || $h > 265) return null;
    if ($s < ($l > 0.7 ? 0.12 : 0.25)) return null;
    if ($l <= 0.55) { return rgb(168, 0.57, $l <= 0.3 ? 0.11 : 0.11 + ($l - 0.3) * 0.5); }
    return rgb(168, $l > 0.85 ? 0.22 : 0.30, $l);
}
function warna(string $v): string {
    $v = preg_replace_callback('/#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/', function ($m) {
        $x = $m[1]; if (strlen($x)==3) $x = $x[0].$x[0].$x[1].$x[1].$x[2].$x[2];
        $r = hijau(hexdec(substr($x,0,2)), hexdec(substr($x,2,2)), hexdec(substr($x,4,2)));
        return $r ? sprintf('#%02x%02x%02x', ...$r) : $m[0];
    }, $v);
    return preg_replace_callback('/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(,\s*[\d.]+\s*)?\)/', function ($m) {
        $r = hijau((int)$m[1], (int)$m[2], (int)$m[3]);
        if (!$r) return $m[0];
        return (isset($m[4]) && $m[4] !== '' ? 'rgba(' : 'rgb(') . "$r[0], $r[1], $r[2]" . ($m[4] ?? '') . ')';
    }, $v);
}
function selektor(string $sel): ?string {
    $sel = trim($sel);
    if (preg_match('/^html\.tema-kantor(:not\(#_\))?(.*)$/s', $sel, $m)) return 'html.tema-kantor.tema-hijau:not(#_)' . $m[2];
    if (preg_match('/^:where\(html\.tema-kantor\)(:not\(#_\))?(.*)$/s', $sel, $m)) return 'html.tema-kantor.tema-hijau:not(#_)' . $m[2];
    if (preg_match('/^html:where\(\.tema-kantor\)(:not\(#_\))?(.*)$/s', $sel, $m)) return 'html.tema-kantor.tema-hijau:not(#_)' . $m[2];
    return null;
}
function pisah(string $s): array { // pisah daftar selektor pada koma tingkat atas
    $o=[]; $d=0; $b=''; foreach (str_split($s) as $c) { if ($c=='('||$c=='[') $d++; if ($c==')'||$c==']') $d--; if ($c==','&&$d==0){$o[]=$b;$b='';} else $b.=$c; } $o[]=$b; return $o;
}
function proses(string $css): string {
    $out=''; $i=0; $n=strlen($css);
    while ($i<$n) {
        $a = strpos($css, '{', $i); if ($a===false) break;
        $kepala = trim(substr($css, $i, $a-$i));
        $d=1; $j=$a+1; while ($j<$n && $d>0) { if ($css[$j]=='{') $d++; elseif ($css[$j]=='}') $d--; $j++; }
        $isi = substr($css, $a+1, $j-$a-2);
        $i = $j;
        if ($kepala === '') continue;
        if ($kepala[0]==='@') {
            if (preg_match('/^@(media|container|supports)/', $kepala)) { $dalam = proses($isi); if (trim($dalam)!=='') $out .= "$kepala {\n$dalam}\n"; }
            continue;
        }
        $sels = [];
        foreach (pisah($kepala) as $s) { $t = selektor($s); if ($t !== null) $sels[] = $t; }
        if (!$sels) continue;
        // gunakan hanya deklarasi yang berubah
        $decl = [];
        foreach (preg_split('/;(?![^(]*\))/', $isi) as $dk) {
            $dk = trim($dk); if ($dk==='') continue;
            $baru = warna($dk);
            $decl[] = $baru;
        }
        if ($decl) $out .= implode(",\n", $sels) . " { " . implode('; ', $decl) . "; }\n";
    }
    return $out;
}
$hasil = "/* Tema \"Hijau klasik\" — dibuat otomatis dari tema-kantor.css (alat: ganti biru/navy menjadi hijau #0c2c25). Aktif bila <html> ber-kelas tema-hijau. */\n"
       . proses($css);
file_put_contents("C:/xampp/htdocs/SistemTerintegrasiUIS/modul/$modul/assets/css/tema-hijau.css", $hasil);
echo $modul . ': ' . strlen($hasil) . " byte, " . substr_count($hasil, "\n") . " baris\n";
