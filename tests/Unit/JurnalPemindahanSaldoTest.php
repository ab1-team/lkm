<?php

namespace Tests\Unit;

use App\Support\Akuntansi\JurnalPemindahanSaldo;
use PHPUnit\Framework\TestCase;

class JurnalPemindahanSaldoTest extends TestCase
{
    public function test_pemindahan_sesama_akun_kredit_membalik_sisi_jurnal(): void
    {
        $sisi = JurnalPemindahanSaldo::tentukanSisi(
            '3.2.01.01',
            '2.1.05.01',
            'kredit',
            'kredit',
            3
        );

        $this->assertSame([
            'rekening_debit' => '3.2.01.01',
            'rekening_kredit' => '2.1.05.01',
        ], $sisi);
    }

    public function test_pemindahan_sesama_akun_debet_tetap_debit_tujuan(): void
    {
        $sisi = JurnalPemindahanSaldo::tentukanSisi(
            '1.1.01.01',
            '1.1.01.03',
            'debet',
            'debet',
            3
        );

        $this->assertSame([
            'rekening_debit' => '1.1.01.03',
            'rekening_kredit' => '1.1.01.01',
        ], $sisi);
    }

    public function test_pemindahan_beda_saldo_normal_tidak_diubah(): void
    {
        $sisi = JurnalPemindahanSaldo::tentukanSisi(
            '1.1.01.01',
            '2.1.01.02',
            'debet',
            'kredit',
            3
        );

        $this->assertSame([
            'rekening_debit' => '2.1.01.02',
            'rekening_kredit' => '1.1.01.01',
        ], $sisi);
    }

    public function test_jenis_transaksi_selain_pemindahan_tidak_diubah(): void
    {
        $sisi = JurnalPemindahanSaldo::tentukanSisi(
            '3.2.01.01',
            '2.1.05.01',
            'kredit',
            'kredit',
            2
        );

        $this->assertSame([
            'rekening_debit' => '2.1.05.01',
            'rekening_kredit' => '3.2.01.01',
        ], $sisi);
    }

    public function test_saldo_normal_fallback_dari_level_satu(): void
    {
        $this->assertSame('debet', JurnalPemindahanSaldo::saldoNormal('1.1.01.01', null));
        $this->assertSame('debet', JurnalPemindahanSaldo::saldoNormal('5.1.01.01', ''));
        $this->assertSame('kredit', JurnalPemindahanSaldo::saldoNormal('2.1.05.01', null));
        $this->assertSame('kredit', JurnalPemindahanSaldo::saldoNormal('3.2.01.01', null));
        $this->assertSame('kredit', JurnalPemindahanSaldo::saldoNormal('4.1.03.04', null));
    }
}
