<?php

namespace App\Console\Commands;

use App\Support\Transaksi\IdtpSequence;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class IdtpAudit extends Command
{
    protected $signature = 'idtp:audit {--lokasi= : Audit hanya untuk satu lokasi}';

    protected $description = 'Audit idtp yang dipakai lintas pinjaman/tanggal atau tidak sesuai counter';

    public function handle(): int
    {
        $db = DB::connection(IdtpSequence::CONNECTION);
        $lokasiOption = $this->option('lokasi');

        if ($lokasiOption !== null) {
            if (! ctype_digit((string) $lokasiOption) || (int) $lokasiOption <= 0) {
                $this->error('Lokasi harus berupa angka positif.');

                return self::FAILURE;
            }
            $locations = [(int) $lokasiOption];
        } else {
            $locations = $this->discoverLocations($db);
        }

        $issues = 0;

        foreach ($locations as $lokasi) {
            $table = 'transaksi_' . $lokasi;
            if (! $db->getSchemaBuilder()->hasTable($table)) {
                continue;
            }

            $duplicates = $db->table($table)
                ->selectRaw(
                    "idtp, " .
                    "COUNT(DISTINCT CASE WHEN id_pinj_i <> 0 THEN CONCAT('i:', id_pinj_i) " .
                    "WHEN id_pinj <> 0 THEN CONCAT('k:', id_pinj) ELSE '0' END) AS loan_count, " .
                    "COUNT(DISTINCT tgl_transaksi) AS tgl_count, " .
                    "COUNT(*) AS row_count, " .
                    "GROUP_CONCAT(DISTINCT CASE WHEN id_pinj_i <> 0 THEN CONCAT('i:', id_pinj_i) " .
                    "WHEN id_pinj <> 0 THEN CONCAT('k:', id_pinj) ELSE '0' END ORDER BY 1 SEPARATOR ',') AS loans"
                )
                ->where('idtp', '<>', 0)
                ->groupBy('idtp')
                ->havingRaw('loan_count > 1 OR tgl_count > 1')
                ->orderBy('idtp')
                ->get();

            foreach ($duplicates as $row) {
                $issues++;
                $this->warn(
                    "Lokasi {$lokasi} DUPLIKAT idtp={$row->idtp}: " .
                    "loan_count={$row->loan_count}, tgl_count={$row->tgl_count}, " .
                    "rows={$row->row_count}, loans={$row->loans}"
                );
            }

            $counter = IdtpSequence::current($lokasi);
            $maxTransaksi = (int) $db->table($table)->max('idtp');
            $maxReal = 0;
            $realTable = 'real_angsuran_i_' . $lokasi;
            if ($db->getSchemaBuilder()->hasTable($realTable)) {
                $maxReal = (int) $db->table($realTable)->max('id');
            }
            $realKelompokTable = 'real_angsuran_' . $lokasi;
            if ($db->getSchemaBuilder()->hasTable($realKelompokTable)) {
                $maxReal = max($maxReal, (int) $db->table($realKelompokTable)->max('id'));
            }

            $maxData = max($maxTransaksi, $maxReal);
            if ($counter === null) {
                $issues++;
                $this->warn("Lokasi {$lokasi} COUNTER BELUM ADA (max data={$maxData}). Jalankan idtp:init.");
            } elseif ($maxData > $counter) {
                $issues++;
                $this->warn("Lokasi {$lokasi} COUNTER TERTINGGAL: counter={$counter}, max data={$maxData}.");
            }
        }

        if ($issues === 0) {
            $this->info('Audit idtp selesai: tidak ditemukan masalah.');

            return self::SUCCESS;
        }

        $this->warn("Audit idtp selesai: ditemukan {$issues} masalah.");

        return self::FAILURE;
    }

    private function discoverLocations($db): array
    {
        $database = $db->getDatabaseName();
        $tables = DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', $database)
            ->where(function ($query) {
                $query->where('TABLE_NAME', 'like', 'transaksi_%')
                    ->orWhere('TABLE_NAME', 'like', 'real_angsuran_i_%')
                    ->orWhere('TABLE_NAME', 'like', 'real_angsuran_%');
            })
            ->pluck('TABLE_NAME');

        $locations = [];
        foreach ($tables as $table) {
            if (preg_match('/^(?:transaksi|real_angsuran_i|real_angsuran)_(\d+)$/', $table, $matches)) {
                $lokasi = (int) $matches[1];
                if ($lokasi > 0) {
                    $locations[$lokasi] = $lokasi;
                }
            }
        }

        ksort($locations);

        return array_values($locations);
    }
}
