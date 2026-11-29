@extends('layouts.app')
@section('title', 'Dashboard Pembimbing')

@php
    $menu = [
        ['dashboard', 'dashboard', 'Dashboard', 'guru.dashboard'],
        ['monitoring', 'pin', 'Monitoring Presensi', null],
        ['koordinasi', 'handshake', 'Koordinasi Mitra Industri', null],
    ];
    $taLabel = fn ($p) => 'TA ' . $p->tahun_ajaran . ' - Semester ' . ucfirst($p->semester);
    $opsiStatus = ['' => 'Semua Status', 'hadir' => 'Hadir', 'izin' => 'Izin', 'belum' => 'Belum Presensi'];
    $badge = ['hadir' => ['b-hadir', 'HADIR'], 'izin' => ['b-izin', 'IZIN'], 'belum' => ['b-belum', 'BELUM PRESENSI']];
@endphp

@section('body')
<div class="app">
  <aside class="sidebar">
    <div class="brand">
    <img src="{{ asset('images/Logo_PKLin.png') }}" alt="Logo Sekolah" class="brand-logo">
    <span>Presensi<br>PKLin</span>
    </div>
    <div class="side-label">ADMINISTRASI</div>
    <nav class="side-nav">
      @foreach ($menu as [$key, $ico, $label, $route])
        @if ($route)
          <a href="{{ route($route) }}" class="{{ $key === 'dashboard' ? 'active' : '' }}"><x-icon :name="$ico" :size="17" /><span>{{ $label }}</span></a>
        @else
          <a href="#" data-soon><x-icon :name="$ico" :size="17" /><span>{{ $label }}</span></a>
        @endif
      @endforeach
    </nav>
    <div class="side-bottom">
      <a href="#" data-soon><x-icon name="settings" :size="17" /><span>Pengaturan Sistem</span></a>
      <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="linklike"><x-icon name="logout" :size="20" /><span>Logout</span></button>
      </form>
    </div>
  </aside>

  <div class="main">
    <header class="topbar">
      <form method="GET" action="{{ route('guru.dashboard') }}" class="search">
        <x-icon name="search" :size="16" />
        <input type="search" name="q" value="{{ $q }}" placeholder="Cari Siswa, NIS, Mitra...">
        @foreach (request()->except(['q', 'page']) as $k => $v)
          @if (! is_array($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
        @endforeach
      </form>

      <div class="topbar-right">
        <div class="ta-dropdown" id="taDropdown">
          <button type="button" class="ta-chip" data-ta-toggle aria-haspopup="listbox" aria-expanded="false">
            <x-icon name="graduation" :size="16" />
            <span>{{ $periodeDipilih ? $taLabel($periodeDipilih) : 'Belum ada periode' }}</span>
            <x-icon name="chevron-down" :size="14" />
          </button>
          <ul class="ta-menu" role="listbox" hidden>
            @forelse ($periodeList as $p)
              <li>
                <a href="{{ request()->fullUrlWithQuery(['periode' => $p->id, 'page' => null]) }}"
                   class="{{ $periodeDipilih && $p->id === $periodeDipilih->id ? 'active' : '' }}" role="option">
                  <span>{{ $taLabel($p) }}</span>
                  @if ($periodeDipilih && $p->id === $periodeDipilih->id)<x-icon name="check" :size="14" />@endif
                </a>
              </li>
            @empty
              <li class="ta-empty">Belum ada periode</li>
            @endforelse
          </ul>
        </div>
        <div class="clock-chip"><x-icon name="clock" :size="16" /><span>Hari ini, <b id="clock">--:--:--</b> WIB</span>
          <button type="button" class="refresh" data-refresh aria-label="Muat ulang"><x-icon name="refresh" :size="15" /></button></div>
      </div>
    </header>

    <main class="content">
      <section class="card pb-welcome">
        <h1>Selamat Datang, {{ $guru->nama }}</h1>
        <p>NIP. <b>{{ $guru->nip }}</b></p>
        <p>Email. <b>{{ $guru->email }}</b></p>
        <p>No Telp. <b>{{ $guru->no_telp ?? '-' }}</b></p>
      </section>

      <div class="stats stats-3">
        <div class="card stat"><div class="stat-top"><span class="mono lbl">TOTAL BIMBINGAN</span><span class="stat-ico blue"><x-icon name="users" :size="18" /></span></div>
          <div class="stat-val"><b>{{ $stats['total'] }}</b><span>Siswa Terdaftar</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">HADIR HARI INI</span><span class="stat-ico green"><x-icon name="shield" :size="18" /></span></div>
          <div class="stat-val"><b class="green">{{ $stats['hadir'] }}</b><span>/ {{ $stats['total'] }} Siswa</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">MITRA DUDI</span><span class="stat-ico blue"><x-icon name="building" :size="18" /></span></div>
          <div class="stat-val"><b>{{ $stats['mitra'] }}</b><span>Perusahaan</span></div></div>
      </div>

      <section class="card panel">
        <div class="panel-head">
          <h2>Presensi Harian Siswa Bimbingan</h2>
          <form method="GET" action="{{ route('guru.dashboard') }}" class="pill-select filter">
            <x-icon name="filter" :size="14" />
            @foreach (request()->except(['status', 'page']) as $k => $v)
              @if (! is_array($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <select name="status" onchange="this.form.submit()">
              @foreach ($opsiStatus as $k => $v)<option value="{{ $k }}" @selected($k === $status)>Filter: {{ $v }}</option>@endforeach
            </select>
          </form>
        </div>

        <div class="table-wrap">
          <table class="tbl center">
            <thead>
              <tr><th>Siswa</th><th>Penempatan Industri</th><th>Waktu Presensi</th><th>Radius</th><th>Status Presensi</th><th>Keterangan</th></tr>
            </thead>
            <tbody>
              @forelse ($rows as $r)
                <tr>
                  <td>
                    <div class="person">
                      <span class="avatar">@if ($r->foto)<img src="{{ $r->foto }}" alt="Foto {{ $r->nama }}">@else<x-icon name="user" :size="20" />@endif</span>
                      <div><b>{{ $r->nama }}</b><small>NIS: {{ $r->nis }}</small><small>{{ $r->kelas }}</small></div>
                    </div>
                  </td>
                  <td class="strong">{{ $r->mitra ?? '-' }}</td>
                  <td>
                    @if ($r->masuk)
                      <b class="mono">{{ $r->masuk }} WIB</b>
                      @if ($r->status === 'hadir')<span class="note {{ $r->tepat ? 'ok' : 'late' }}">{{ $r->tepat ? 'Tepat Waktu' : 'Terlambat' }}</span>@endif
                      @if ($r->status === 'izin' && $r->ket)<span class="note">{{ $r->ket }}</span>@endif
                      @if ($r->pulang)<b class="mono">{{ $r->pulang }} WIB</b><span class="note ok">Pulang</span>@endif
                    @else
                      <span class="mono dash">----------</span>
                    @endif
                  </td>
                  <td>
                    @if ($r->status === 'hadir' && $r->jarak !== null)
                      <b>Radius {{ round($r->jarak) }} m</b>
                      <span class="note {{ $r->akurat ? 'ok' : 'late' }}">{{ $r->akurat ? 'Akurat' : 'Di luar radius' }}</span>
                    @else
                      <span class="mono dash">----------</span>
                    @endif
                  </td>
                  <td><span class="badge {{ $badge[$r->status][0] }}">&bull; {{ $badge[$r->status][1] }}</span></td>
                  <td><button type="button" class="btn-detail" data-detail="{{ json_encode($r->detail) }}">Detail</button></td>
                </tr>
              @empty
                <tr><td colspan="6" class="empty">Tidak ada data siswa bimbingan.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
        @include('admin._pagination')
      </section>
    </main>
  </div>
</div>

<div class="modal" id="presensiModal" hidden>
  <div class="modal-box modal-lg" role="dialog" aria-modal="true" aria-labelledby="pmTitle">
    <button type="button" class="modal-x" data-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3 id="pmTitle">Detail Presensi</h3>
    <div id="pmBody"></div>
  </div>
</div>
@endsection