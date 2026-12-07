<div class="kartu">
  <div class="kartu-kepala">
    <div>
      <h2><?= $p ? 'Sunting Program Kerja' : 'Tambah Program Kerja' ?></h2>
      <p class="ket"><?= e($unit['nama']) ?> · <?= e(label_periode($periode)) ?></p>
    </div>
    <div class="aksi">
      <a class="btn btn-garis" href="<?= e(base_url('index.php?h=rkat')) ?>"><?= ikon('kembali', 15) ?> Kembali ke Lembar</a>
    </div>
  </div>

  <?php
  $bolehEdit = $bolehEdit ?? false;
  ?>

  <?php if (!$bolehEdit): ?>
    <div class="kartu-isi" style="padding-bottom:0">
      <div class="notif notif-info">
        <div>
          <b>Hanya dapat dibaca.</b>
          <?php if (can('isi_rkat') && unit_terkunci((int) $dok['unit_id'])): ?>
            Unit ini dikunci oleh admin,
          <?php else: ?>
            Dokumen berstatus <b><?= e(STATUS_DOK[$dok['status']]['label'] ?? $dok['status']) ?></b>
            <?= can('isi_rkat') ? '' : 'dan peran Anda tidak mengisi formulir unit' ?>,
          <?php endif; ?>
          sehingga isian di bawah ini tidak dapat diubah. Seluruh keterangan
          program tetap tertera lengkap.
        </div>
      </div>
    </div>
  <?php endif; ?>

  <form method="post" id="formProgram">
    <?= csrf_field() ?>
    <input type="hidden" name="op" value="simpan">
    <input type="hidden" name="id" value="<?= (int) ($p['id'] ?? 0) ?>">
        <?php if (!$bolehEdit): ?><fieldset disabled style="border:0;padding:0;margin:0;min-width:0"><?php endif; ?>

    <div class="kartu-isi" style="border-bottom:1px solid var(--garis)">
      <h3 style="color:var(--hijau-700)">A. Identitas Indikator Renop</h3>
      <p class="bantuan mb12">
        Pilih kode Renop yang ditugaskan kepada unit Anda. Rumusan indikator, target, PIC, dan
        lapisan prioritas akan mengikuti dokumen Renop secara otomatis.
      </p>

      <div class="form-baris">
        <label class="fl" for="kode_renop">Kode Renop <span class="wajib">*</span></label>
        <select id="kode_renop" name="kode_renop" required class="isi-unit">
          <option value="">Pilih kode Renop</option>
          <?php
          $grup = [];
          foreach ($indikator as $i) {
              $grup[$i['prioritas']][] = $i;
          }
          foreach (['P1', 'P2', 'P3', 'Rutin', 'Non-Renop'] as $pri):
              if (empty($grup[$pri])) continue; ?>
            <optgroup label="<?= e(PRIORITAS[$pri]['label']) ?> (<?= count($grup[$pri]) ?>)">
              <?php foreach ($grup[$pri] as $i): ?>
                <option value="<?= e($i['kode']) ?>" <?= $kodeTerpilih === $i['kode'] ? 'selected' : '' ?>>
                  <?= e($i['kode']) ?> · <?= e(mb_strimwidth($i['indikator'], 0, 110, '…')) ?>
                </option>
              <?php endforeach; ?>
            </optgroup>
          <?php endforeach; ?>
        </select>
      </div>

      <div id="kotakIndikator" class="form-grid" style="display:none">
        <div>
          <label class="fl">Indikator Renop</label>
          <textarea class="isi-auto" id="vIndikator" rows="3" readonly></textarea>
        </div>
        <div>
          <label class="fl">Target Renop</label>
          <input type="text" class="isi-auto" id="vTarget" readonly>
          <label class="fl mt12">PIC / Unit Pengampu</label>
          <input type="text" class="isi-auto" id="vPic" readonly>
        </div>
        <div>
          <label class="fl">Lapisan Prioritas</label>
          <div id="vPrioritas" style="padding-top:5px"></div>
          <p class="bantuan" id="vKetPrioritas"></p>
        </div>
      </div>
    </div>

    <div class="kartu-isi" style="border-bottom:1px solid var(--garis)">
      <h3 style="color:var(--hijau-700)">B. Program Kerja yang Diusulkan</h3>

      <div class="form-baris">
        <label class="fl" for="program">Program Kerja Usulan <span class="wajib">*</span></label>
        <textarea id="program" name="program" rows="2" required class="isi-unit"
          placeholder="Nama kegiatan yang konkret dan dapat dilaksanakan, beserta skalanya."><?= e($p['program'] ?? '') ?></textarea>
      </div>

      <div class="form-baris">
        <label class="fl" for="justifikasi">Justifikasi / Analisis Kesenjangan <span class="wajib">*</span></label>
        <textarea id="justifikasi" name="justifikasi" rows="4" required class="isi-unit"
          placeholder="Berapa capaian sekarang, berapa target Renop, dan apa penyebab jaraknya."><?= e($p['justifikasi'] ?? '') ?></textarea>
      </div>

      <div class="form-baris">
        <label class="fl" for="mekanisme">Tahapan Kegiatan</label>
        <textarea id="mekanisme" name="mekanisme" rows="3" class="isi-unit"
          placeholder="Tahapan pelaksanaan: siapa pelaksananya, kapan, dan bagaimana caranya."><?= e($p['mekanisme'] ?? '') ?></textarea>
      </div>

      <div class="form-baris">
        <label class="fl" for="analisis_risiko">Analisis Risiko</label>
        <textarea id="analisis_risiko" name="analisis_risiko" rows="3" class="isi-unit"
          placeholder="Akibat yang timbul bila kegiatan ini tidak dilaksanakan."><?= e($p['analisis_risiko'] ?? '') ?></textarea>
      </div>

      <div class="form-grid dua">
        <div>
          <label class="fl" for="status_program">Status Program</label>
          <select id="status_program" name="status_program" class="isi-unit">
            <?php foreach (STATUS_PROGRAM as $s): ?>
              <option <?= ($p['status_program'] ?? '') === $s ? 'selected' : '' ?>><?= e($s) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="fl" for="sumber_dana">Sumber Dana</label>
          <select id="sumber_dana" name="sumber_dana" class="isi-unit">
            <?php foreach (SUMBER_DANA as $s): ?>
              <option <?= ($p['sumber_dana'] ?? 'RKAT Unit') === $s ? 'selected' : '' ?>><?= e($s) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="form-baris mt12">
        <label class="fl" for="baseline">Capaian Tahun Sebelumnya (baseline)</label>
        <textarea id="baseline" name="baseline" rows="3" class="isi-unit"
          placeholder="Capaian faktual tahun sebelumnya, lalu tautan dokumen buktinya."><?= e($p['baseline'] ?? '') ?></textarea>
                <p class="bantuan mb0">
          Kolom ini boleh dikosongkan bila tahun sebelumnya memang belum ada capaian.
          Tetapi <b>bila diisi, wajib disertai tautan dokumen bukti</b> — laporan,
          berita acara, sertifikat, atau tangkapan layar sistem — yang menunjukkan
          capaian itu benar-benar ada. Capaian tanpa bukti tidak dapat ditelaah komite.
        </p>
      </div>
    </div>

    <div class="kartu-isi" style="border-bottom:1px solid var(--garis)">
      <h3 style="color:var(--hijau-700)">C. Target Terukur &amp; Jadwal Pelaksanaan</h3>
      <p class="bantuan mb12">
        <?= e(label_periode($periode)) ?> berjalan <b>September <?= e($periode['tahun'] - 1) ?>
        sampai Agustus <?= e($periode['tahun']) ?></b>. Triwulan tanpa target tetap diisi angka <b>0</b>.
      </p>

      <div class="form-baris">
        <label class="fl" for="indikator_keluaran">Indikator Keluaran (output terukur) <span class="wajib">*</span></label>
        <textarea id="indikator_keluaran" name="indikator_keluaran" rows="2" required class="isi-unit"
          placeholder="Keluaran yang dapat dihitung dan diverifikasi, bukan proses."><?= e($p['indikator_keluaran'] ?? '') ?></textarea>
      </div>

            <div class="form-baris">
        <label class="fl" for="kpi">Key Performance Indicator (KPI)</label>
        <textarea id="kpi" name="kpi" rows="2" class="isi-unit"
          placeholder="Ukuran keberhasilan program: persentase, waktu proses, atau jumlah capaian."><?= e($p['kpi'] ?? '') ?></textarea>
      </div>

      <div class="form-grid dua">
        <div>
          <label class="fl" for="satuan">Satuan <span class="wajib">*</span></label>
          <select id="satuan" name="satuan" required class="isi-unit">
            <option value="">Pilih satuan</option>
            <?php foreach (SATUAN_TARGET as $s): ?>
              <option <?= ($p['satuan'] ?? '') === $s ? 'selected' : '' ?>><?= e($s) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="fl" for="cara_akumulasi">Cara Akumulasi</label>
          <select id="cara_akumulasi" name="cara_akumulasi" class="isi-unit">
            <?php foreach (array_keys(CARA_AKUMULASI) as $c): ?>
              <option <?= ($p['cara_akumulasi'] ?? 'Jumlah (akumulasi TW)') === $c ? 'selected' : '' ?>>
                <?= e($c) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="form-grid mt12" style="grid-template-columns:repeat(5,1fr)">
        <?php foreach (TRIWULAN as $kode => $nama): $f = strtolower($kode); ?>
          <div>
            <label class="fl" for="<?= $f ?>"><?= e($nama) ?></label>
            <input type="number" step="any" id="<?= $f ?>" name="<?= $f ?>" class="isi-unit tw"
                   value="<?= $p && $p[$f] !== null ? e(rtrim(rtrim((string) $p[$f], '0'), '.')) : '' ?>">
          </div>
        <?php endforeach; ?>
        <div>
          <label class="fl">Target Tahunan</label>
          <input type="text" id="targetTahunan" class="isi-auto" readonly>
        </div>
      </div>

      <div class="form-baris mt12">
        <label class="fl" for="lama_jam">Lama Pekerjaan (satuan jam)</label>
        <input type="number" step="any" min="0" id="lama_jam" name="lama_jam" class="isi-unit"
               value="<?= ($p['lama_jam'] ?? null) !== null ? e(rtrim(rtrim((string) $p['lama_jam'], '0'), '.')) : '' ?>"
               placeholder="Perkiraan jumlah jam kerja, misalnya 7.5">
        <p class="bantuan">
          Perkiraan jam kerja yang dibutuhkan untuk menyelesaikan program ini.
          Biarkan kosong bila belum diketahui; kosong tidak sama dengan nol jam.
        </p>
      </div>
    </div>

    <div class="kartu-isi">
      <h3 style="color:var(--hijau-700)">D. Jadwal, PIC &amp; Bukti Monev</h3>

      <?php
      $tglProgram = $p ? tanggal_program([(int) $p['id']])[(int) $p['id']] ?? [] : [];
      ?>
      <div class="form-baris">
        <label class="fl">Tanggal Pelaksanaan</label>
        <div class="daftar-tanggal sel-tanggal">
          <?php foreach ($tglProgram as $t): ?>
            <input type="date" name="tanggal[]" class="isi-unit tanggal<?= $t['perkiraan'] ? ' perkiraan' : '' ?>"
                   value="<?= e($t['tanggal']) ?>"
                   <?= $t['perkiraan'] ? 'title="Perkiraan dari jadwal triwulan lama, mohon dipersempit"' : '' ?>>
          <?php endforeach; ?>
          <input type="date" name="tanggal[]" class="isi-unit tanggal" value="">
          <button type="button" class="tambah-tanggal">+ tanggal</button>
        </div>
      </div>

      <div class="form-baris">
        <label class="fl" for="pic_program">PIC Penanggung Jawab Program</label>
        <input type="text" id="pic_program" name="pic_program" maxlength="190" class="isi-unit"
               value="<?= e($p['pic_program'] ?? '') ?>"
               placeholder="Nama atau jabatan penanggung jawab kegiatan ini">
      </div>

      <div class="form-baris">
                <label class="fl" for="bukti">Bukti / Dokumen Verifikasi</label>
        <textarea id="bukti" name="bukti" rows="3" class="isi-unit"
          placeholder="SK panitia, daftar hadir, materi, tanda terima usulan, laporan kegiatan …"><?= e($p['bukti'] ?? '') ?></textarea>
        <p class="bantuan mb0">
          Boleh dikosongkan. Kolom ini tidak lagi ditampilkan pada lembar Program
          Kerja dan tidak lagi menghalangi pengajuan dokumen. Isinya tetap
          tersimpan dan tetap ikut pada <b>ekspor Excel</b>; <b>cetak PDF tidak
          lagi memuatnya</b>.
        </p>
      </div>

      <?php if ($p): ?>
        <div class="notif notif-info mt12">
          <div>
            Kode Program: <b><?= e($p['kode_program'] ?: '—') ?></b>.
            Gunakan kode ini untuk merinci item biaya pada halaman
            <a href="<?= e(base_url('index.php?h=rab&program=' . $p['id'])) ?>">Rincian Anggaran</a>.
          </div>
        </div>
      <?php endif; ?>
    </div>

    <?php if (!$bolehEdit): ?></fieldset><?php endif; ?>

    <div class="modal-kaki" style="border-radius:0 0 var(--radius) var(--radius)">
      <?php if ($bolehEdit): ?>
        <a class="btn btn-garis" href="<?= e(base_url('index.php?h=rkat')) ?>">Batal</a>
        <button class="btn btn-utama" type="submit">
          <?= $p ? 'Simpan Perubahan' : 'Simpan Program' ?>
        </button>
      <?php else: ?>
                <a class="btn btn-utama" href="<?= e(base_url('index.php?h=rkat')) ?>">
          <?= ikon('kembali', 15) ?> Kembali ke Lembar
        </a>
      <?php endif; ?>
    </div>
  </form>
</div>

<script>
  window.PETA_INDIKATOR = <?= json_encode($petaInd, JSON_UNESCAPED_UNICODE) ?>;
  window.KELAS_PRIORITAS = <?= json_encode(
      array_map(fn($v) => ['label' => $v['label'], 'kelas' => 'pri-' . $v['warna']], PRIORITAS),
      JSON_UNESCAPED_UNICODE
  ) ?>;
</script>
