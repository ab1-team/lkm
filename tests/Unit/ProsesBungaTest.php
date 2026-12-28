<?php

namespace Tests\Unit;

use App\Support\Simpanan\ProsesBunga;
use PHPUnit\Framework\TestCase;

class ProsesBungaTest extends TestCase
{
    public function test_batch_terakhir_dihitung_dari_jumlah_rekening(): void
    {
        $this->assertTrue(ProsesBunga::apakahBatchTerakhir(0, 30, 0));
        $this->assertTrue(ProsesBunga::apakahBatchTerakhir(0, 30, 30));
        $this->assertFalse(ProsesBunga::apakahBatchTerakhir(0, 30, 31));
        $this->assertTrue(ProsesBunga::apakahBatchTerakhir(30, 30, 31));
        $this->assertTrue(ProsesBunga::apakahBatchTerakhir(30, 30, 60));
    }

    public function test_batch_berikutnya_tidak_membuat_request_kosong(): void
    {
        $this->assertFalse(ProsesBunga::apakahAdaBatchBerikutnya(30, 30));
        $this->assertTrue(ProsesBunga::apakahAdaBatchBerikutnya(30, 31));
        $this->assertFalse(ProsesBunga::apakahAdaBatchBerikutnya(60, 60));
    }

    public function test_token_run_harus_sama_persis(): void
    {
        $this->assertTrue(ProsesBunga::tokenCocok('abc123', 'abc123'));
        $this->assertFalse(ProsesBunga::tokenCocok('abc123', 'abc124'));
        $this->assertFalse(ProsesBunga::tokenCocok('', ''));
        $this->assertFalse(ProsesBunga::tokenCocok(null, 'abc123'));
        $this->assertFalse(ProsesBunga::tokenCocok(['abc'], 'abc'));
        $this->assertFalse(ProsesBunga::tokenCocok('abc', null));
    }

    public function test_nama_kunci_akun_membedakan_lokasi_dan_tanggal(): void
    {
        $this->assertSame(
            'bunga:akun:353:192:2026-06-25',
            ProsesBunga::namaKunciAkun(353, 192, '2026-06-25')
        );
        $this->assertNotSame(
            ProsesBunga::namaKunciAkun(353, 192, '2026-06-25'),
            ProsesBunga::namaKunciAkun(353, 192, '2026-07-25')
        );
    }

    public function test_persentase_dibatasi_0_sampai_100(): void
    {
        $this->assertSame(100, ProsesBunga::persentase(30, 0));
        $this->assertSame(50, ProsesBunga::persentase(15, 30));
        $this->assertSame(100, ProsesBunga::persentase(60, 30));
    }
}
