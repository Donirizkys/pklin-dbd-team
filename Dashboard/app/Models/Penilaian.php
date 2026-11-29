<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Penilaian extends Model
{
    protected $table = 'penilaian';
    protected $guarded = ['id'];
    protected $casts = [
        'nilai_akhir' => 'float',
    ];

    public function penempatan(){
        return $this->belongsTo(Penempatan::class, 'id_penempatan');
    }

    public function detail(){
        return $this->hasMany(DetailPenilaian::class, 'id_penilaian');
    }
}
