<?php

namespace App\Support;

use App\Models\Penempatan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Data satu baris tabel presensi, dipakai halaman monitoring dan dashboard. */
class BarisPresensi
{
    private const TZ = 'Asia/Jakarta';
    private const AWALAN_SAKIT = 'Sakit: '; // sama dengan PresensiController

    private const LABEL = [
        'hadir' => 'Hadir Tepat Waktu', 'terlambat' => 'Terlambat', 'izin' => 'Izin / Sakit',
        'belum' => 'Belum Presensi', 'alpha' => 'Alpha', 'libur' => 'Libur',
    ];

    /** Relasi yang harus dimuat sebelum memanggil buat(). */
    public static function relasi(string $tgl): array
    {
        return [
            'siswa', 'guru', 'mitra.aturan', 'mitra.hariLibur',
            'presensi' => fn ($x) => $x->whereDate('tanggal', $tgl),
            'kegiatan' => fn ($x) => $x->whereDate('tanggal', $tgl)->orderBy('jam_kegiatan')->orderBy('id'),
        ];
    }

    public static function buat(Penempatan $p, string $tgl, string $hariIni): object
    {
        $pr = $p->presensi->first();
        $st = StatusHarian::status($p, $pr, $tgl, $hariIni);

        $aturan = StatusHarian::aturan($p->mitra?->aturan ?? collect(), Carbon::parse($tgl)->dayOfWeekIso);
        $batas = StatusHarian::batasMasuk($aturan);
        $jamPulang = substr((string) ($aturan?->jam_pulang ?? StatusHarian::JAM_PULANG_DEFAULT), 0, 5);
        $radius = (int) ($aturan?->radius_gps ?: StatusHarian::RADIUS_DEFAULT);

        $wm = $pr?->waktu_masuk ? substr($pr->waktu_masuk, 0, 5) : null;
        $wp = $pr?->waktu_pulang ? substr($pr->waktu_pulang, 0, 5) : null;
        $jm = $pr?->jarak_masuk_meter;
        $tepat = $wm ? $wm <= $batas : null;

        $catatan = (string) $pr?->catatan;
        $sakit = $st === 'izin' && str_starts_with($catatan, self::AWALAN_SAKIT);
        $statusDb = $st === 'terlambat' ? 'hadir' : $st;
        $foto = self::url($pr?->foto_masuk);

        return (object) [
            'id' => $p->id, // id penempatan, dipakai route ubah status
            'idMitra' => $p->id_mitra,
            'nama' => $p->siswa->nama,
            'nis' => $p->siswa->nis,
            'kelas' => $p->siswa->kelas,
            'mitra' => $p->mitra?->nama_instansi,
            'dudi' => $p->mitra?->nama_pembimbing,
            'guru' => $p->guru?->nama,
            'alamat' => $p->mitra?->alamat,
            'status' => $st,
            'foto' => $foto,
            'masuk' => $wm ?? ($st === 'izin' ? $pr->created_at?->timezone(self::TZ)->format('H:i') : null),
            'pulang' => $wp,
            'tepat' => $tepat,
            'jarak' => $jm,
            'akurat' => $jm !== null ? $jm <= $radius : null,
            'ket' => $st === 'izin' ? ($pr->foto_bukti ? 'Surat Dokter Diunggah' : ($pr->catatan ?: 'Izin')) : null,
            'raw' => $sakit ? 'sakit' : (in_array($st, ['belum', 'libur'], true) ? '' : $statusDb),
            'catatanAsli' => $sakit ? substr($catatan, strlen(self::AWALAN_SAKIT)) : $catatan,

            // Dibaca pop up detail (pklin.js)
            'detail' => [
                'nama' => $p->siswa->nama,
                'nis' => $p->siswa->nis,
                'kelas' => $p->siswa->kelas,
                'mitra' => $p->mitra?->nama_instansi,
                'tanggal' => Carbon::parse($tgl)->format('d/m/Y'),
                'status' => $statusDb,
                'status_label' => self::LABEL[$st],
                'radius' => $radius,
                'masuk' => [
                    'waktu' => $wm,
                    'ket' => $wm ? ($tepat ? 'Tepat Waktu' : 'Terlambat, batas '.$batas) : null,
                    'jarak' => $jm,
                    'lat' => $pr?->latitude_masuk,
                    'lng' => $pr?->longitude_masuk,
                    'foto' => $foto,
                ],
                'pulang' => [
                    'waktu' => $wp,
                    'ket' => $wp ? ($wp >= $jamPulang ? 'Sesuai jadwal' : 'Lebih awal, jadwal '.$jamPulang) : null,
                    'jarak' => $pr?->jarak_pulang_meter,
                    'lat' => $pr?->latitude_pulang,
                    'lng' => $pr?->longitude_pulang,
                    'foto' => self::url($pr?->foto_pulang),
                ],
                'bukti' => self::url($pr?->foto_bukti),
                'catatan' => $pr?->catatan,
                'kegiatan' => $p->daftarKegiatan(),
            ],
        ];
    }

    /** Angka kartu statistik. "hadir" sudah termasuk yang terlambat. */
    public static function hitung(Collection $baris): array
    {
        $n = fn (string $st) => $baris->where('status', $st)->count();

        return [
            'total' => $baris->count(),
            'tepat' => $n('hadir'),
            'telat' => $n('terlambat'),
            'hadir' => $n('hadir') + $n('terlambat'),
            'izin' => $n('izin'),
            'belum' => $n('belum'),
            'alpha' => $n('alpha'),
        ];
    }

    public static function halaman(Collection $baris, int $per, Request $request): LengthAwarePaginator
    {
        $halaman = min(
            max(1, LengthAwarePaginator::resolveCurrentPage()),
            max(1, (int) ceil($baris->count() / $per)),
        );

        return new LengthAwarePaginator(
            $baris->forPage($halaman, $per)->values(),
            $baris->count(),
            $per,
            $halaman,
            ['path' => $request->url(), 'query' => $request->query()],
        );
    }

    private static function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return preg_match('#^https?://#', $path) ? $path : asset('storage/'.ltrim($path, '/'));
    }
}