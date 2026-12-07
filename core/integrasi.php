<?php
/**
 * Sumber data lintas modul yang dibaca portal (dan nanti modul keuangan / RAPB).
 * Hanya MEMBACA tabel modul; tidak menulis.
 */

/**
 * Pagu RAB RKAT per status komite untuk sekumpulan unit inti pada satu periode SIRKAT.
 *   'terima'   = disetujui komite  ← acuan resmi pagu yang boleh dipakai RAPB
 *   'menunggu' / 'revisi' / 'tolak' = belum / tidak menjadi pagu
 * @param int[]|null $unitIds null = semua unit
 * @return array{terima: float, menunggu: float, revisi: float, tolak: float, program_terima: int, program_total: int}
 */
function pagu_rkat_per_status(?array $unitIds, int $periodeId): array
{
    $hasil = ['terima' => 0.0, 'menunggu' => 0.0, 'revisi' => 0.0, 'tolak' => 0.0, 'program_terima' => 0, 'program_total' => 0];
    if ($unitIds !== null && !$unitIds) {
        return $hasil;
    }
    $filter = $unitIds === null ? '' : ' AND p.core_unit_id IN (' . in_placeholder($unitIds) . ')';
    $param = array_merge([$periodeId], $unitIds ?? []);
    foreach (rows(
        "SELECT rp.status_komite AS st, COUNT(DISTINCT rp.id) AS jml_program, COALESCE(SUM(ri.jumlah), 0) AS pagu
           FROM sirkat_rkat_program rp
           JOIN sirkat_rkat r   ON r.id = rp.rkat_id AND r.periode_id = ?
           JOIN int_peta_unit p ON p.modul_kode = 'sirkat' AND p.unit_modul_id = r.unit_id
           LEFT JOIN sirkat_rab_item ri ON ri.program_id = rp.id
          WHERE 1 = 1$filter GROUP BY rp.status_komite",
        $param
    ) as $r) {
        $st = isset($hasil[$r['st']]) ? $r['st'] : 'menunggu';
        $hasil[$st] += (float) $r['pagu'];
        $hasil['program_total'] += (int) $r['jml_program'];
        $hasil['program_terima'] += $st === 'terima' ? (int) $r['jml_program'] : 0;
    }
    return $hasil;
}
