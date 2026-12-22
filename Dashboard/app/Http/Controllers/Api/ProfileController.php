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
            'foto' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ], [
            'foto.required' => 'Foto wajib dipilih.',
            'foto.uploaded' => 'Foto gagal diunggah. Ukurannya mungkin melebihi batas server.',
            'foto.image' => 'Berkas harus berupa gambar.',
            'foto.mimes' => 'Format foto harus JPG atau PNG.',
            'foto.max' => 'Ukuran foto maksimal 5 MB.',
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