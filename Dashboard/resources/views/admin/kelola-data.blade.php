@extends('layouts.admin', ['active' => 'kelola'])
@section('title', 'Kelola Data')

@php
    $tabs = [
        'siswa' => ['Data Siswa (NISN)', $counts['siswa'], 'graduation'],
        'pembimbing' => ['Data Pembimbing', $counts['pembimbing'], 'user-check'],
        'mitra' => ['Mitra DUDI', $counts['mitra'], 'building'],
    ];
    $keep = request()->only(['q', 'periode', 'per']);
    $eS = $errors->getBag('siswa');
    $eG = $errors->getBag('guru');
    $eM = $errors->getBag('mitra');
    $autoOpen = $eS->any() ? 'modalSiswa' : ($eG->any() ? 'modalGuru' : ($eM->any() ? 'modalMitra' : null));
    $tombol = ['siswa' => ['modalSiswa', 'Tambah Siswa Baru'], 'pembimbing' => ['modalGuru', 'Tambah Pembimbing Baru'], 'mitra' => ['modalMitra', 'Tambah Mitra DUDI Baru']][$tab];
@endphp

@section('content')
  @if ($autoOpen)<span data-auto-open="{{ $autoOpen }}" hidden></span>@endif

  <div>
    <h1 class="page-title">Kelola Data</h1>
    <p class="page-sub">Manajemen terpusat identitas siswa Praktik Kerja Lapangan (PKL), kuota guru pembimbing sekolah, data mitra DUDI, serta kontrol kredensial presensi mandiri.</p>
  </div>

  @if (session('sukses'))<div class="alert-ok" role="status">{{ session('sukses') }}</div>@endif

  <section class="card panel">
    <div class="tabs-row">
      <div class="tabs">
        @foreach ($tabs as $key => [$label, $count, $ico])
          <a href="{{ route('admin.kelola.index', ['tab' => $key] + $keep) }}" class="tab {{ $key === $tab ? 'active' : '' }}">
            <x-icon :name="$ico" :size="14" /> {{ $label }} <span class="count">{{ $count }}</span>
          </a>
        @endforeach
      </div>
    </div>

    <form method="GET" action="{{ route('admin.kelola.index') }}" class="filter-bar">
      <input type="hidden" name="tab" value="{{ $tab }}">
      @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
      <span class="filter-label">Filter:</span>

      @if ($tab === 'siswa')
        <select name="jurusan" class="sel" onchange="this.form.submit()">
          <option value="">Semua Jurusan</option>
          @foreach ($jurusanList as $j)<option value="{{ $j }}" @selected($j === $jur)>{{ $j }}</option>@endforeach
        </select>
        <select name="penempatan" class="sel" onchange="this.form.submit()">
          <option value="">Semua Status Penempatan</option>
          <option value="sudah" @selected($penempatan === 'sudah')>Sudah Ditempatkan</option>
          <option value="belum" @selected($penempatan === 'belum')>Belum Ditempatkan</option>
        </select>
        <select name="guru" class="sel" onchange="this.form.submit()">
          <option value="">Semua Pembimbing Sekolah</option>
          @foreach ($guruList as $g)<option value="{{ $g->id }}" @selected((int) $guruId === $g->id)>{{ $g->nama }}</option>@endforeach
        </select>
      @elseif ($tab === 'pembimbing')
        <select name="urut" class="sel" onchange="this.form.submit()">
          <option value="az" @selected($urut === 'az')>Urutkan Nama (A - Z)</option>
          <option value="za" @selected($urut === 'za')>Urutkan Nama (Z - A)</option>
        </select>
      @else
        <select name="nama_pembimbing" class="sel" onchange="this.form.submit()">
          <option value="">Semua Pembimbing DUDI</option>
          @foreach ($mitraPembimbingList as $n)<option value="{{ $n }}" @selected($n === $npb)>{{ $n }}</option>@endforeach
        </select>
        <select name="urut" class="sel" onchange="this.form.submit()">
          <option value="az" @selected($urut === 'az')>Urutkan Instansi (A - Z)</option>
          <option value="za" @selected($urut === 'za')>Urutkan Instansi (Z - A)</option>
        </select>
      @endif

      <button type="button" class="btn-primary" data-modal-open="{{ $tombol[0] }}"><x-icon name="plus" :size="16" /> {{ $tombol[1] }}</button>
    </form>

    <div class="table-wrap">
      <table class="tbl">
        <thead>
          @if ($tab === 'siswa')
            <tr><th class="chk"><input type="checkbox" id="checkAll"></th><th>NISN &amp; Nama Siswa</th><th>Kelas &amp; Jurusan</th><th>Lokasi Mitra PKL</th><th>Pembimbing Sekolah</th><th class="aksi">Aksi</th></tr>
          @elseif ($tab === 'pembimbing')
            <tr><th class="chk"><input type="checkbox" id="checkAll"></th><th>Nama &amp; NIP</th><th>Email</th><th>No. Tlp</th><th class="aksi">Aksi</th></tr>
          @else
            <tr><th class="chk"><input type="checkbox" id="checkAll"></th><th>Nama Instansi</th><th>Nama Pembimbing</th><th>Alamat</th><th>No. Tlp</th><th class="aksi">Aksi</th></tr>
          @endif
        </thead>
        <tbody>
          @forelse ($rows as $x)
            <tr>
              <td class="chk"><input type="checkbox" class="rowchk"></td>
              @if ($tab === 'siswa')
                <td><b>{{ $x->nama }}</b><span class="cell-sub">{{ $x->nis }}</span></td>
                <td class="strong">{{ $x->kelas }}</td>
                <td>
                  @if ($x->lokasi)
                    <span class="strong">{{ $x->lokasi }}</span>
                  @else
                    <span class="badge-warn"><x-icon name="alert" :size="12" /> Belum Ditempatkan</span>
                    <span class="cell-sub">Menunggu konfirmasi kuota mitra</span>
                  @endif
                </td>
                <td>@if ($x->guru_nama)<b>{{ $x->guru_nama }}</b><span class="cell-sub">NIP. {{ $x->guru_nip }}</span>@else - @endif</td>
              @elseif ($tab === 'pembimbing')
                <td><b>{{ $x->nama }}</b><span class="cell-sub">NIP. {{ $x->nip }}</span></td>
                <td>{{ $x->email }}</td>
                <td>{{ $x->no_telp ?? '-' }}</td>
              @else
                <td class="strong">{{ $x->nama_instansi }}</td>
                <td class="strong">{{ $x->nama_pembimbing }}</td>
                <td>{{ $x->alamat }}</td>
                <td>{{ $x->no_telp ?? '-' }}</td>
              @endif
              <td class="aksi">
                <button type="button" class="ib" data-soon title="Lihat"><x-icon name="eye" :size="16" /></button>
                <button type="button" class="ib ib-blue" data-soon title="Ubah"><x-icon name="pencil" :size="16" /></button>
                <button type="button" class="ib ib-red" data-soon title="Hapus"><x-icon name="trash" :size="16" /></button>
              </td>
            </tr>
          @empty
            <tr><td colspan="6" class="empty">Data tidak ditemukan.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @include('admin._pagination')
  </section>
