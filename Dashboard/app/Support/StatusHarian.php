<?php

namespace App\Support;

use App\Models\Aturan;
use App\Models\Penempatan;
use App\Models\Presensi;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Satu-satunya aturan jadwal dan status presensi, dipakai web dan API. */
class StatusHarian
{
    public const JAM_MASUK_DEFAULT = '08:00';
    public const JAM_PULANG_DEFAULT = '16:00';
    public const RADIUS_DEFAULT = 50;

    /** Aturan hari ISO tsb; cadangan: aturan pertama yang punya jam masuk. */
    public static function aturan(Collection $semua, int $hari): ?Aturan
    {
        return $semua->firstWhere('hari', $hari)
            ?? $semua->first(fn ($a) => $a->jam_masuk !== null);
    }

    /** Jam terakhir yang masih dianggap tepat waktu: jam masuk + toleransi. */
    public static function batasMasuk(?Aturan $aturan): string
    {
        $jam = substr((string) ($aturan?->jam_masuk ?? self::JAM_MASUK_DEFAULT), 0, 5);

        return Carbon::createFromFormat('H:i', $jam)
            ->addMinutes((int) ($aturan?->batas_menit ?? 0))
            ->format('H:i');
    }

    public static function terlambat(?string $waktuMasuk, ?Aturan $aturan): bool
    {
        return $waktuMasuk !== null && substr($waktuMasuk, 0, 5) > self::batasMasuk($aturan);
    }

    public static function status(Penempatan $p, ?Presensi $pr, string $tgl, string $hariIni): string
    {
        if ($pr?->status_kehadiran === 'hadir') {
            $aturan = self::aturan($p->mitra?->aturan ?? collect(), Carbon::parse($tgl)->dayOfWeekIso);

            return self::terlambat($pr->waktu_masuk, $aturan) ? 'terlambat' : 'hadir';
        }
        if ($pr?->status_kehadiran === 'izin') {
            return 'izin';
        }
        if (! $p->mitra?->masukPada($tgl)) {
            return 'libur';
        }

        return $pr?->status_kehadiran === 'alpha' || $tgl < $hariIni ? 'alpha' : 'belum';
    }
}