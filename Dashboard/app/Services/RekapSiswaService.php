<?php

namespace App\Services;

use App\Models\Aturan;
use App\Models\HariLibur;
use App\Models\Penempatan;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class RekapSiswaService
{
    public const TZ = 'Asia/Jakarta';

    private const JAM_MASUK_DEFAULT = '08:00';
    private const HARI_KERJA_DEFAULT = [1, 2, 3, 4, 5]; // ISO: 1 = Senin ... 7 = Minggu

    public static function kosong(): array
    {
        return ['hadir' => 0, 'izin' => 0, 'terlambat' => 0, 'alpha' => 0, 'libur' => 0];
    }

    /** @return array{rekap: array<string,int>, aturan: array<string,mixed>|null} */
    public function ringkasan(Penempatan $p, CarbonInterface $sekarang): array
    {
        return [
            'rekap' => $this->rekap($p, $sekarang),
            'aturan' => $this->aturanBerikutnya($p, $sekarang),
        ];
    }

    /** Apakah hari ISO tersebut hari masuk? Dipakai presensi dan jam kerja. */
    public function hariKerja(Penempatan $p, int $hari): bool
    {
        $jadwal = ($p->mitra?->aturan ?? collect())->whereNotNull('hari');

        if ($jadwal->contains('status', 'masuk')) {
            return $jadwal->firstWhere('hari', $hari)?->status === 'masuk';
        }

        return in_array($hari, self::HARI_KERJA_DEFAULT, true);
    }

    /** Aturan untuk hari tsb; cadangan: aturan pertama yang punya jam masuk. */
    public function aturanHari(Penempatan $p, int $hari): ?Aturan
    {
        $semua = $p->mitra?->aturan ?? collect();

        return $semua->firstWhere('hari', $hari)
            ?? $semua->first(fn ($a) => $a->jam_masuk !== null);
    }

    /** Rekap seluruh masa PKL sampai hari ini. */
    private function rekap(Penempatan $p, CarbonInterface $sekarang): array
    {
        $hasil = self::kosong();

        $hariIni = $sekarang->toDateString();
        $mulai = $p->tanggal_mulai?->toDateString() ?? $hariIni;
        $selesai = min($p->tanggal_selesai?->toDateString() ?? $hariIni, $hariIni);

        if ($mulai > $selesai) {
            return $hasil;
        }

        $presensi = $p->presensi()
            ->whereBetween('tanggal', [$mulai, $selesai])
            ->get()
            ->keyBy(fn ($r) => $r->tanggal->toDateString());

        $libur = HariLibur::where('id_mitra', $p->id_mitra)
            ->whereBetween('tanggal', [$mulai, $selesai])
            ->get()
            ->keyBy(fn ($h) => $h->tanggal->toDateString());

        // Sama dengan Kelola Jadwal: hanya hari berstatus "masuk"; yang belum diatur = libur
        $hariMasuk = ($p->mitra?->aturan ?? collect())
            ->whereNotNull('hari')
            ->where('status', 'masuk')
            ->pluck('hari')
            ->map(fn ($h) => (int) $h)
            ->all();

        for ($d = Carbon::parse($mulai, self::TZ); $d->toDateString() <= $selesai; $d->addDay()) {
            $tgl = $d->toDateString();
            $hari = $d->dayOfWeekIso;
            $pr = $presensi->get($tgl);
            $status = $pr?->status_kehadiran;
            $kerja = in_array($hari, $hariMasuk, true);

            if ($status === 'hadir') {
                $hasil['hadir']++; // sudah termasuk yang terlambat
                if ($this->terlambat($pr->waktu_masuk, $this->aturanHari($p, $hari))) {
                    $hasil['terlambat']++;
                }
            } elseif ($status === 'izin') { // izin & sakit
                $hasil['izin']++;
            } elseif (! $kerja) {
                continue; // libur mingguan atau jadwal belum diatur
            } elseif ($libur->has($tgl)) {
                $hasil['libur']++; // tanggal merah di hari masuk
            } elseif ($status === 'alpha' || $tgl < $hariIni) {
                $hasil['alpha']++; // hari ini belum dihitung
            }
        }

        return $hasil;
    }

    /** Terlambat = masuk lewat dari jam masuk + toleransi (batas_menit), per menit. */
    private function terlambat(?string $waktuMasuk, ?Aturan $aturan): bool
    {
        if (! $waktuMasuk) {
            return false;
        }

        $jam = substr((string) ($aturan?->jam_masuk ?? self::JAM_MASUK_DEFAULT), 0, 5);
        $batas = Carbon::createFromFormat('H:i', $jam)
            ->addMinutes((int) ($aturan?->batas_menit ?? 0))
            ->format('H:i');

        return substr($waktuMasuk, 0, 5) > $batas;
    }

    /** Aturan hari ini bila hari masuk; jika tidak, hari masuk berikutnya (maks. 7 hari). */
    private function aturanBerikutnya(Penempatan $p, CarbonInterface $sekarang): ?array
    {
        for ($i = 0; $i < 7; $i++) {
            $hari = $sekarang->copy()->addDays($i)->dayOfWeekIso;
            if (! $this->hariKerja($p, $hari)) {
                continue;
            }

            $aturan = $this->aturanHari($p, $hari);
            if (! $aturan) {
                return null;
            }

            return [
                'hari' => $hari,
                'status' => 'masuk',
                'jam_masuk' => $aturan->jam_masuk ? substr($aturan->jam_masuk, 0, 5) : null,
                'jam_pulang' => $aturan->jam_pulang ? substr($aturan->jam_pulang, 0, 5) : null,
                'batas_menit' => $aturan->batas_menit !== null ? (int) $aturan->batas_menit : null,
                'radius_gps' => $aturan->radius_gps !== null ? (int) $aturan->radius_gps : null,
            ];
        }

        return null;
    }
}