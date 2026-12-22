<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\RekapSiswaService;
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

        return response()->json(['data' => $data]);
    }
}