<?php

namespace App\Support\Transaksi;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class IdtpSequence
{
    /**
     * Koneksi khusus agar alokasi idtp tidak ikut rollback transaksi utama.
     *
     * Tabel transaksi_* masih MyISAM, sehingga rollback transaksi Laravel tidak
     * membatalkan baris transaksi yang sudah tertulis. Bila counter memakai
     * koneksi utama, counter bisa rollback sementara transaksi tetap tersimpan.
     */
    public const CONNECTION = 'mysql_idtp';
    public const TABLE = 'idtp_sequences';

    public static function next($lokasi): int
    {
        $lokasi = (int) $lokasi;
        if ($lokasi <= 0) {
            throw new InvalidArgumentException('Lokasi tidak valid untuk alokasi idtp.');
        }

        $db = DB::connection(self::CONNECTION);

        return $db->transaction(function () use ($db, $lokasi) {
            $row = $db->table(self::TABLE)
                ->where('lokasi', $lokasi)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                $db->table(self::TABLE)->insertOrIgnore([
                    'lokasi' => $lokasi,
                    'last_idtp' => self::seedFor($lokasi),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $row = $db->table(self::TABLE)
                    ->where('lokasi', $lokasi)
                    ->lockForUpdate()
                    ->first();
            }

            $next = (int) $row->last_idtp + 1;

            $db->table(self::TABLE)
                ->where('lokasi', $lokasi)
                ->update([
                    'last_idtp' => $next,
                    'updated_at' => now(),
                ]);

            return $next;
        }, 3);
    }

    public static function seedFor($lokasi): int
    {
        $lokasi = (int) $lokasi;
        $db = DB::connection(self::CONNECTION);
        $schema = $db->getSchemaBuilder();

        $candidates = [
            'transaksi_' . $lokasi => 'idtp',
            'real_angsuran_i_' . $lokasi => 'id',
            'real_angsuran_' . $lokasi => 'id',
        ];

        $max = 0;
        foreach ($candidates as $table => $column) {
            if (! $schema->hasTable($table)) {
                continue;
            }

            $value = $db->table($table)->max($column);
            $max = max($max, (int) $value);
        }

        return $max;
    }

    public static function current($lokasi): ?int
    {
        $row = DB::connection(self::CONNECTION)
            ->table(self::TABLE)
            ->where('lokasi', (int) $lokasi)
            ->first();

        return $row ? (int) $row->last_idtp : null;
    }
}
