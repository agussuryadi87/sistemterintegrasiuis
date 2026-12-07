<?php

$gaya = $lkGaya ?? 'terang';
if (!in_array($gaya, ['terang', 'fajar', 'pekat'], true)) { $gaya = 'terang'; }

$palet = [
    'terang' => [
        'bidang'      => [[0, '#ffffff'], [1, '#eef5f2']],
        'girih'       => '#2a6b5c', 'girih_opasitas' => '.07',
        'kisi'        => '#dfece7',
        'tepi'        => '#c49a45', 'tepi_opasitas'  => '.22',
        'rangka'      => '#4f8575',
        'lantai'      => '#8bb5a8',
        'bentang'     => '#b2cfc5',
        'tanah'       => '#1c5649',
        'arsir'       => '#8bb5a8', 'arsir_opasitas' => '.75',
        'pelat'       => '#ffffff', 'pelat_opasitas' => '.92',
        'redam_atas'  => '#ffffff', 'redam_bawah' => '#ffffff',
    ],
    'fajar' => [
        'bidang'      => [[0, '#ffffff'], [0.40, '#f7fbf9'],
                          [0.405, '#1c5649'], [1, '#0b2922']],
        'girih'       => '#2a6b5c', 'girih_opasitas' => '.07',
        'kisi'        => '#dfece7',
        'tepi'        => '#c49a45', 'tepi_opasitas'  => '.26',
        'rangka'      => '#d6e5de',
        'lantai'      => '#8cbcae',
        'bentang'     => '#5f9183',
        'tanah'       => '#f1f7f4',
        'arsir'       => '#8cbcae', 'arsir_opasitas' => '.7',
        'pelat'       => '#ffffff', 'pelat_opasitas' => '.34',
        'redam_atas'  => '#ffffff', 'redam_bawah' => '#0b2922',
    ],
    'pekat' => [
        'bidang'      => [[0, '#15483e'], [0.55, '#102f29'], [1, '#0b2922']],
        'girih'       => '#8cbcae', 'girih_opasitas' => '.085',
        'kisi'        => '#2a6b5c',
        'tepi'        => '#c49a45', 'tepi_opasitas'  => '.34',
        'rangka'      => '#a8ccc0',
        'lantai'      => '#55917f',
        'bentang'     => '#2f7566',
        'tanah'       => '#d6e5de',
        'arsir'       => '#4f9281', 'arsir_opasitas' => '.8',
        'pelat'       => '#d6e5de', 'pelat_opasitas' => '.22',
        'redam_atas'  => '#0b2922', 'redam_bawah' => '#0b2922',
    ],
][$gaya];

const LK_LANTAI = 34;
const LK_TANAH  = 700;

const LK_GESER  = 120;

