<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Support\BarisPresensi;
use App\Models\{Mitra, Penempatan, Periode, Siswa};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class MonitoringController extends Controller
{
    private const TZ = 'Asia/Jakarta';
    private const PER_PAGE = 10;

    public function index(Request $request)
    {
        // ASUMSI: relasi User -> Guru ($user->guru). Sesuaikan jika berbeda.
        $guru = $request->user()->guru;
        abort_if(! $guru, 403, 'Akun ini tidak terhubung dengan data guru.');

        $input = $request->validate([
            'q'       => 'nullable|string|max:100',
            'tanggal' => 'nullable|date_format:Y-m-d',
            'mitra'   => 'nullable|integer',
            'status'  => 'nullable|in:hadir,terlambat,izin,belum,alpha',
            'periode' => 'nullable|integer',
            'kelas'   => 'nullable|string|max:100',
        ]);

        $q       = trim($input['q'] ?? '');
        $mitraId = (int) ($input['mitra'] ?? 0);
        $kelas   = $input['kelas'] ?? '';
        $status  = $input['status'] ?? '';

        // Tanggal: default hari ini (WIB), tidak boleh melewati hari ini
        $hariIni = now(self::TZ)->toDateString();
        $tgl = $input['tanggal'] ?? $hariIni;
        if ($tgl > $hariIni) {
            $tgl = $hariIni;
        }

        // Periode (tahun ajaran)
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')
            ->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeAktif = $periodeList->first(fn ($p) => in_array($p->status, ['aktif', 'berjalan'], true))
            ?? $periodeList->first();
        $periodeDipilih = $periodeList->firstWhere('id', (int) ($input['periode'] ?? 0)) ?? $periodeAktif;
        $pid = $periodeDipilih?->id;

        // Status dihitung di PHP (StatusHarian) supaya sama dengan mobile
        $semua = $this->dasar($guru->id, $pid, $tgl, $q, $mitraId, $kelas)
            ->with(BarisPresensi::relasi($tgl))
            ->orderBy(Siswa::select('nama')->whereColumn('siswa.id', 'penempatan.id_siswa'))
            ->orderBy('penempatan.id')
            ->get()
            ->map(fn (Penempatan $p) => BarisPresensi::buat($p, $tgl, $hariIni));

        // Kartu statistik tidak terpengaruh filter status
        $stats = BarisPresensi::hitung($semua) + ['mitra' => $semua->pluck('idMitra')->unique()->count()];
        $rows = BarisPresensi::halaman(
            $status === '' ? $semua : $semua->where('status', $status)->values(), self::PER_PAGE, $request
        );

        // Dropdown mitra: hanya mitra yang dibimbing guru ini pada periode terpilih
        $mitraList = Mitra::whereIn('id', Penempatan::query()
                ->where('id_guru', $guru->id)
                ->when($pid, fn ($x) => $x->where('id_periode', $pid))
                ->select('id_mitra'))
            ->orderBy('nama_instansi')
            ->get(['id', 'nama_instansi']);

        $kelasList = Siswa::whereIn('id', Penempatan::query()
                ->where('id_guru', $guru->id)
                ->when($pid, fn ($x) => $x->where('id_periode', $pid))
                ->select('id_siswa'))
            ->whereNotNull('kelas')->distinct()->orderBy('kelas')->pluck('kelas');

        return view('guru.monitoring', compact(
            'rows', 'stats', 'q', 'tgl', 'hariIni', 'status',
            'mitraId', 'mitraList', 'periodeList', 'periodeDipilih',
            'kelas', 'kelasList'
        ));
    }

    private function dasar(int $guruId, ?int $pid, string $tgl, string $q, int $mitraId, string $kelas = ''): Builder
    {
        return Penempatan::query()
            ->where('penempatan.id_guru', $guruId)
            ->where('penempatan.status', 'aktif')
            ->when($pid, fn ($x) => $x->where('penempatan.id_periode', $pid))
            ->where('penempatan.tanggal_mulai', '<=', $tgl)
            ->where('penempatan.tanggal_selesai', '>=', $tgl)
            ->whereHas('siswa')
            ->when($mitraId, fn ($x) => $x->where('penempatan.id_mitra', $mitraId))
            ->when($kelas !== '', fn ($x) => $x->whereHas('siswa', fn ($y) => $y->where('kelas', $kelas)))
            ->when($q !== '', function ($x) use ($q) {
                $like = '%' . addcslashes(mb_strtolower($q), '%_\\') . '%';
                $x->where(fn ($y) => $y
                    ->whereHas('siswa', fn ($z) => $z->where(fn ($w) => $w
                        ->whereRaw('LOWER(nama) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(nis) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(kelas) LIKE ?', [$like])))
                    ->orWhereHas('mitra', fn ($z) => $z
                        ->whereRaw('LOWER(nama_instansi) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(nama_pembimbing) LIKE ?', [$like])));
            });
    }
}