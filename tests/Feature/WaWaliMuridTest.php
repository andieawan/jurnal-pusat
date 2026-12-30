<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\WaKirim;
use App\Services\WaGateway;
use App\Support\Dates;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Wali kelas menekan satu tombol → WA otomatis ke wali murid siswa yang tidak hadir, lewat gateway sendiri (antre + jeda). */
class WaWaliMuridTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['absensi.wa' => ['url' => 'http://wa.test:3000', 'user' => 'jurnal', 'pass' => 'rahasia', 'per_menit' => 10, 'jeda_min' => 0, 'jeda_maks' => 0]]);
        Student::whereKey(1)->update(['telp_ortu' => '6281234567801', 'nama_ortu' => 'Pak Satu']);
        Student::whereKey(2)->update(['telp_ortu' => '6281234567802']);
        // siswa 3 tanpa nomor HP
    }

    private function absen(array $status)
    {
        return $this->actingAs($this->wali)->post('/absensi', ['mode' => 'wali', 'class' => 1, 'date' => Dates::today(), 'status' => $status + [1 => 'H', 2 => 'H', 3 => 'H', 4 => 'H']]);
    }

    public function test_tombol_kirim_mengantre_lalu_penjadwal_mengirim_sekali(): void
    {
        $hari = Dates::today();
        $this->absen([1 => 'S', 2 => 'A', 3 => 'I']);
        $this->get("/absensi?mode=wali&class=1&date=$hari")->assertSee('Kirim WA otomatis ke 3 wali murid');

        $this->post('/absensi/wa', ['mode' => 'wali', 'class' => 1, 'date' => $hari])->assertSessionHas('success', fn ($m) => str_contains($m, '2 pesan') && str_contains($m, '1 siswa belum punya nomor'));
        $this->assertSame(2, WaKirim::where('status', 'antre')->count());

        Http::fake(['wa.test:3000/send/message' => Http::response(['code' => 'SUCCESS', 'results' => ['status' => 'success']])]);
        $this->assertSame(2, WaGateway::proses(0, false));
        Http::assertSent(fn (Request $r) => $r['phone'] === '6281234567801' && str_contains($r['message'], 'sakit') && str_contains($r['message'], 'Pak Satu')
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('jurnal:rahasia')));
        $this->get("/absensi?mode=wali&class=1&date=$hari")->assertSee('WA terkirim');

        // tombol ditekan lagi: tidak dikirim dobel
        $this->post('/absensi/wa', ['mode' => 'wali', 'class' => 1, 'date' => $hari])->assertSessionHas('warning');
        $this->assertSame(0, WaKirim::where('status', 'antre')->count());
        // status berubah (A → I): boleh dikirim ulang
        $this->absen([1 => 'S', 2 => 'I']);
        $this->post('/absensi/wa', ['mode' => 'wali', 'class' => 1, 'date' => $hari])->assertSessionHas('success', fn ($m) => str_contains($m, '1 pesan'));
    }

    public function test_gagal_dicoba_ulang_lalu_ditandai_gagal(): void
    {
        $this->absen([1 => 'A']);
        $this->post('/absensi/wa', ['mode' => 'wali', 'class' => 1, 'date' => Dates::today()]);
        Http::fake(['*' => Http::response(['code' => 'ERROR', 'message' => 'not on whatsapp'], 400)]);
        foreach (range(1, WaGateway::MAKS_PERCOBAAN) as $i) {
            WaGateway::proses(0, false);
        }
        $w = WaKirim::sole();
        $this->assertSame('gagal', $w->status);
        $this->assertStringContainsString('not on whatsapp', $w->galat);
    }

    public function test_hanya_wali_kelasnya_dan_tanpa_gateway_tombol_tidak_ada(): void
    {
        $this->absen([1 => 'A']);
        $this->actingAs($this->guru)->post('/absensi/wa', ['mode' => 'wali', 'class' => 1, 'date' => Dates::today()])->assertForbidden();
        $this->assertSame(0, WaKirim::count());
        config(['absensi.wa.url' => '']);
        $this->actingAs($this->wali)->get('/absensi?mode=wali&class=1&date='.Dates::today())->assertDontSee('Kirim WA otomatis')->assertSee('Kirim WA');
    }
}
