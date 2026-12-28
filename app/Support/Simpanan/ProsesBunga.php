<?php

namespace App\Support\Simpanan;

class ProsesBunga
{
    public const LIMIT_BATCH = 30;
    public const TTL_KUNCI_RUN = 1800;
    public const TTL_KUNCI_AKUN = 120;
    public const WAIT_KUNCI_AKUN = 5;

    public static function namaKunciRun($lokasi, $tahun, $bulan): string
    {
        return 'bunga:lock:' . $lokasi . ':' . $tahun . '-' . $bulan;
    }

    public static function namaKunciAkun($lokasi, $idSimp, string $tanggal): string
    {
        return 'bunga:akun:' . $lokasi . ':' . $idSimp . ':' . $tanggal;
    }

    public static function tokenCocok($tokenRequest, $tokenTersimpan): bool
    {
        return is_string($tokenRequest)
            && $tokenRequest !== ''
            && is_string($tokenTersimpan)
            && $tokenTersimpan !== ''
            && hash_equals($tokenTersimpan, $tokenRequest);
    }

    public static function apakahBatchTerakhir(int $start, int $limit, int $count): bool
    {
        return ($start + $limit) >= $count;
    }

    public static function apakahAdaBatchBerikutnya(int $nextStart, int $count): bool
    {
        return $nextStart < $count;
    }

    public static function persentase(int $nextStart, int $count): int
    {
        if ($count <= 0) {
            return 100;
        }

        return max(0, min(100, (int) floor($nextStart / $count * 100)));
    }
}
