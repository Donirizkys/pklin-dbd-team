<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\RekapSiswaService;
use App\Support\AksesPresensi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, RekapSiswaService $rekap): JsonResponse
    {
        $penempatan = $request->user()->siswa?->penempatan()
            ->where('status', 'aktif')
            ->with('mitra.aturan')
            ->latest('id')
            ->first();

        $data = $penempatan
            ? $rekap->ringkasan($penempatan, now(RekapSiswaService::TZ))
            : ['rekap' => RekapSiswaService::kosong(), 'aturan' => null];

        // Status tombol kamera di aplikasi; aturan yang sama dipakai saat presensi dikirim.
        $sekarang = now(RekapSiswaService::TZ);
        $data['presensi'] = AksesPresensi::cek(
            AksesPresensi::penempatan($request->user()->id, $sekarang),
            $sekarang,
            $rekap,
        );

        return response()->json(['data' => $data]);
    }
}