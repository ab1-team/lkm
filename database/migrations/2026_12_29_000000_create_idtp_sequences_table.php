<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('idtp_sequences')) {
            Schema::create('idtp_sequences', function (Blueprint $table) {
                $table->unsignedInteger('lokasi')->primary();
                $table->unsignedBigInteger('last_idtp')->default(0);
                $table->timestamps();

                $table->engine = 'InnoDB';
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('idtp_sequences');
    }
};
