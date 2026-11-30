<?php

namespace App\Console\Commands;

use App\Models\Kecamatan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OptimizeReportIndexes extends Command
{
    protected $signature = 'lkm:optimize-report-indexes
                            {--lokasi= : Hanya proses satu lokasi (id kecamatan)}
                            {--dry-run : Tampilkan SQL tanpa menjalankannya}';

    protected $description = 'Tambahkan index yang dipakai laporan keuangan ke tabel per-lokasi';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $lokasiOption = $this->option('lokasi');

        $lokasiIds = $lokasiOption
            ? [(int) $lokasiOption]
            : Kecamatan::orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $added = 0;
        $skipped = 0;

        foreach ($lokasiIds as $lokasiId) {
            foreach ($this->indexDefinitions() as $pattern => $indexes) {
                $table = sprintf($pattern, $lokasiId);

                if (! Schema::hasTable($table)) {
                    continue;
                }

                $columnsInTable = Schema::getColumnListing($table);

                foreach ($indexes as $indexName => $columns) {
                    $missing = array_diff($columns, $columnsInTable);

                    if (! empty($missing)) {
                        $this->warn("  ! {$table}.{$indexName} dilewati, kolom tidak ada: " . implode(', ', $missing));
                        $skipped++;

                        continue;
                    }

                    if ($this->indexExists($table, $indexName)) {
                        continue;
                    }

                    $this->addIndex($table, $indexName, $columns, $dryRun);
                    $added++;
                }
            }
        }

        foreach ($this->globalIndexDefinitions() as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $columnsInTable = Schema::getColumnListing($table);

            foreach ($indexes as $indexName => $columns) {
                $missing = array_diff($columns, $columnsInTable);

                if (! empty($missing)) {
                    $this->warn("  ! {$table}.{$indexName} dilewati, kolom tidak ada: " . implode(', ', $missing));
                    $skipped++;

                    continue;
                }

                if ($this->indexExists($table, $indexName)) {
                    continue;
                }

                $this->addIndex($table, $indexName, $columns, $dryRun);
                $added++;
            }
        }

        $this->newLine();
        $this->info(($dryRun ? '[dry-run] ' : '') . "Selesai. Index ditambahkan: {$added}, dilewati: {$skipped}.");

        return self::SUCCESS;
    }

    /**
     * Index untuk tabel yang dibuat per lokasi.
     *
     * Nama tabel memakai pola sprintf; %d diganti id kecamatan.
     */
    private function indexDefinitions(): array
    {
        return [
            'pinjaman_anggota_%d' => [
                'idx_pa_nia' => ['nia'],
                'idx_pa_agent' => ['id_agent'],
                'idx_pa_status' => ['status', 'jenis_pinjaman', 'tgl_cair'],
                'idx_pa_tgl_cair' => ['tgl_cair'],
                'idx_pa_tgl_lunas' => ['tgl_lunas'],
            ],
            'pinjaman_kelompok_%d' => [
                'idx_pk_status' => ['status', 'tgl_cair'],
                'idx_pk_tgl_lunas' => ['tgl_lunas'],
                'idx_pk_id_kel' => ['id_kel'],
            ],
            'real_angsuran_i_%d' => [
                'idx_rai_loan_tgl' => ['loan_id', 'tgl_transaksi'],
                'idx_rai_tgl' => ['tgl_transaksi'],
            ],
            'rencana_angsuran_i_%d' => [
                'idx_rni_loan_tempo' => ['loan_id', 'jatuh_tempo'],
                'idx_rni_tempo' => ['jatuh_tempo'],
            ],
            'real_angsuran_%d' => [
                'idx_ra_loan_tgl' => ['loan_id', 'tgl_transaksi'],
                'idx_ra_tgl' => ['tgl_transaksi'],
            ],
            'rencana_angsuran_%d' => [
                'idx_rn_loan_tempo' => ['loan_id', 'jatuh_tempo'],
                'idx_rn_tempo' => ['jatuh_tempo'],
            ],
            'anggota_%d' => [
                'idx_anggota_desa' => ['desa'],
            ],
        ];
    }

    /**
     * Index untuk tabel global (tidak per lokasi).
     */
    private function globalIndexDefinitions(): array
    {
        return [
            'desa' => [
                'idx_desa_kd_desa' => ['kd_desa'],
            ],
        ];
    }

    private function indexExists(string $table, string $indexName): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $indexName)
            ->exists();
    }

    private function addIndex(string $table, string $indexName, array $columns, bool $dryRun): void
    {
        $columnSql = implode(', ', array_map(fn ($column) => '`' . $column . '`', $columns));
        $sql = "ALTER TABLE `{$table}` ADD INDEX `{$indexName}` ({$columnSql})";

        if ($dryRun) {
            $this->line('[dry-run] ' . $sql);

            return;
        }

        $this->line('  + ' . $sql);
        DB::statement($sql);
    }
}
