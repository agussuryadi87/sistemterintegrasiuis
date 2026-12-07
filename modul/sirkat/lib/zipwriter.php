<?php
final class ZipWriter
{
    private array $berkas = [];

    public function tambah(string $nama, string $isi): void
    {
        $crc = crc32($isi);

        $metode = 0;
        $data   = $isi;
        if (function_exists('gzdeflate')) {
            $padat = @gzdeflate($isi, 6);
            if ($padat !== false && strlen($padat) < strlen($isi)) {
                $metode = 8;
                $data   = $padat;
            }
        }

        $this->berkas[] = [
            'nama'        => $nama,
            'crc'         => $crc,
            'ukuran'      => strlen($isi),
            'terkompresi' => $data,
            'metode'      => $metode,
        ];
    }

    public function keluarkan(): string
    {
        $waktu  = $this->waktuDos();
        $isi    = '';
        $pusat  = '';
        $offset = 0;

        foreach ($this->berkas as $f) {
            $panjang = strlen($f['terkompresi']);

            $kepala = pack('V', 0x04034b50)
                    . pack('v', 20)
                    . pack('v', 0)
                    . pack('v', $f['metode'])
                    . pack('v', $waktu['jam'])
                    . pack('v', $waktu['tanggal'])
                    . pack('V', $f['crc'])
                    . pack('V', $panjang)
                    . pack('V', $f['ukuran'])
                    . pack('v', strlen($f['nama']))
                    . pack('v', 0);

            $isi .= $kepala . $f['nama'] . $f['terkompresi'];

            $pusat .= pack('V', 0x02014b50)
                    . pack('v', 20)
                    . pack('v', 20)
                    . pack('v', 0)
                    . pack('v', $f['metode'])
                    . pack('v', $waktu['jam'])
                    . pack('v', $waktu['tanggal'])
                    . pack('V', $f['crc'])
                    . pack('V', $panjang)
                    . pack('V', $f['ukuran'])
                    . pack('v', strlen($f['nama']))
                    . pack('v', 0)
                    . pack('v', 0)
                    . pack('v', 0)
                    . pack('v', 0)
                    . pack('V', 32)
                    . pack('V', $offset)
                    . $f['nama'];

            $offset += strlen($kepala) + strlen($f['nama']) + $panjang;
        }

        $akhir = pack('V', 0x06054b50)
               . pack('v', 0) . pack('v', 0)
               . pack('v', count($this->berkas))
               . pack('v', count($this->berkas))
               . pack('V', strlen($pusat))
               . pack('V', $offset)
               . pack('v', 0);

        return $isi . $pusat . $akhir;
    }

    private function waktuDos(): array
    {
        $t = getdate();
        return [
            'tanggal' => (($t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday'],
            'jam'     => ($t['hours'] << 11) | ($t['minutes'] << 5) | (int) ($t['seconds'] / 2),
        ];
    }
}
