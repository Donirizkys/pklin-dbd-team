<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kegiatan;
use App\Models\Penempatan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KegiatanController extends Controller
{
    private const TZ = 'Asia/Jakarta';

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['limit' => ['nullable', 'integer', 'between:1,50']]);

        $kegiatan = $this->milik($request)
            ->orderByDesc('id') // terakhir diinput di atas
            ->when($data['limit'] ?? null, fn ($q, $n) => $q->limit((int) $n))
            ->get()
            ->map(fn (Kegiatan $k) => $this->baris($k));

        return response()->json(['data' => $kegiatan]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validasi($request);
        $tanggal = now(self::TZ)->toDateString();

        $penempatan = Penempatan::where('status', 'aktif')
            ->whereHas('siswa', fn ($q) => $q->where('id_user', $request->user()->id))
            ->whereDate('tanggal_mulai', '<=', $tanggal)
            ->whereDate('tanggal_selesai', '>=', $tanggal)
            ->latest('id')
            ->first();

        if (! $penempatan) {
            return response()->json(['message' => 'Anda tidak memiliki penempatan PKL yang aktif hari ini.'], 422);
        }

        $kegiatan = Kegiatan::create($data + [
            'id_penempatan' => $penempatan->id,
            'tanggal' => $tanggal,
        ]);

        return response()->json(['message' => 'Kegiatan berhasil dicatat.', 'data' => $this->baris($kegiatan)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $data = $this->validasi($request);
        $kegiatan = $this->milik($request)->findOrFail($id);
        $kegiatan->update($data);

        return response()->json(['message' => 'Kegiatan berhasil diperbarui.', 'data' => $this->baris($kegiatan)]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->milik($request)->findOrFail($id)->delete();

        return response()->json(['message' => 'Kegiatan dihapus.']);
    }

    /** Hanya kegiatan milik siswa yang login. */
    private function milik(Request $request)
    {
        return Kegiatan::whereHas('penempatan.siswa', fn ($q) => $q->where('id_user', $request->user()->id));
    }

    private function validasi(Request $request): array
    {
        return $request->validate([
            'isi_kegiatan' => ['required', 'string', 'max:1000'],
            'jam_kegiatan' => ['required', 'date_format:H:i'],
        ], [
            'isi_kegiatan.required' => 'Isi kegiatan wajib diisi.',
            'isi_kegiatan.max' => 'Isi kegiatan maksimal 1000 karakter.',
            'jam_kegiatan.required' => 'Jam kegiatan wajib diisi.',
            'jam_kegiatan.date_format' => 'Format jam harus HH:MM.',
        ]);
    }

    private function baris(Kegiatan $k): array
    {
        return [
            'id' => $k->id,
            'isi' => $k->isi_kegiatan,
            'tanggal' => $k->tanggal->toDateString(),
            'jam' => $k->jam_kegiatan ? substr((string) $k->jam_kegiatan, 0, 5) : null,
        ];
    }
}