<?php

namespace Tests\Feature;

use App\Models\Kecamatan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Upload logo kecamatan (/pengaturan/logo/{kec}).
 *
 * Fokus test:
 *   1. file WebP ditolak, tidak boleh tersimpan dengan nama .png;
 *   2. ekstensi file mengikuti isi gambar, bukan nama dari client;
 *   3. logo lama dihapus setelah logo baru berhasil disimpan;
 *   4. file yang bukan gambar / kosong ditolak dengan pesan JSON.
 */
class LogoKecamatanUploadTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        // Hanya matikan middleware auth/aktivasi; SubstituteBindings harus
        // tetap aktif agar {kec} di-resolve menjadi model Kecamatan.
        $this->withoutMiddleware([
            \App\Http\Middleware\Authenticate::class,
            \App\Http\Middleware\Aktif::class,
        ]);
    }

    private function kecamatan(): Kecamatan
    {
        return Kecamatan::query()->orderBy('id')->firstOrFail();
    }

    private function filePng(): UploadedFile
    {
        $data = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        );

        return UploadedFile::fake()->createWithContent('logo.png', $data);
    }

    private function fileJpegDenganNamaPng(): UploadedFile
    {
        $data = base64_decode(
            '/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0a'
            .'HBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAA'
            .'AAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AKp//2Q=='
        );

        return UploadedFile::fake()->createWithContent('logo.png', $data);
    }

    private function fileWebpDenganNamaPng(): UploadedFile
    {
        // WebP 1x1 valid. Isinya WebP, tetapi namanya sengaja .png.
        $data = base64_decode(
            'UklGRjwAAABXRUJQVlA4IDAAAADQAQCdASoBAAEAAUAmJaACdLoB+AADsAD+8ut//NgVzXPv9//S4P0uD9Lg/9KQAAA='
        );

        return UploadedFile::fake()->createWithContent('logo.png', $data);
    }

    public function test_upload_png_disimpan_dengan_ekstensi_png(): void
    {
        $kec = $this->kecamatan();

        $response = $this->put("/pengaturan/logo/{$kec->id}", [
            'logo_kec' => $this->filePng(),
        ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);

        $logo = $response->json('logo');
        $this->assertStringEndsWith('.png', $logo);
        Storage::disk('public')->assertExists('logo/'.$logo);
    }

    public function test_jpeg_dengan_nama_png_tetap_disimpan_sebagai_jpg(): void
    {
        $kec = $this->kecamatan();

        $response = $this->put("/pengaturan/logo/{$kec->id}", [
            'logo_kec' => $this->fileJpegDenganNamaPng(),
        ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);

        $logo = $response->json('logo');
        $this->assertStringEndsWith('.jpg', $logo, 'Ekstensi harus mengikuti isi file, bukan nama dari client.');
        Storage::disk('public')->assertExists('logo/'.$logo);

        $path = Storage::disk('public')->path('logo/'.$logo);
        $this->assertSame('image/jpeg', mime_content_type($path));
    }

    public function test_webp_ditolak_walau_namanya_png(): void
    {
        $kec = $this->kecamatan();
        $logoLama = $kec->logo;

        $response = $this->put("/pengaturan/logo/{$kec->id}", [
            'logo_kec' => $this->fileWebpDenganNamaPng(),
        ]);

        $response->assertStatus(422);
        $response->assertJson(['success' => false]);
        $this->assertStringContainsString('JPG, JPEG, atau PNG', $response->json('msg'));

        $this->assertSame($logoLama, $kec->fresh()->logo);
        $this->assertEmpty(Storage::disk('public')->files('logo'));
    }

    public function test_upload_tanpa_file_ditolak(): void
    {
        $kec = $this->kecamatan();

        $response = $this->put("/pengaturan/logo/{$kec->id}", []);

        $response->assertStatus(422);
        $response->assertJson(['success' => false]);
        $this->assertStringContainsString('Pilih file logo', $response->json('msg'));
    }

    public function test_logo_lama_dihapus_setelah_upload_baru(): void
    {
        $kec = $this->kecamatan();
        $logoLama = 'logo-lama.png';

        Storage::disk('public')->put('logo/'.$logoLama, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        ));

        $kec->logo = $logoLama;
        $kec->save();

        $response = $this->put("/pengaturan/logo/{$kec->id}", [
            'logo_kec' => $this->filePng(),
        ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);

        $logoBaru = $response->json('logo');
        $this->assertNotSame($logoLama, $logoBaru);
        Storage::disk('public')->assertMissing('logo/'.$logoLama);
        Storage::disk('public')->assertExists('logo/'.$logoBaru);
    }
}
