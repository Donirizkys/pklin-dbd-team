<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request){
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::where('username', $data['username'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)){
            return response()->json(['message' => 'Username atau password salah.'], 401);
        }

        if ($user->status !== 'aktif'){
            return response() ->json(['message' => 'Akun tidak aktif'], 403);
        }

        if($user->role !== 'siswa'){
            return response()->json([
                'message' => 'Aplikasi mobile hanya untuk siswa. Gunakan dashboard web.'
            ], 403);
        }

        $token = $user->createToken($data['device_name'] ?? 'mobile')->plainTextToken;

        return response()->json([
            'message' => 'Login Berhasil',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->userPayload($user),
        ]);
    }

    public function logout(Request $request){
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logout berhasil']);
    }

    public function profile(Request $request)
    {
        return response()->json(['data' => $this->userPayload($request->user())]);
    }

    private function userPayload(User $user): array
    {
        $siswa = $user->siswa;

        $penempatan = $siswa?->penempatan()
            ->where('status', 'aktif')
            ->with(['mitra.aturan', 'guru:id,nama,no_telp', 'periode:id,tahun_ajaran'])
            ->latest('id')
            ->first();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'status' => $user->status,
            'siswa' => $siswa ? [   
                'id' => $siswa->id,
                'nis' => $siswa->nis,
                'nama' => $siswa->nama,
                'kelas' => $siswa->kelas,
                // Butuh `php artisan storage:link`
                'foto_url' => $siswa->foto_profile
                    ? asset('storage/'.$siswa->foto_profile)
                    : null,
            ] : null,
            'penempatan' => $penempatan,
        ];
    }
}
