<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Student;
use App\Models\User;
use App\Models\WaKirim;
use App\Support\WhatsApp;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Kirim WhatsApp otomatis ke wali murid lewat gateway sendiri (GOWA: go-whatsapp-web-multidevice, REST POST /send/message).
 * Wali kelas menekan satu tombol → pesan masuk antrean → penjadwal mengirim pelan-pelan (beberapa per menit, jeda acak)
 * supaya nomor WA sekolah tidak dianggap spam. Satu siswa hanya dikirimi sekali per tanggal.
 */
class WaGateway
{
    public const MAKS_PERCOBAAN = 3;

    public static function aktif(): bool
    {
        return (string) config('absensi.wa.url') !== '';
    }

    public static function siap(): bool
    {
        return self::aktif() && Schema::hasTable('wa_kirim');
    }

    /** @return string|null galat, null bila terkirim */
    public static function kirimSatu(string $telp, string $pesan): ?string
    {
        try {
            $r = Http::withBasicAuth((string) config('absensi.wa.user'), (string) config('absensi.wa.pass'))
                ->timeout(20)->acceptJson()
                ->post(rtrim((string) config('absensi.wa.url'), '/').'/send/message', ['phone' => $telp, 'message' => $pesan]);
        } catch (\Throwable $e) {
            return 'Gateway WA tidak bisa dihubungi: '.mb_substr($e->getMessage(), 0, 150);
        }
        if ($r->successful() && strtoupper((string) $r->json('code')) === 'SUCCESS') {
            return null;
        }

        return 'HTTP '.$r->status().': '.mb_substr((string) ($r->json('message') ?? $r->body()), 0, 200);
    }

    /**
     * Antrekan pesan untuk siswa kelas yang TIDAK hadir (I/S/A) pada absen harian wali kelas tanggal itu.
     * @return array{antre:int, tanpaNomor:int, sudah:int}
     */
    public static function antrekan(User $u, int $classId, string $tanggal): array
    {
        $absen = Attendance::query()->scope($classId, null)->where('tanggal', $tanggal)->where('status', '!=', 'H')->get()->keyBy('student_id');
        $siswa = Student::with('schoolClass')->whereIn('id', $absen->keys())->where('class_id', $classId)->get();
        $ada = WaKirim::where('tanggal', $tanggal)->whereIn('student_id', $siswa->pluck('id'))->get()->keyBy('student_id');
        $h = ['antre' => 0, 'tanpaNomor' => 0, 'sudah' => 0];
        foreach ($siswa as $s) {
            $telp = WhatsApp::normalize($s->telp_ortu);
            if (! $telp) {
                $h['tanpaNomor']++;

                continue;
            }
            $att = $absen[$s->id];
            $lama = $ada[$s->id] ?? null;
            if ($lama && ($lama->status === 'antre' || ($lama->status === 'terkirim' && $lama->status_absen === $att->status))) {
                $h['sudah']++;

                continue;
            }
            $isi = ['class_id' => $classId, 'status_absen' => $att->status, 'telp' => $telp,
                'pesan' => WhatsApp::attendanceMessage($s, $tanggal, $att->status, $att->notes, $u->nama),
                'status' => 'antre', 'percobaan' => 0, 'galat' => null, 'oleh' => $u->id, 'dibuat' => now()->toIso8601String(), 'terkirim_pada' => null];
            $lama ? $lama->update($isi) : WaKirim::create($isi + ['student_id' => $s->id, 'tanggal' => $tanggal]);
            $h['antre']++;
        }
        if ($h['antre']) {
            Audit::log('Antre WA Wali Murid', 'Absensi', $u->nama, "kelas $classId · $tanggal · {$h['antre']} pesan");
        }

        return $h;
    }

    /** Dijalankan penjadwal tiap menit: kirim beberapa pesan dengan jeda acak. @return int terkirim */
    public static function proses(int $maks = 0, bool $jeda = true): int
    {
        if (! self::siap()) {
            return 0;
        }
        $maks = $maks ?: max(1, (int) config('absensi.wa.per_menit', 4));
        $n = 0;
        foreach (WaKirim::where('status', 'antre')->orderBy('id')->limit($maks)->get() as $i => $w) {
            if ($i > 0 && $jeda) {
                sleep(random_int((int) config('absensi.wa.jeda_min', 8), (int) config('absensi.wa.jeda_maks', 14)));
            }
            $galat = self::kirimSatu($w->telp, $w->pesan);
            $w->percobaan++;
            if ($galat === null) {
                $w->fill(['status' => 'terkirim', 'galat' => null, 'terkirim_pada' => now()->toIso8601String()]);
                $n++;
            } else {
                $w->fill(['galat' => $galat, 'status' => $w->percobaan >= self::MAKS_PERCOBAAN ? 'gagal' : 'antre']);
            }
            $w->save();
            if ($galat !== null && str_contains($galat, 'tidak bisa dihubungi')) {
                break; // gateway mati: coba lagi menit berikutnya
            }
        }

        return $n;
    }
}
