<?php

namespace App\Http\Controllers;

use App\Models\{Guru, Mitra, Periode, Siswa, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KelolaDataController extends Controller
{
    private array $pesan = [
        'required' => ':attribute wajib diisi.',
        'unique' => ':attribute sudah terdaftar.',
        'email' => 'Format :attribute tidak valid.',
        'min' => ':attribute minimal :min karakter.',
        'max' => ':attribute terlalu panjang (maksimal :max).',
        'alpha_dash' => ':attribute hanya boleh huruf, angka, strip, dan garis bawah.',
        'in' => ':attribute tidak valid.',
        'numeric' => ':attribute harus berupa angka.',
        'between' => ':attribute harus antara :min dan :max.',
    ];

    private array $atribut = [
        'nama' => 'Nama', 'nis' => 'NIS', 'nip' => 'NIP', 'kelas' => 'Kelas',
        'no_telp' => 'No. telp', 'email' => 'Email', 'alamat' => 'Alamat', 'username' => 'Username',
        'password' => 'Kata sandi', 'nama_instansi' => 'Nama instansi', 'nama_pembimbing' => 'Nama pembimbing',
        'latitude' => 'Latitude', 'longitude' => 'Longitude',
    ];

    public function index(Request $request)
    {
        $input = $request->validate([
            'tab' => 'nullable|in:siswa,pembimbing,mitra',
            'q' => 'nullable|string|max:100',
            'per' => 'nullable|in:5,10,25,50',
            'periode' => 'nullable|integer',
            'jurusan' => 'nullable|string|max:50',
            'penempatan' => 'nullable|in:sudah,belum',
            'guru' => 'nullable|integer',
            'nama_pembimbing' => 'nullable|string|max:100',
            'urut' => 'nullable|in:az,za',
        ]);
        $tab = $input['tab'] ?? 'siswa';
        $q = $input['q'] ?? '';
        $per = (int) ($input['per'] ?? 10);
        $jur = $input['jurusan'] ?? '';
        $penempatan = $input['penempatan'] ?? '';
        $guruId = $input['guru'] ?? null;
        $npb = $input['nama_pembimbing'] ?? '';
        $dir = ($input['urut'] ?? 'az') === 'za' ? 'desc' : 'asc';

        // Tahun ajaran (periode)
        $periodeList = Periode::orderByDesc('tanggal_mulai')->orderByDesc('id')->get(['id', 'tahun_ajaran', 'semester', 'status']);
        $periodeAktif = $periodeList->firstWhere('status', 'aktif') ?? $periodeList->first();
        $periodeDipilih = $periodeList->firstWhere('id', (int) ($input['periode'] ?? 0)) ?? $periodeAktif;
        $pid = $periodeDipilih?->id;
        $aktif = fn ($x) => $x->where('status', 'aktif')->when($pid, fn ($y) => $y->where('id_periode', $pid));

        if ($tab === 'siswa') {
            $rows = Siswa::with(['penempatan' => fn ($x) => $aktif($x)->latest('id'), 'penempatan.mitra', 'penempatan.guru'])
                ->when($q, fn ($x) => $x->where(fn ($y) => $y->where('nama', 'like', "%$q%")->orWhere('nis', 'like', "%$q%")->orWhere('kelas', 'like', "%$q%")))
                ->when($jur, fn ($x) => $x->where(fn ($y) => $y->where('kelas', 'like', "% $jur")->orWhere('kelas', 'like', "% $jur %")))
                ->when($penempatan === 'sudah', fn ($x) => $x->whereHas('penempatan', $aktif))
                ->when($penempatan === 'belum', fn ($x) => $x->whereDoesntHave('penempatan', $aktif))
                ->when($guruId, fn ($x) => $x->whereHas('penempatan', fn ($y) => $aktif($y)->where('id_guru', $guruId)))
                ->orderBy('nama')
                ->paginate($per)->withQueryString()
                ->through(function ($s) {
                    $p = $s->penempatan->first();
                    $s->lokasi = $p?->mitra?->nama_instansi;
                    $s->guru_nama = $p?->guru?->nama;
                    $s->guru_nip = $p?->guru?->nip;
                    return $s;
                });
        } elseif ($tab === 'pembimbing') {
            $rows = Guru::when($q, fn ($x) => $x->where(fn ($y) => $y->where('nama', 'like', "%$q%")->orWhere('nip', 'like', "%$q%")->orWhere('email', 'like', "%$q%")))
                ->orderBy('nama', $dir)->paginate($per)->withQueryString();
        } else {
            $rows = Mitra::when($q, fn ($x) => $x->where(fn ($y) => $y->where('nama_instansi', 'like', "%$q%")->orWhere('nama_pembimbing', 'like', "%$q%")->orWhere('alamat', 'like', "%$q%")))
                ->when($npb, fn ($x) => $x->where('nama_pembimbing', $npb))
                ->orderBy('nama_instansi', $dir)->paginate($per)->withQueryString();
        }

        $jurusanList = Siswa::distinct()->pluck('kelas')
            ->map(fn ($k) => preg_match('/^(?:X|XI|XII)\s+(.+?)(?:\s+\d+)?$/i', trim($k), $m) ? strtoupper($m[1]) : null)
            ->filter()->unique()->sort()->values();
        $guruList = Guru::orderBy('nama')->get(['id', 'nama']);
        $mitraPembimbingList = Mitra::distinct()->orderBy('nama_pembimbing')->pluck('nama_pembimbing');
        $counts = ['siswa' => Siswa::count(), 'pembimbing' => Guru::count(), 'mitra' => Mitra::count()];
        $urut = $dir === 'desc' ? 'za' : 'az';

        return view('admin.kelola-data', compact(
            'tab', 'q', 'rows', 'counts', 'jur', 'penempatan', 'guruId', 'npb', 'urut',
            'jurusanList', 'guruList', 'mitraPembimbingList', 'periodeList', 'periodeDipilih'
        ));
    }

    public function storeSiswa(Request $request)
    {
        $d = $request->validateWithBag('siswa', [
            'nama' => 'required|string|max:100',
            'nis' => 'required|string|max:30|unique:siswa,nis',
            'kelas' => 'required|string|max:100',
            'no_telp' => 'nullable|string|max:20',
            'email' => 'required|email|max:100',
            'alamat' => 'nullable|string|max:500',
            'username' => 'required|string|max:50|alpha_dash|unique:users,username',
            'password' => 'required|string|min:6|max:255',
        ], $this->pesan, $this->atribut);

        DB::transaction(function () use ($d) {
            $u = User::create(['name' => $d['nama'], 'username' => $d['username'], 'password' => $d['password'], 'role' => 'siswa', 'status' => 'aktif']);
            Siswa::create([
                'id_user' => $u->id, 'nis' => $d['nis'], 'nama' => $d['nama'],
                'kelas' => $d['kelas'], 'no_telp' => $d['no_telp'] ?? null, 'email' => $d['email'], 'alamat' => $d['alamat'] ?? null,
            ]);
        });

        return redirect()->route('admin.kelola.index', ['tab' => 'siswa'])->with('sukses', 'Siswa "' . $d['nama'] . '" berhasil ditambahkan.');
    }

    public function storeGuru(Request $request)
    {
        $d = $request->validateWithBag('guru', [
            'nama' => 'required|string|max:255',
            'nip' => 'required|string|max:30|unique:guru,nip',
            'email' => 'required|email|max:100',
            'no_telp' => 'nullable|string|max:20',
            'username' => 'required|string|max:50|alpha_dash|unique:users,username',
            'password' => 'required|string|min:6|max:255',
        ], $this->pesan, $this->atribut);

        DB::transaction(function () use ($d) {
            $u = User::create(['name' => $d['nama'], 'username' => $d['username'], 'password' => $d['password'], 'role' => 'guru', 'status' => 'aktif']);
            Guru::create(['id_user' => $u->id, 'nip' => $d['nip'], 'nama' => $d['nama'], 'email' => $d['email'], 'no_telp' => $d['no_telp'] ?? null]);
        });

        return redirect()->route('admin.kelola.index', ['tab' => 'pembimbing'])->with('sukses', 'Pembimbing "' . $d['nama'] . '" berhasil ditambahkan.');
    }

    public function storeMitra(Request $request)
    {
        $d = $request->validateWithBag('mitra', [
            'nama_instansi' => 'required|string|max:150',
            'nama_pembimbing' => 'required|string|max:100',
            'alamat' => 'required|string|max:500',
            'no_telp' => 'nullable|string|max:20',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'username' => 'required|string|max:50|alpha_dash|unique:users,username',
            'password' => 'required|string|min:6|max:255',
        ], $this->pesan, $this->atribut);

        DB::transaction(function () use ($d) {
            $u = User::create(['name' => $d['nama_instansi'], 'username' => $d['username'], 'password' => $d['password'], 'role' => 'mitra', 'status' => 'aktif']);
            Mitra::create([
                'id_user' => $u->id, 'nama_instansi' => $d['nama_instansi'], 'nama_pembimbing' => $d['nama_pembimbing'],
                'alamat' => $d['alamat'], 'latitude' => $d['latitude'], 'longitude' => $d['longitude'], 'no_telp' => $d['no_telp'] ?? null,
            ]);
        });

        return redirect()->route('admin.kelola.index', ['tab' => 'mitra'])->with('sukses', 'Mitra "' . $d['nama_instansi'] . '" berhasil ditambahkan.');
    }
}