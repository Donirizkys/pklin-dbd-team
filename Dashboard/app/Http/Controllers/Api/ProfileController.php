<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public const DISK = 'public';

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
        $baru = $request->file('foto')->store('profile', self::DISK);

        $siswa->update(['foto_profile' => $baru]);

        if ($lama) {
            Storage::disk(self::DISK)->delete($lama);
        }

        return response()->json([
            'message' => 'Foto profil diperbarui.',
            'foto_url' => $siswa->fotoUrl(),
        ]);
    }

    public function hapusFoto(Request $request): JsonResponse
    {
        $siswa = $request->user()->siswa;
        abort_unless($siswa, 404, 'Data siswa tidak ditemukan.');

        $lama = $siswa->foto_profile;
        $siswa->update(['foto_profile' => null]);

        if ($lama) {
            Storage::disk(self::DISK)->delete($lama);
        }

        return response()->json(['message' => 'Foto profil dihapus.', 'foto_url' => null]);
    }
}