@endsection

@section('modals')
{{-- ===== Tambah Siswa ===== --}}
<div class="modal js-modal" id="modalSiswa" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Tambah Siswa Baru</h3>
    <form method="POST" action="{{ route('admin.kelola.siswa.store') }}">
      @csrf
      <div class="fm-grid">
        <x-field bag="siswa" name="nama" label="Nama Lengkap" :full="true" />
        <x-field bag="siswa" name="nis" label="NIS" />
        <x-field bag="siswa" name="kelas" label="Kelas &amp; Jurusan" hint="Contoh: XII RPL 1" />
        <x-field bag="siswa" name="no_telp" label="No. Telp" :required="false" />
        <x-field bag="siswa" name="email" label="Email" type="email" />
        <div class="fm-field full">
          <label for="siswa-alamat">Alamat</label>
          <textarea id="siswa-alamat" name="alamat" class="fm-input">{{ $eS->any() ? old('alamat') : '' }}</textarea>
        </div>
        <div class="fm-sep">Akun login siswa</div>
        <x-field bag="siswa" name="username" label="Username" />
        <x-field bag="siswa" name="password" label="Kata Sandi" type="password" hint="Minimal 6 karakter" />
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan Siswa</button>
      </div>
    </form>
  </div>
</div>

{{-- ===== Tambah Pembimbing ===== --}}
<div class="modal js-modal" id="modalGuru" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Tambah Pembimbing Baru</h3>
    <form method="POST" action="{{ route('admin.kelola.guru.store') }}">
      @csrf
      <div class="fm-grid">
        <x-field bag="guru" name="nama" label="Nama Lengkap" :full="true" />
        <x-field bag="guru" name="nip" label="NIP" />
        <x-field bag="guru" name="no_telp" label="No. Telp" :required="false" />
        <x-field bag="guru" name="email" label="Email" type="email" :full="true" />
        <div class="fm-sep">Akun login pembimbing</div>
        <x-field bag="guru" name="username" label="Username" />
        <x-field bag="guru" name="password" label="Kata Sandi" type="password" hint="Minimal 6 karakter" />
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan Pembimbing</button>
      </div>
    </form>
  </div>
</div>

{{-- ===== Tambah Mitra DUDI ===== --}}
<div class="modal js-modal" id="modalMitra" hidden>
  <div class="modal-box modal-lg">
    <button type="button" class="modal-x" data-modal-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3>Tambah Mitra DUDI Baru</h3>
    <form method="POST" action="{{ route('admin.kelola.mitra.store') }}">
      @csrf
      <div class="fm-grid">
        <x-field bag="mitra" name="nama_instansi" label="Nama Instansi" :full="true" />
        <x-field bag="mitra" name="nama_pembimbing" label="Nama Pembimbing" />
        <x-field bag="mitra" name="no_telp" label="No. Telp" :required="false" />
        <div class="fm-field full">
          <label for="mitra-alamat">Alamat <i>*</i></label>
          <textarea id="mitra-alamat" name="alamat" class="fm-input {{ $eM->has('alamat') ? 'invalid' : '' }}" required>{{ $eM->any() ? old('alamat') : '' }}</textarea>
          @if ($eM->has('alamat'))<span class="fm-err">{{ $eM->first('alamat') }}</span>@endif
        </div>
        <x-field bag="mitra" name="latitude" label="Latitude" hint="Contoh: -7.6051000 (klik kanan lokasi di Google Maps)" />
        <x-field bag="mitra" name="longitude" label="Longitude" hint="Contoh: 111.9042000" />
        <div class="fm-sep">Akun login mitra</div>
        <x-field bag="mitra" name="username" label="Username" />
        <x-field bag="mitra" name="password" label="Kata Sandi" type="password" hint="Minimal 6 karakter" />
      </div>
      <div class="fm-actions">
        <button type="button" class="btn-ghost" data-modal-close>Batal</button>
        <button type="submit" class="btn-primary">Simpan Mitra</button>
      </div>
    </form>
  </div>
</div>
@endsection