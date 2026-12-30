<?php

namespace Tests\Unit;

use App\Support\Ojk\KolektibilitasS274;
use PHPUnit\Framework\TestCase;

class KolektibilitasS274Test extends TestCase
{
    public function test_batas_kategori_inklusif_sesuai_tabel(): void
    {
        $this->assertSame(0, KolektibilitasS274::indeksKategori(-5));
        $this->assertSame(0, KolektibilitasS274::indeksKategori(0));
        $this->assertSame(0, KolektibilitasS274::indeksKategori(10));

        $this->assertSame(1, KolektibilitasS274::indeksKategori(11));
        $this->assertSame(1, KolektibilitasS274::indeksKategori(90));

        $this->assertSame(2, KolektibilitasS274::indeksKategori(91));
        $this->assertSame(2, KolektibilitasS274::indeksKategori(120));

        $this->assertSame(3, KolektibilitasS274::indeksKategori(121));
        $this->assertSame(3, KolektibilitasS274::indeksKategori(180));

        $this->assertSame(4, KolektibilitasS274::indeksKategori(181));
        $this->assertSame(4, KolektibilitasS274::indeksKategori(3650));
    }

    public function test_nama_dan_prosentase_penyisihan_minimum(): void
    {
        $items = KolektibilitasS274::items();

        $this->assertSame(
            ['Lancar', 'Dalam Perhatian Khusus', 'Kurang Lancar', 'Diragukan', 'Macet'],
            array_column($items, 'nama')
        );
        $this->assertSame(
            ['0', '5', '15', '50', '100'],
            array_column($items, 'prosentase')
        );
    }
}
