<?php

namespace App\Support;

use App\Models\HariLibur;
use App\Models\Penempatan;
use App\Services\RekapSiswaService;
use Carbon\CarbonInterface;

/** Satu-satunya aturan kapan presensi dari aplikasi dibuka. */
class AksesPresensi
{
    /** Penempatan aktif siswa yang berlaku pada tanggal tsb. */
    public static function penempatan(int $idUser, CarbonInterface $sekarang): ?Penempatan
    {
        $tanggal = $sekarang->toDateString();

        return Penempatan::with('mitra.aturan')
            ->where('status', 'aktif')
            ->whereHas('siswa', fn ($q) => $q->where('id_user', $idUser))
            ->whereDate('tanggal_mulai', '<=', $tanggal)
            ->whereDate('tanggal_selesai', '>=', $tanggal)
            ->latest('id')
            ->first();
    }

    /**
     * $sekarang harus dalam zona Asia/Jakarta.
     *
     * @return array{buka: bool, jenis: ?string, pesan: string}
     */
    public static function cek(?Penempatan $p, CarbonInterface $sekarang, RekapSiswaService $rekap): array
    {
        if (! $p) {
            return self::tutup('Anda tidak memiliki penempatan PKL yang aktif hari ini.');
        }

        $tanggal = $sekarang->toDateString();

        $libur = HariLibur::where('id_mitra', $p->id_mitra)->whereDate('tanggal', $tanggal)->first();
        if ($libur) {
            return self::tutup('Hari ini libur: '.$libur->keterangan.'.');
        }

        $hari = $sekarang->dayOfWeekIso;
        if (! $rekap->hariKerja($p, $hari)) {
            return self::tutup('Hari ini bukan hari masuk di tempat PKL Anda.');
        }

        $aturan = $rekap->aturanHari($p, $hari);
        $jam = $sekarang->format('H:i');
        $batasMasuk = StatusHarian::batasMasuk($aturan);
        $jamPulang = substr((string) ($aturan?->jam_pulang ?? StatusHarian::JAM_PULANG_DEFAULT), 0, 5);

        $presensi = $p->presensi()->whereDate('tanggal', $tanggal)->first();

        switch ($presensi?->status_kehadiran) {
            case 'alpha':
                return self::tutup('Anda dicatat alpha hari ini oleh pembimbing mitra. Hubungi pembimbing jika ini keliru.');

            case 'izin':
                return self::tutup('Anda sudah mengajukan izin/sakit hari ini.');

            case 'hadir':
                if ($presensi->waktu_pulang) {
                    return self::tutup('Presensi masuk dan pulang hari ini sudah lengkap.');
                }
                if ($jam >= $jamPulang) {
                    return self::buka('pulang', 'Presensi pulang sudah dibuka.');
                }
                // Dicatat hadir oleh mitra tanpa jam masuk: siswa masih boleh mengisinya.
                if ($presensi->waktu_masuk === null && $jam <= $batasMasuk) {
                    return self::buka('masuk', 'Presensi masuk dibuka sampai pukul '.$batasMasuk.'.');
                }

                return self::tutup('Anda sudah tercatat hadir. Presensi pulang dibuka pukul '.$jamPulang.'.');
        }

        return $jam <= $batasMasuk
            ? self::buka('masuk', 'Presensi masuk dibuka sampai pukul '.$batasMasuk.'.')
            : self::tutup('Presensi masuk sudah ditutup (batas pukul '.$batasMasuk.').');
    }

    private static function buka(string $jenis, string $pesan): array
    {
        return ['buka' => true, 'jenis' => $jenis, 'pesan' => $pesan];
    }

    private static function tutup(string $pesan): array
    {
        return ['buka' => false, 'jenis' => null, 'pesan' => $pesan];
    }
}
