<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\BarisPresensi;
use App\Models\{Guru, Mitra, Penempatan, Periode, Presensi, Siswa};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class MonitoringPresensiController extends Controller
{
    private const TZ = 'Asia/Jakarta';

    /** Awalan catatan untuk membedakan "sakit" dari "izin" (keduanya disimpan sebagai status izin). */
    private const AWALAN_SAKIT = 'Sakit: ';

    public function index(Request $request)
    {
        $input = $request->validate([
            'q' => 'nullable|string|max:100',
            'tanggal' => 'nullable|date_format:Y-m-d',
            'kelas' => 'nullable|string|max:100',
            'mitra' => 'nullable|integer',
            'guru' => 'nullable|integer',
            'status' => 'nullable|in:hadir,terlambat,izin,belum,alpha',
            'per' => 'nullable|in:5,10,25,50',
            'periode' => 'nullable|integer',
        ]);

        $q = trim($input['q'] ?? '');
        $kelas = $input['kelas'] ?? '';
        $mitraId = (int) ($input['mitra'] ?? 0);
        $guruId = (int) ($input['guru'] ?? 0);
        $status = $input['status'] ?? '';
        $per = (int) ($input['per'] ?? 10);

        // Tanggal: default hari ini (WIB), tidak boleh melewati hari ini
        $hariIni = now(self::TZ)->toDateString();
        $tgl = $input['tanggal'] ?? $hariIni;
        if ($tgl > $hariIni) {
            $tgl = $hariIni;
        }

        // Periode (tahun ajaran)
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeAktif = $periodeList->first(fn ($p) => in_array($p->status, ['aktif', 'berjalan'], true)) ?? $periodeList->first();
        $periodeDipilih = $periodeList->firstWhere('id', (int) ($input['periode'] ?? 0)) ?? $periodeAktif;
        $pid = $periodeDipilih?->id;

        // Status dihitung di PHP (StatusHarian) supaya sama dengan mobile
        $semua = $this->dasar($pid, $tgl, $q, $kelas, $mitraId, $guruId)
            ->with(BarisPresensi::relasi($tgl))
            ->orderBy(Siswa::select('nama')->whereColumn('siswa.id', 'penempatan.id_siswa'))
            ->orderBy('penempatan.id')
            ->get()
            ->map(fn (Penempatan $p) => BarisPresensi::buat($p, $tgl, $hariIni));

        // Kartu statistik tidak terpengaruh filter status
        $stats = BarisPresensi::hitung($semua);
        $rows = BarisPresensi::halaman(
            $status === '' ? $semua : $semua->where('status', $status)->values(), $per, $request
        );

        // Dropdown filter
        $kelasList = Siswa::whereNotNull('kelas')->distinct()->orderBy('kelas')->pluck('kelas');
        $mitraList = Mitra::orderBy('nama_instansi')->get(['id', 'nama_instansi']);
        $guruList = Guru::orderBy('nama')->get(['id', 'nama']);

        return view('admin.monitoring-presensi', compact(
            'rows', 'stats', 'q', 'tgl', 'hariIni', 'kelas', 'kelasList',
            'mitraId', 'mitraList', 'guruId', 'guruList', 'status',
            'periodeList', 'periodeDipilih'
        ));
    }
    
    public function ubahStatus(Request $request, int $penempatan): RedirectResponse
    {
        $hariIni = now(self::TZ)->toDateString();

        $validator = Validator::make($request->all(), [
            'tanggal'          => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$hariIni],
            'status_kehadiran' => ['required', 'in:hadir,izin,sakit,alpha'],
            'catatan'          => ['nullable', 'string', 'max:500', 'required_if:status_kehadiran,izin,sakit,alpha'],
        ], [
            'catatan.required_if' => 'Alasan / catatan wajib diisi untuk izin, sakit, atau alpha.',
        ], [
            'tanggal'          => 'tanggal',
            'status_kehadiran' => 'status presensi',
        ]);

        if ($validator->fails()) {
            return back()->with('gagal', $validator->errors()->first());
        }

        $data = $validator->validated();

        // Penempatan harus aktif dan berlaku pada tanggal tsb
        $p = $this->dasar(null, $data['tanggal'], '', '', 0, 0)
            ->whereKey($penempatan)->with('siswa')->firstOrFail();

        $status  = $data['status_kehadiran'];
        $catatan = trim((string) ($data['catatan'] ?? ''));

        if ($status === 'sakit') {
            $catatan = self::AWALAN_SAKIT.$catatan;
        }

        Presensi::updateOrCreate(
            ['id_penempatan' => $p->id, 'tanggal' => $data['tanggal']],
            [
                // Sakit disimpan sebagai izin, dibedakan lewat awalan catatan
                'status_kehadiran' => $status === 'sakit' ? 'izin' : $status,
                'catatan'          => $catatan !== '' ? $catatan : null,
            ]
        );

        return back()->with('sukses', 'Status presensi '.$p->siswa->nama.' berhasil disimpan.');
    }

    private function dasar(?int $pid, string $tgl, string $q, string $kelas, int $mitraId, int $guruId): Builder
    {
        return Penempatan::query()
            ->where('penempatan.status', 'aktif')
            ->when($pid, fn ($x) => $x->where('penempatan.id_periode', $pid))
            ->where('penempatan.tanggal_mulai', '<=', $tgl)
            ->where('penempatan.tanggal_selesai', '>=', $tgl)
            ->whereHas('siswa')
            ->when($kelas !== '', fn ($x) => $x->whereHas('siswa', fn ($y) => $y->where('kelas', $kelas)))
            ->when($mitraId, fn ($x) => $x->where('penempatan.id_mitra', $mitraId))
            ->when($guruId, fn ($x) => $x->where('penempatan.id_guru', $guruId))
            ->when($q !== '', function ($x) use ($q) {
                $like = '%' . addcslashes(mb_strtolower($q), '%_\\') . '%';
                $x->where(fn ($y) => $y
                    ->whereHas('siswa', fn ($z) => $z->where(fn ($w) => $w
                        ->whereRaw('LOWER(nama) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(nis) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(kelas) LIKE ?', [$like])))
                    ->orWhereHas('mitra', fn ($z) => $z->whereRaw('LOWER(nama_instansi) LIKE ?', [$like]))
                    ->orWhereHas('guru', fn ($z) => $z->whereRaw('LOWER(nama) LIKE ?', [$like])));
            });
    }
}