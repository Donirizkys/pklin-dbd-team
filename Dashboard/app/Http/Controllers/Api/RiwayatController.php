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
        $mulai = $awal->toDateString();
        $akhir = $awal->copy()->endOfMonth()->toDateString();

        $riwayat = Presensi::query()
            ->whereHas('penempatan.siswa', fn ($q) => $q->where('id_user', $request->user()->id))
            ->whereDate('tanggal', '>=', $mulai)
            ->whereDate('tanggal', '<=', $akhir)
            ->whereIn('status_kehadiran', ['hadir', 'izin'])
            ->get()
            ->map(fn (Presensi $p) => $this->baris($p));

        return response()->json([
            'data' => $riwayat
                ->concat($this->alpha($request, $mulai, $akhir, $riwayat->pluck('tanggal')->all()))
                ->sortByDesc('tanggal')
                ->values(),
        ]);
    }

    /** Aturannya sama dengan RekapSiswaService agar cocok dengan angka di dashboard. */
    private function alpha(Request $request, string $awal, string $akhir, array $tercatat): array
    {
        $p = $request->user()->siswa?->penempatan()
            ->where('status', 'aktif')
            ->with(['mitra.aturan', 'mitra.hariLibur'])
            ->latest('id')
            ->first();

        if (! $p?->mitra) {
            return [];
        }

        $hariIni = now(self::TZ)->toDateString();
        $mulai = max($awal, $p->tanggal_mulai->toDateString());
        $selesai = min($akhir, $p->tanggal_selesai->toDateString(), $hariIni);

        // Alpha yang dicatat manual (bisa untuk hari ini)
        $dicatat = $p->presensi()
            ->where('status_kehadiran', 'alpha')
            ->whereDate('tanggal', '>=', $mulai)
            ->whereDate('tanggal', '<=', $selesai)
            ->get()
            ->map(fn ($r) => $r->tanggal->toDateString())
            ->all();

        $hasil = [];
        for ($d = Carbon::parse($mulai, self::TZ); $d->toDateString() <= $selesai; $d->addDay()) {
            $tgl = $d->toDateString();

            if (in_array($tgl, $tercatat, true) || ! $p->mitra->masukPada($tgl)) {
                continue;
            }
            if ($tgl < $hariIni || in_array($tgl, $dicatat, true)) {
                $hasil[] = ['tanggal' => $tgl, 'jam' => null, 'status' => 'alpha', 'foto_url' => null];
            }
        }

        return $hasil;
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