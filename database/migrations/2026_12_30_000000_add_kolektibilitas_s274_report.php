<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const FILE_KAB = 'SEOJK_KBP274';

    public function up(): void
    {
        if (DB::table('sub_laporan')->where('file_kab', self::FILE_KAB)->exists()) {
            return;
        }

        $urut = (int) DB::table('sub_laporan')->where('id_lap', '34')->max('urut') + 1;

        DB::table('sub_laporan')->insert([
            'nama_laporan' => 'Kolektibilitas Pinjaman (S-274/KO.142/2026)',
            'file' => '0',
            'file_kab' => self::FILE_KAB,
            'urut' => $urut,
            'id_lap' => '34',
        ]);
    }

    public function down(): void
    {
        DB::table('sub_laporan')->where('file_kab', self::FILE_KAB)->delete();
    }
};
