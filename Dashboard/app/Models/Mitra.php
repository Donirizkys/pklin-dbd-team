<?php

namespace App\Models;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;

class Mitra extends Model
{
    use SoftDeletes;

    protected $table = 'mitra';
    protected $guarded = ['id'];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function user(){
        return $this->belongsTo(User::class, 'id_user');
    }

    public function penempatan(){
        return $this->hasMany(Penempatan::class, 'id_mitra');
    }

    public function aturan(){
        return $this->hasMany(Aturan::class, 'id_mitra');
    }

    public function hariLibur(){
        return $this->hasMany(HariLibur::class, 'id_mitra');
    }

    /** Hari ISO (1 = Senin ... 7 = Minggu) berstatus "masuk" di Kelola Jadwal. */
    public function hariMasuk(): array
    {
        return $this->aturan->whereNotNull('hari')->where('status', 'masuk')
            ->pluck('hari')->map(fn ($h) => (int) $h)->all();
    }

    /** True jika tanggal tsb hari masuk dan bukan tanggal merah. */
    public function masukPada(string $tanggal): bool
    {
        return in_array(\Carbon\Carbon::parse($tanggal)->dayOfWeekIso, $this->hariMasuk(), true)
            && ! $this->hariLibur->contains(fn ($h) => $h->tanggal->toDateString() === $tanggal);
    }
}
