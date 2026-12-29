<?php

namespace Tests\Unit;

use App\Support\Transaksi\IdtpSequence;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IdtpSequenceTest extends TestCase
{
    private const LOKASI_UJI = 999999;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bersihkanCounter();
    }

    protected function tearDown(): void
    {
        $this->bersihkanCounter();
        parent::tearDown();
    }

    private function bersihkanCounter(): void
    {
        DB::connection(IdtpSequence::CONNECTION)
            ->table(IdtpSequence::TABLE)
            ->where('lokasi', self::LOKASI_UJI)
            ->delete();
    }

    public function test_mengalokasikan_nomor_berurutan_dan_menyimpan_counter(): void
    {
        $this->assertSame(1, IdtpSequence::next(self::LOKASI_UJI));
        $this->assertSame(2, IdtpSequence::next(self::LOKASI_UJI));
        $this->assertSame(3, IdtpSequence::next(self::LOKASI_UJI));
        $this->assertSame(3, IdtpSequence::current(self::LOKASI_UJI));
    }

    public function test_lokasi_tidak_valid_ditolak(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        IdtpSequence::next(0);
    }
}
