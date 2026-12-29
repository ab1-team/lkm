<?php

namespace App\Console\Commands;

use App\Support\Transaksi\IdtpSequence;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class IdtpInit extends Command
{
    protected $signature = 'idtp:init {--lokasi= : Inisialisasi hanya untuk satu lokasi}';

    protected $description = 'Inisialisasi counter idtp dari data transaksi dan real angsuran yang sudah ada';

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

        if (empty($locations)) {
            $this->warn('Tidak ada lokasi/tabel transaksi yang ditemukan.');

            return self::SUCCESS;
        }

        foreach ($locations as $lokasi) {
            $seed = IdtpSequence::seedFor($lokasi);
            $row = $db->table(IdtpSequence::TABLE)->where('lokasi', $lokasi)->first();

            if ($row) {
                $current = (int) $row->last_idtp;
                if ($seed > $current) {
                    $db->table(IdtpSequence::TABLE)->where('lokasi', $lokasi)->update([
                        'last_idtp' => $seed,
                        'updated_at' => now(),
                    ]);
                    $this->info("Lokasi {$lokasi}: counter dinaikkan dari {$current} ke {$seed}.");
                } else {
                    $this->line("Lokasi {$lokasi}: counter tetap {$current} (max data {$seed}).");
                }
                continue;
            }

            $db->table(IdtpSequence::TABLE)->insert([
                'lokasi' => $lokasi,
                'last_idtp' => $seed,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->info("Lokasi {$lokasi}: counter diinisialisasi ke {$seed}.");
        }

        return self::SUCCESS;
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
