<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Aturan;
use App\Models\HariLibur;
use App\Models\Penempatan;
use App\Models\Presensi;
use App\Services\RekapSiswaService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PresensiController extends Controller
{
    private const TZ = 'Asia/Jakarta';
    private const AWALAN_SAKIT = 'Sakit: '; 
    private const RADIUS_DEFAULT = 50;
    private const JAM_PULANG_DEFAULT = '16:00'; 

   
    public function store(Request $request, RekapSiswaService $rekap): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:hadir,izin,sakit'],
            'catatan' => ['nullable', 'string', 'max:500'],
            'latitude' => ['required_if:status,hadir', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['required_if:status,hadir', 'nullable', 'numeric', 'between:-180,180'],
            'foto' => ['required_if:status,hadir', 'nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'surat' => ['required_if:status,izin,sakit', 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $sekarang = now(self::TZ);
        $tanggal = $sekarang->toDateString();

        $penempatan = Penempatan::with('mitra.aturan')
            ->where('status', 'aktif')
            ->whereHas('siswa', fn ($q) => $q->where('id_user', $request->user()->id))
            ->whereDate('tanggal_mulai', '<=', $tanggal)
            ->whereDate('tanggal_selesai', '>=', $tanggal)
            ->latest('id')
            ->first();

        if (! $penempatan) {
            return $this->gagal('Anda tidak memiliki penempatan PKL yang aktif hari ini.');
        }

        $libur = HariLibur::where('id_mitra', $penempatan->id_mitra)
            ->whereDate('tanggal', $tanggal)
            ->first();
        if ($libur) {
            return $this->gagal('Hari ini libur: '.$libur->keterangan.'.');
        }

         $hari = $sekarang->dayOfWeekIso;
        if (! $rekap->hariKerja($penempatan, $hari)) {
            return $this->gagal('Hari ini bukan hari masuk di tempat PKL Anda.');
        }
        $aturan = $rekap->aturanHari($penempatan, $hari);

        $presensi = Presensi::where('id_penempatan', $penempatan->id)
            ->whereDate('tanggal', $tanggal)
            ->first();

        // Alpha hanya ditulis oleh mitra: siswa tidak boleh menimpanya (hadir maupun izin/sakit).
        if ($presensi?->status_kehadiran === 'alpha') {
            return $this->gagal('Anda dicatat alpha hari ini oleh pembimbing mitra. Hubungi pembimbing jika ini keliru.');
        }

        return $data['status'] === 'hadir'
            ? $this->hadir($request, $data, $penempatan, $aturan, $presensi, $sekarang)
            : $this->izin($request, $data, $penempatan, $presensi, $sekarang);
    }

    private function hadir(
        Request $request,
        array $data,
        Penempatan $penempatan,
        ?Aturan $aturan,
        ?Presensi $presensi,
        Carbon $sekarang,
    ): JsonResponse {
        if ($presensi?->status_kehadiran === 'izin') {
            return $this->gagal('Anda sudah mengajukan izin untuk hari ini.');
        }
        // waktu_pulang hanya terisi lewat presensi pulang, jadi hari itu sudah selesai.
        if ($presensi?->status_kehadiran === 'hadir' && $presensi->waktu_pulang) {
            return $this->gagal('Presensi masuk dan pulang hari ini sudah lengkap.');
        }

        $lat = (float) $data['latitude'];
        $lng = (float) $data['longitude'];
        $jarak = $this->jarakMeter($lat, $lng, $penempatan->mitra?->latitude, $penempatan->mitra?->longitude);
        $radius = (int) ($aturan->radius_gps ?? self::RADIUS_DEFAULT);

        if ($jarak !== null && $jarak > $radius) {
            return $this->gagal(sprintf(
                'Anda berada %d m dari lokasi PKL (maksimal %d m).',
                round($jarak),
                $radius,
            ));
        }

        // Pulang jika jam masuk sudah ada. Jika mitra menandai "hadir" manual (jam masuk kosong),
        // ditentukan dari jadwal: sebelum jam pulang = masuk, sesudahnya = pulang.
        $jamPulang = substr((string) ($aturan?->jam_pulang ?? self::JAM_PULANG_DEFAULT), 0, 5);
        $pulang = $presensi?->status_kehadiran === 'hadir'
            && ($presensi->waktu_masuk !== null || $sekarang->format('H:i') >= $jamPulang);
        $folder = ($pulang ? 'presensi/pulang/' : 'presensi/masuk/').$sekarang->format('Y/m');
        $path = $request->file('foto')->store($folder, 'public');

        $this->tulis($path, function () use ($pulang, $presensi, $penempatan, $sekarang, $lat, $lng, $jarak, $path, $data) {
            if ($pulang) {
                $presensi->update([
                    'waktu_pulang' => $sekarang->format('H:i:s'),
                    'latitude_pulang' => $lat,
                    'longitude_pulang' => $lng,
                    'jarak_pulang_meter' => $jarak,
                    'foto_pulang' => $path,
                    'catatan' => $presensi->catatan ?: ($data['catatan'] ?? null),
                ]);
                return;
            }

            $atribut = [
                'waktu_masuk' => $sekarang->format('H:i:s'),
                'latitude_masuk' => $lat,
                'longitude_masuk' => $lng,
                'jarak_masuk_meter' => $jarak,
                'foto_masuk' => $path,
                'status_kehadiran' => 'hadir',
                // Catatan dari mitra tidak boleh hilang jika siswa mengosongkan catatan.
                'catatan' => $data['catatan'] ?? $presensi?->catatan,
            ];

            if ($presensi) {
                $presensi->update($atribut);
            } else {
                Presensi::create($atribut + [
                    'id_penempatan' => $penempatan->id,
                    'tanggal' => $sekarang->toDateString(),
                ]);
            }
        });

        return response()->json([
            'message' => $pulang ? 'Presensi pulang berhasil dicatat.' : 'Presensi masuk berhasil dicatat.',
            'data' => [
                'jenis' => $pulang ? 'pulang' : 'masuk',
                'jarak_meter' => $jarak,
                'foto_url' => asset('storage/'.$path),
            ],
        ], 201);
    }

    private function izin(
        Request $request,
        array $data,
        Penempatan $penempatan,
        ?Presensi $presensi,
        Carbon $sekarang,
    ): JsonResponse {
        if ($presensi?->status_kehadiran === 'hadir') {
            return $this->gagal('Anda sudah presensi hadir hari ini.');
        }

        $path = $request->file('surat')->store('presensi/bukti/'.$sekarang->format('Y/m'), 'public');
        $suratLama = $presensi?->foto_bukti;

        $catatan = trim($data['catatan'] ?? '');
        if ($data['status'] === 'sakit') {
            $catatan = self::AWALAN_SAKIT.$catatan;
        }

        $this->tulis($path, function () use ($presensi, $penempatan, $sekarang, $path, $catatan) {
            $atribut = [
                'status_kehadiran' => 'izin',
                'foto_bukti' => $path,
                'catatan' => $catatan !== '' ? $catatan : null,
            ];

            if ($presensi) {
                $presensi->update($atribut);
            } else {
                Presensi::create($atribut + [
                    'id_penempatan' => $penempatan->id,
                    'tanggal' => $sekarang->toDateString(),
                ]);
            }
        });

        if ($suratLama) {
            Storage::disk('public')->delete($suratLama);
        }

        return response()->json([
            'message' => 'Pengajuan '.$data['status'].' berhasil dikirim.',
            'data' => [
                'jenis' => $data['status'],
                'bukti_url' => asset('storage/'.$path),
            ],
        ], 201);
    }

    /** Jika penulisan database gagal, berkas yang sudah terunggah dihapus lagi. */
    private function tulis(string $path, callable $aksi): void
    {
        try {
            $aksi();
        } catch (Throwable $e) {
            Storage::disk('public')->delete($path);
            throw $e;
        }
    }

    private function gagal(string $pesan): JsonResponse
    {
        return response()->json(['message' => $pesan], 422);
    }

    /** Jarak dua koordinat (rumus Haversine) dalam meter. Null jika koordinat mitra belum diisi. */
    private function jarakMeter(float $lat1, float $lon1, ?float $lat2, ?float $lon2): ?float
    {
        if ($lat2 === null || $lon2 === null) {
            return null;
        }

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return round(2 * 6371000 * asin(min(1, sqrt($a))), 2);
    }
}