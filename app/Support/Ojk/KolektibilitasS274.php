<?php

namespace App\Support\Ojk;

/**
 * Parameter kualitas kolektibilitas dan penyisihan minimum sesuai
 * Surat OJK No. S-274/KO.142/2026 (Lampiran III dan Pasal 107 ayat (2)).
 *
 * Batas hari bersifat inklusif pada kategori yang lebih baik:
 *   s.d. 10 hari          -> Lancar
 *   > 10 s.d. 90 hari     -> Dalam Perhatian Khusus
 *   > 90 s.d. 120 hari    -> Kurang Lancar
 *   > 120 s.d. 180 hari   -> Diragukan
 *   > 180 hari            -> Macet
 *
 * Kelas ini murni (tidak menyentuh database) supaya ambang batas bisa diuji
 * tanpa fixture laporan.
 */
final class KolektibilitasS274
{
    public const REFERENSI = 'Surat OJK No. S-274/KO.142/2026';

    /**
     * Daftar kategori sesuai tabel pada Lampiran III.
     *
     * @return array<int, array{nama: string, prosentase: string, durasi: string, satuan: string, keterangan: string}>
     */
    public static function items(): array
    {
        return [
            [
                'nama' => 'Lancar',
                'prosentase' => '0',
                'durasi' => '10',
                'satuan' => 'hari',
                'keterangan' => 'Tidak terdapat keterlambatan atau terlambat sampai dengan 10 hari',
            ],
            [
                'nama' => 'Dalam Perhatian Khusus',
                'prosentase' => '5',
                'durasi' => '90',
                'satuan' => 'hari',
                'keterangan' => 'Lebih dari 10 hari sampai dengan 90 hari',
            ],
            [
                'nama' => 'Kurang Lancar',
                'prosentase' => '15',
                'durasi' => '120',
                'satuan' => 'hari',
                'keterangan' => 'Lebih dari 90 hari sampai dengan 120 hari',
            ],
            [
                'nama' => 'Diragukan',
                'prosentase' => '50',
                'durasi' => '180',
                'satuan' => 'hari',
                'keterangan' => 'Lebih dari 120 hari sampai dengan 180 hari',
            ],
            [
                'nama' => 'Macet',
                'prosentase' => '100',
                'durasi' => '9999',
                'satuan' => 'hari',
                'keterangan' => 'Lebih dari 180 hari',
            ],
        ];
    }

    /**
     * Indeks kategori (0..4) berdasarkan jumlah hari keterlambatan.
     * Hari negatif dianggap Lancar.
     */
    public static function indeksKategori(float $hari): int
    {
        $hari = max(0, (int) $hari);
        $items = self::items();

        foreach ($items as $index => $item) {
            if ($hari <= (int) $item['durasi']) {
                return $index;
            }
        }

        return count($items) - 1;
    }
}
