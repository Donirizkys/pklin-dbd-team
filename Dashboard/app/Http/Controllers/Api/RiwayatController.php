<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Presensi;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RiwayatController extends Controller
{
    private const TZ = 'Asia/Jakarta';
    private const AWALAN_SAKIT = 'Sakit: '; // sama dengan PresensiController

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(
            ['bulan' => ['nullable', 'date_format:Y-m']],
            ['bulan.date_format' => 'Format bulan harus YYYY-MM.'],
        );

        $bulan = $data['bulan'] ?? now(self::TZ)->format('Y-m');
        $awal = Carbon::createFromFormat('Y-m-d', $bulan.'-01', self::TZ);

        $riwayat = Presensi::query()
            ->whereHas('penempatan.siswa', fn ($q) => $q->where('id_user', $request->user()->id))
            ->whereDate('tanggal', '>=', $awal->toDateString())
            ->whereDate('tanggal', '<=', $awal->copy()->endOfMonth()->toDateString())
            ->whereIn('status_kehadiran', ['hadir', 'izin'])
            ->orderByDesc('tanggal')
            ->get()
            ->map(fn (Presensi $p) => $this->baris($p));

        return response()->json(['data' => $riwayat]);
    }

    private function baris(Presensi $p): array
    {
        $izin = $p->status_kehadiran === 'izin';
        $sakit = $izin && str_starts_with((string) $p->catatan, self::AWALAN_SAKIT);

        // Izin tidak punya jam masuk: pakai waktu pengajuan, sama dengan monitoring web
        $jam = $p->waktu_masuk
            ? substr($p->waktu_masuk, 0, 5)
            : ($izin ? $p->created_at?->timezone(self::TZ)->format('H:i') : null);

        // Surat PDF tidak bisa ditampilkan sebagai thumbnail
        $foto = $izin ? $p->foto_bukti : $p->foto_masuk;
        if ($foto && str_ends_with(strtolower($foto), '.pdf')) {
            $foto = null;
        }

        return [
            'tanggal' => $p->tanggal->toDateString(),
            'jam' => $jam,
            'status' => $sakit ? 'sakit' : $p->status_kehadiran,
            'foto_url' => $foto ? asset('storage/'.$foto) : null,
        ];
    }
}