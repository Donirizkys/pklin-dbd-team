<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public function updateFoto(Request $request): JsonResponse
    {
        $request->validate([
            'foto' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        $siswa = $request->user()->siswa;
        abort_unless($siswa, 404, 'Data siswa tidak ditemukan.');

        $lama = $siswa->foto_profile;
        $baru = $request->file('foto')->store('profile', 'public');

        $siswa->update(['foto_profile' => $baru]);

        if ($lama) {
            Storage::disk('public')->delete($lama);
        }

        return response()->json([
            'message' => 'Foto profil diperbarui.',
            'foto_url' => asset('storage/'.$baru),
        ]);
    }
}