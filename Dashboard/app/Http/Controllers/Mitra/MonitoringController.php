<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use App\Support\BarisPresensi;
use App\Models\{Mitra, Penempatan, Periode, Presensi, Siswa};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class MonitoringController extends Controller
{
    private const TZ = 'Asia/Jakarta';

    /** Awalan catatan untuk membedakan "sakit" dari "izin" (keduanya disimpan sebagai status izin). */
    private const AWALAN_SAKIT = 'Sakit: ';

    public function index(Request $request)
    {
        $mitra = $this->mitra($request);

        $input = $request->validate([
            'q'       => 'nullable|string|max:100',
            'tanggal' => 'nullable|date_format:Y-m-d',
            'status'  => 'nullable|in:hadir,terlambat,izin,belum,alpha',
            'per'     => 'nullable|in:5,10,25,50',
            'periode' => 'nullable|integer',
        ]);

        $q      = trim($input['q'] ?? '');
        $status = $input['status'] ?? '';
        $per    = (int) ($input['per'] ?? 10);

        // Tanggal: default hari ini (WIB), tidak boleh melewati hari ini
        $hariIni = now(self::TZ)->toDateString();
        $tgl     = min($input['tanggal'] ?? $hariIni, $hariIni);

        // Periode (tahun ajaran)
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')
            ->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeDipilih = $periodeList->firstWhere('id', (int) ($input['periode'] ?? 0))
            ?? $periodeList->first(fn ($p) => in_array($p->status, ['aktif', 'berjalan'], true))
            ?? $periodeList->first();

        $penempatan = $this->dasar($mitra, $periodeDipilih?->id, $tgl)
            ->when($q !== '', fn ($x) => $this->cari($x, $q))
            ->with(BarisPresensi::relasi($tgl))
            ->orderBy(Siswa::select('nama')->whereColumn('siswa.id', 'penempatan.id_siswa'))
            ->orderBy('penempatan.id')
            ->get();

        $semua = $penempatan->map(fn (Penempatan $p) => BarisPresensi::buat($p, $tgl, $hariIni))->values();

        // Statistik tidak terpengaruh filter status
        $stats = BarisPresensi::hitung($semua);

        $tampil = $status === '' ? $semua : $semua->where('status', $status)->values();

        $rows = BarisPresensi::halaman($tampil, $per, $request);

        return view('mitra.monitoring', compact(
            'mitra', 'rows', 'stats', 'q', 'tgl', 'hariIni', 'status', 'periodeList', 'periodeDipilih'
        ));
    }

    /**
     * Ubah status presensi satu siswa pada satu tanggal (hadir, izin, sakit, alpha).
     * "Terlambat" tidak bisa dipilih karena dihitung dari jam masuk.
     */
    public function ubahStatus(Request $request, int $penempatan): RedirectResponse
    {
        $mitra = $this->mitra($request);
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

        // Siswa harus bimbingan mitra ini dan penempatannya berlaku pada tanggal tsb
        $p = $this->dasar($mitra, null, $data['tanggal'])->whereKey($penempatan)->with('siswa')->firstOrFail();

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

    /* ===================== HELPER ===================== */

    private function mitra(Request $request): Mitra
    {
        return Mitra::where('id_user', $request->user()->id)->firstOrFail();
    }

    /** Penempatan aktif di mitra ini yang berlaku pada tanggal tsb. */
    private function dasar(Mitra $mitra, ?int $periodeId, string $tgl): Builder
    {
        return Penempatan::query()
            ->where('penempatan.id_mitra', $mitra->id)
            ->where('penempatan.status', 'aktif')
            ->when($periodeId, fn ($x) => $x->where('penempatan.id_periode', $periodeId))
            ->where('penempatan.tanggal_mulai', '<=', $tgl)
            ->where('penempatan.tanggal_selesai', '>=', $tgl)
            ->whereHas('siswa');
    }

    private function cari(Builder $query, string $q): Builder
    {
        $like = '%'.addcslashes(mb_strtolower($q), '%_\\').'%';

        return $query->whereHas('siswa', fn ($z) => $z->where(fn ($w) => $w
            ->whereRaw('LOWER(nama) LIKE ?', [$like])
            ->orWhereRaw('LOWER(nis) LIKE ?', [$like])
            ->orWhereRaw('LOWER(kelas) LIKE ?', [$like])));
    }
}