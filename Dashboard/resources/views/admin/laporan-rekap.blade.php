@extends('layouts.admin', ['active' => 'laporan'])
@section('title', 'Laporan & Rekap')

@php
    $keep = request()->only(['q', 'periode', 'per']);
    $paramExport = request()->except(['page', 'per']);
@endphp

@section('content')
  <div class="page-head">
    <div>
      <h1 class="page-title">Laporan &amp; Rekap</h1>
      <p class="page-sub">Rekapitulasi kumulatif kehadiran, keterlambatan, izin, dan ketidakhadiran siswa PKL untuk evaluasi berkala dan laporan administrasi.</p>
    </div>
    <div class="head-actions">
      <a class="btn-outline" href="{{ route('admin.laporan.excel', $paramExport) }}"><x-icon name="file-text" :size="16" class="ico-green" /> Ekspor Excel</a>
      <a class="btn-primary" href="{{ route('admin.laporan.cetak', $paramExport) }}" target="_blank" rel="noopener"><x-icon name="printer" :size="16" /> Cetak PDF</a>
    </div>
  </div>

  <div class="stats stats-4 mon-stats">
    <div class="card stat"><div class="stat-top"><span class="mono lbl">TOTAL SISWA PKL</span><span class="stat-ico blue"><x-icon name="users" :size="18" /></span></div>
      <div class="stat-val"><b>{{ $stats['total'] }}</b><span>Siswa</span></div></div>
    <div class="card stat"><div class="stat-top"><span class="mono lbl">RATA-RATA KEHADIRAN</span><span class="stat-ico green"><x-icon name="chart" :size="18" /></span></div>
      <div class="stat-val"><b class="green">{{ $stats['rata'] !== null ? number_format($stats['rata'], 1, ',', '.') . '%' : '-' }}</b><span>Periode Aktif</span></div></div>
    <div class="card stat"><div class="stat-top"><span class="mono lbl">TOTAL IZIN &amp; SAKIT</span><span class="stat-ico amber"><x-icon name="file-text" :size="18" /></span></div>
      <div class="stat-val"><b class="c-amber">{{ $stats['izin'] }}</b><span>Hari Tercatat</span></div></div>
    <div class="card stat"><div class="stat-top"><span class="mono lbl">TOTAL ALPHA</span><span class="stat-ico red"><x-icon name="alert" :size="18" /></span></div>
      <div class="stat-val"><b class="c-red">{{ $stats['alpha'] }}</b><span>Tanpa Keterangan</span></div></div>
  </div>

  <section class="card panel">
    <form method="GET" action="{{ route('admin.laporan.index') }}" class="filter-bar">
      @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
      <span class="filter-label">Filter Rekap:</span>
      <input type="month" name="bulan" class="sel" value="{{ $bulan }}" max="{{ $hariIni->format('Y-m') }}" onchange="this.form.submit()">
      <select name="kelas" class="sel" onchange="this.form.submit()">
        <option value="">Semua Kelas</option>
        @foreach ($kelasList as $k)<option value="{{ $k }}" @selected($k === $kelas)>{{ $k }}</option>@endforeach
      </select>
      <select name="mitra" class="sel" onchange="this.form.submit()">
        <option value="">Semua Mitra DUDI</option>
        @foreach ($mitraList as $m)<option value="{{ $m->id }}" @selected((int) $mitraId === $m->id)>{{ $m->nama_instansi }}</option>@endforeach
      </select>
      <select name="guru" class="sel" onchange="this.form.submit()">
        <option value="">Semua Pembimbing</option>
        @foreach ($guruList as $g)<option value="{{ $g->id }}" @selected((int) $guruId === $g->id)>{{ $g->nama }}</option>@endforeach
      </select>
    </form>

    <div class="table-wrap">
      <table class="tbl rk-table">
        <thead>
          <tr><th>Siswa</th><th>Mitra DUDI &amp; Pembimbing</th><th class="num">Hadir</th><th class="num">Terlambat</th><th class="num">Izin/Sakit</th><th class="num">Alpha</th><th class="num">Kehadiran</th><th class="aksi">Aksi</th></tr>
        </thead>
        <tbody>
          @forelse ($rows as $r)
            <tr>
              <td>
                <div class="person">
                  <span class="avatar"><x-icon name="user" :size="20" /></span>
                  <div><b>{{ $r->nama }}</b><small>NISN: {{ $r->nis }}</small><small>{{ $r->kelas }}</small></div>
                </div>
              </td>
              <td>
                <b>{{ $r->mitra ?? '-' }}</b>
                <span class="sub">Dudi: <b>{{ $r->dudi ?? '-' }}</b></span>
                <span class="sub">Pembimbing: <b>{{ $r->guru ?? '-' }}</b></span>
              </td>
              <td class="num n-green">{{ $r->hadir }} Hari</td>
              <td class="num n-amber">{{ $r->terlambat }} Kali</td>
              <td class="num n-blue">{{ $r->izin }} Hari</td>
              <td class="num {{ $r->alpha > 0 ? 'n-red' : 'n-grey' }}">{{ $r->alpha }} Hari</td>
              <td class="num"><span class="pct pct-{{ $r->kelasPct }}">{{ $r->persenLabel }}</span></td>
              <td class="aksi"><button type="button" class="btn-detail" data-rekap="{{ json_encode($r->detail) }}">Detail</button></td>
            </tr>
          @empty
            <tr><td colspan="8" class="empty">Tidak ada siswa yang cocok dengan filter ini.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @include('admin._pagination')
  </section>
@endsection

@section('modals')
<div class="modal" id="rekapModal" hidden>
  <div class="modal-box modal-lg" role="dialog" aria-modal="true" aria-labelledby="rkTitle">
    <button type="button" class="modal-x" data-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3 id="rkTitle">Detail Rekap Presensi</h3>
    <div id="rkBody"></div>
  </div>
</div>
@endsection
