<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use App\Support\BarisPresensi;
use App\Models\{Mitra, Penempatan, Periode, Siswa};
use Illuminate\Http\Request;

class MitraDashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $input = $request->validate([
            'q' => 'nullable|string|max:100',
            'status' => 'nullable|in:hadir,terlambat,izin,belum,alpha',
            'per' => 'nullable|in:5,10,25,50',
            'periode' => 'nullable|integer',
        ]);
        $q = $input['q'] ?? '';
        $status = $input['status'] ?? '';
        $per = (int) ($input['per'] ?? 10);

        $mitra = Mitra::where('id_user', $request->user()->id)->firstOrFail();
        $today = now('Asia/Jakarta')->toDateString();

        // Tahun ajaran (periode)
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeAktif = $periodeList->firstWhere('status', 'aktif') ?? $periodeList->first();
        $periodeDipilih = $periodeList->firstWhere('id', (int) ($input['periode'] ?? 0)) ?? $periodeAktif;
        $pid = $periodeDipilih?->id;

        // Siswa magang di mitra ini
        $base = fn () => Penempatan::where('id_mitra', $mitra->id)->where('status', 'aktif')
            ->when($pid, fn ($x) => $x->where('id_periode', $pid))
            ->whereHas('siswa');

        // Status hari ini untuk semua siswa magang (aturan yang sama dengan mobile)
        $semua = $base()
            ->with(BarisPresensi::relasi($today))
            ->orderBy(Siswa::select('nama')->whereColumn('siswa.id', 'penempatan.id_siswa'))
            ->orderBy('penempatan.id')
            ->get()
            ->map(fn (Penempatan $p) => BarisPresensi::buat($p, $today, $today));

        $stats = BarisPresensi::hitung($semua);

        // Pencarian di database, filter status di hasil hitungan
        $cocok = $base()
            ->when($q, fn ($x) => $x->whereHas('siswa', fn ($z) => $z->where(fn ($w) => $w
                ->where('nama', 'like', "%$q%")->orWhere('nis', 'like', "%$q%")->orWhere('kelas', 'like', "%$q%"))))
            ->pluck('id')->flip();

        $rows = BarisPresensi::halaman(
            $semua->filter(fn ($b) => $cocok->has($b->id) && ($status === '' || $b->status === $status))->values(),
            $per,
            $request,
        );

        return view('mitra.dashboard', compact('mitra', 'rows', 'q', 'status', 'stats', 'periodeList', 'periodeDipilih'));
    }
}