$massa = [
    [  70, 230, 5, 6],
    [ 316, 150, 3, 4],
    [ 482,  96, 2, 3],
    [1452, 130, 4, 4],
];
?>
<div class="lk-panggung lk-<?= e($gaya) ?>" aria-hidden="true">
    <svg class="lk-svg" viewBox="0 0 1600 900" preserveAspectRatio="xMidYMax slice"
       xmlns="http://www.w3.org/2000/svg" role="presentation" focusable="false">
    <defs>
      <linearGradient id="lkBidang" x1="0" y1="0" x2="0" y2="1">
        <?php foreach ($palet['bidang'] as [$posisi, $warna]): ?>
          <stop offset="<?= $posisi ?>" stop-color="<?= $warna ?>"/>
        <?php endforeach; ?>
      </linearGradient>

      <pattern id="lkGirih" width="160" height="160" patternUnits="userSpaceOnUse">
        <g fill="none" stroke="<?= $palet['girih'] ?>" stroke-width="1.2"
           vector-effect="non-scaling-stroke">
          <path d="M24 24 H136 V136 H24 Z"/>
          <path d="M80 1 L159 80 L80 159 L1 80 Z"/>
          <circle cx="80" cy="80" r="30"/>
        </g>
      </pattern>

      <pattern id="lkKisi" width="100" height="100" patternUnits="userSpaceOnUse">
        <path d="M100 0 H0 V100" fill="none" stroke="<?= $palet['kisi'] ?>"
              stroke-width="1" vector-effect="non-scaling-stroke"/>
      </pattern>

      <radialGradient id="lkPelat" cx="0.5" cy="0.5" r="0.5">
        <stop offset="0"   stop-color="<?= $palet['pelat'] ?>" stop-opacity="<?= $palet['pelat_opasitas'] ?>"/>
        <stop offset="0.55" stop-color="<?= $palet['pelat'] ?>" stop-opacity="<?= (float) $palet['pelat_opasitas'] * 0.62 ?>"/>
        <stop offset="1"   stop-color="<?= $palet['pelat'] ?>" stop-opacity="0"/>
      </radialGradient>

      <linearGradient id="lkRedamAtas" x1="0" y1="0" x2="0" y2="1">
        <stop offset="0" stop-color="<?= $palet['redam_atas'] ?>" stop-opacity=".85"/>
        <stop offset="1" stop-color="<?= $palet['redam_atas'] ?>" stop-opacity="0"/>
      </linearGradient>
      <linearGradient id="lkRedamBawah" x1="0" y1="1" x2="0" y2="0">
        <stop offset="0" stop-color="<?= $palet['redam_bawah'] ?>" stop-opacity=".85"/>
        <stop offset="1" stop-color="<?= $palet['redam_bawah'] ?>" stop-opacity="0"/>
      </linearGradient>
    </defs>

    <rect width="1600" height="900" fill="url(#lkBidang)"/>

    <rect width="1600" height="900" fill="url(#lkGirih)"
          opacity="<?= $palet['girih_opasitas'] ?>"/>

    <rect width="1600" height="900" fill="url(#lkKisi)" opacity=".7"/>

    <g stroke="<?= $palet['tepi'] ?>" stroke-opacity="<?= $palet['tepi_opasitas'] ?>"
       stroke-width="1" fill="none" vector-effect="non-scaling-stroke">
      <path d="M150 0 V900"/>
    </g>

        <g transform="translate(0,<?= LK_GESER ?>)">

    <g class="lk-elevasi" fill="none" stroke-linecap="square"
       vector-effect="non-scaling-stroke">

      <?php foreach ($massa as $i => [$x, $w, $lantai, $bentang]):
          $tinggi = $lantai * LK_LANTAI;
          $atas   = LK_TANAH - $tinggi;
      ?>
        <g class="lk-massa" style="--d:<?= round($i * 0.08, 2) ?>s">
          <rect x="<?= $x ?>" y="<?= $atas ?>" width="<?= $w ?>" height="<?= $tinggi ?>"
                stroke="<?= $palet['rangka'] ?>" stroke-width="1.6"/>

          <?php for ($l = 1; $l < $lantai; $l++): $y = $atas + $l * LK_LANTAI; ?>
            <path d="M<?= $x ?> <?= $y ?> H<?= $x + $w ?>"
                  stroke="<?= $palet['lantai'] ?>" stroke-width="1"/>
          <?php endfor; ?>

          <?php for ($b = 1; $b < $bentang; $b++): $bx = round($x + $b * ($w / $bentang), 1); ?>
            <path d="M<?= $bx ?> <?= $atas ?> V<?= LK_TANAH ?>"
                  stroke="<?= $palet['bentang'] ?>" stroke-width="1"/>
          <?php endfor; ?>

          <path d="M<?= $x - 10 ?> <?= $atas ?> H<?= $x + $w + 10 ?>"
                stroke="<?= $palet['rangka'] ?>" stroke-width="2"/>
        </g>
      <?php endforeach; ?>

      <g class="lk-massa" style="--d:.34s">
        <rect x="1086" y="430" width="30" height="270"
              stroke="<?= $palet['rangka'] ?>" stroke-width="1.6"/>
        <path d="M1086 430 Q1101 398 1116 430" stroke="<?= $palet['rangka'] ?>" stroke-width="1.6"/>
                <path d="M1086 470 H1116 M1086 510 H1116"
              stroke="<?= $palet['lantai'] ?>" stroke-width="1"/>

        <rect x="1150" y="556" width="220" height="144"
              stroke="<?= $palet['rangka'] ?>" stroke-width="1.6"/>
        <path d="M1150 614 H1370" stroke="<?= $palet['lantai'] ?>" stroke-width="1"/>
        <?php for ($b = 1; $b < 5; $b++): $bx = 1150 + $b * 44; ?>
          <path d="M<?= $bx ?> 556 V700" stroke="<?= $palet['bentang'] ?>" stroke-width="1"/>
        <?php endfor; ?>

        <path d="M1150 556 Q1260 424 1370 556" stroke="<?= $palet['rangka'] ?>" stroke-width="1.8"/>
        <path d="M1182 556 Q1260 462 1338 556" stroke="<?= $palet['lantai'] ?>" stroke-width="1.1"/>

        <rect x="1404" y="466" width="30" height="234"
              stroke="<?= $palet['rangka'] ?>" stroke-width="1.6"/>
        <path d="M1404 466 Q1419 436 1434 466" stroke="<?= $palet['rangka'] ?>" stroke-width="1.6"/>
                <path d="M1404 506 H1434 M1404 546 H1434"
              stroke="<?= $palet['lantai'] ?>" stroke-width="1"/>
      </g>
    </g>

    <g vector-effect="non-scaling-stroke">
      <path d="M40 <?= LK_TANAH ?> H1560" stroke="<?= $palet['tanah'] ?>"
            stroke-width="1.6" fill="none"/>
      <g stroke="<?= $palet['arsir'] ?>" stroke-width="1"
         stroke-opacity="<?= $palet['arsir_opasitas'] ?>" fill="none">
        <?php for ($hx = 40; $hx <= 1560; $hx += 22): ?>
          <path d="M<?= $hx ?> <?= LK_TANAH + 26 ?> L<?= $hx + 26 ?> <?= LK_TANAH ?>"/>
        <?php endfor; ?>
      </g>
    </g>

    </g>

    <ellipse cx="800" cy="452" rx="372" ry="330" fill="url(#lkPelat)"/>

        <rect x="0" y="0" width="1600" height="150" fill="url(#lkRedamAtas)"/>
    <rect x="0" y="<?= LK_TANAH + LK_GESER + 30 ?>" width="1600"
          height="<?= max(0, 900 - (LK_TANAH + LK_GESER + 30)) ?>"
          fill="url(#lkRedamBawah)"/>
  </svg>
</div>
