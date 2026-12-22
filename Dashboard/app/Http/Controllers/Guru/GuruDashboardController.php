<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Support\BarisPresensi;
use App\Models\{Guru, Mitra, Penempatan, Periode, Siswa};
use Illuminate\Http\Request;

class GuruDashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $input = $request->validate([
            'q' => 'nullable|string|max:100',
            'status' => 'nullable|in:hadir,terlambat,izin,belum,alpha',
            'per' => 'nullable|in:5,10,25,50',
            'periode' => 'nullable|integer',
            'mitra' => 'nullable|integer',
            'kelas' => 'nullable|string|max:100',
        ]);
        $q = $input['q'] ?? '';
        $status = $input['status'] ?? '';
        $per = (int) ($input['per'] ?? 10);
        $mitraId = (int) ($input['mitra'] ?? 0);
        $kelas = $input['kelas'] ?? '';

        $guru = Guru::where('id_user', $request->user()->id)->firstOrFail();
        $today = now('Asia/Jakarta')->toDateString();

        // Tahun ajaran (periode)
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeAktif = $periodeList->firstWhere('status', 'aktif') ?? $periodeList->first();
        $periodeDipilih = $periodeList->firstWhere('id', (int) ($input['periode'] ?? 0)) ?? $periodeAktif;
        $pid = $periodeDipilih?->id;

        // Siswa bimbingan guru ini (pada periode terpilih)
        $base = fn () => Penempatan::where('id_guru', $guru->id)->where('status', 'aktif')
            ->when($pid, fn ($x) => $x->where('id_periode', $pid))
            ->whereHas('siswa');

        // Status hari ini untuk semua siswa bimbingan (aturan yang sama dengan mobile)
        $semua = $base()
            ->with(BarisPresensi::relasi($today))
            ->orderBy(Siswa::select('nama')->whereColumn('siswa.id', 'penempatan.id_siswa'))
            ->orderBy('penempatan.id')
            ->get()
            ->map(fn ($p) => BarisPresensi::buat($p, $today, $today));

        $stats = BarisPresensi::hitung($semua) + ['mitra' => $semua->pluck('idMitra')->unique()->count()];

        // Daftar mitra untuk dropdown filter (hanya mitra bimbingan guru ini)
        $mitraList = Mitra::whereIn('id', $base()->select('id_mitra'))
            ->orderBy('nama_instansi')
            ->get(['id', 'nama_instansi']);

        $kelasList = Siswa::whereIn('id', $base()->select('id_siswa'))
            ->whereNotNull('kelas')->distinct()->orderBy('kelas')->pluck('kelas');

        // Pencarian dan filter mitra/kelas di database, filter status di hasil hitungan
        $ids = $base()
            ->when($mitraId, fn ($x) => $x->where('id_mitra', $mitraId))
            ->when($kelas !== '', fn ($x) => $x->whereHas('siswa', fn ($y) => $y->where('kelas', $kelas)))
            ->when($q, fn ($x) => $x->where(fn ($y) => $y
                ->whereHas('siswa', fn ($z) => $z->where(fn ($w) => $w
                    ->where('nama', 'like', "%$q%")->orWhere('nis', 'like', "%$q%")->orWhere('kelas', 'like', "%$q%")))
                ->orWhereHas('mitra', fn ($z) => $z->where('nama_instansi', 'like', "%$q%"))));

        $cocok = $ids->pluck('id')->flip();
        $rows = BarisPresensi::halaman(
            $semua->filter(fn ($b) => $cocok->has($b->id) && ($status === '' || $b->status === $status))->values(),
            $per,
            $request,
        );

        return view('guru.dashboard', compact(
            'guru', 'rows', 'q', 'status', 'stats', 'periodeList', 'periodeDipilih', 'mitraList', 'mitraId',
            'kelas', 'kelasList'
        ));
    }
}