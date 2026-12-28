<?php

namespace App\Support\Akuntansi;

class JurnalPemindahanSaldo
{
    public const JENIS_TRANSAKSI = 3;

    /**
     * Menentukan akun debit dan kredit untuk jurnal umum.
     *
     * Pada Pemindahan Saldo, saldo akun sumber berkurang dan akun tujuan
     * bertambah. Untuk akun bersaldo normal kredit (kewajiban, ekuitas,
     * pendapatan), pengurangan sumber dicatat di debit dan penambahan tujuan
     * dicatat di kredit. Untuk akun bersaldo normal debit, arah jurnal tetap
     * debit tujuan dan kredit sumber.
     *
     * @return array{rekening_debit: string, rekening_kredit: string}
     */
    public static function tentukanSisi(
        string $kodeSumber,
        string $kodeTujuan,
        ?string $mutasiSumber,
        ?string $mutasiTujuan,
        int|string $jenisTransaksi
    ): array {
        $normalSumber = self::saldoNormal($kodeSumber, $mutasiSumber);
        $normalTujuan = self::saldoNormal($kodeTujuan, $mutasiTujuan);

        $pemindahanSesamaKredit = (int) $jenisTransaksi === self::JENIS_TRANSAKSI
            && $normalSumber === 'kredit'
            && $normalTujuan === 'kredit';

        if ($pemindahanSesamaKredit) {
            return [
                'rekening_debit' => $kodeSumber,
                'rekening_kredit' => $kodeTujuan,
            ];
        }

        return [
            'rekening_debit' => $kodeTujuan,
            'rekening_kredit' => $kodeSumber,
        ];
    }

    public static function saldoNormal(string $kodeAkun, ?string $jenisMutasi): string
    {
        $mutasi = strtolower(trim((string) $jenisMutasi));

        if (in_array($mutasi, ['debet', 'debit', 'kredit'], true)) {
            return $mutasi === 'kredit' ? 'kredit' : 'debet';
        }

        $lev1 = explode('.', $kodeAkun)[0] ?? '';

        return in_array($lev1, ['1', '5'], true) ? 'debet' : 'kredit';
    }
}
