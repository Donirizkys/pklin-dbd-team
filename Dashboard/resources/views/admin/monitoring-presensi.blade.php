@extends('layouts.admin', ['active' => 'monitoring'])
@section('title', 'Monitoring Presensi Global')

@php
    $keep = request()->only(['q', 'periode', 'per']);
    $badge = [
        'hadir' => ['b-hadir', 'HADIR'],
        'terlambat' => ['b-telat', 'TERLAMBAT'],
        'izin' => ['b-izin', 'IZIN SAKIT'],
        'belum' => ['b-belum', 'BELUM PRESENSI'],
        'alpha' => ['b-alpha', 'ALPHA'],
        'libur' => ['b-libur', 'LIBUR'],
    ];
@endphp

@section('content')
  <div>
    <h1 class="page-title">Monitoring Presensi Global</h1>
    <p class="page-sub">Pemantauan real-time kehadiran seluruh siswa PKL lintas instansi Mitra DUDI, validasi radius lokasi GPS, serta status keterlambatan dan izin.</p>
  </div>

  <div class="stats stats-4 mon-stats">
    <div class="card stat"><div class="stat-top"><span class="mono lbl">HADIR TEPAT WAKTU</span><span class="stat-ico green"><x-icon name="check-circle" :size="18" /></span></div>
      <div class="stat-val"><b class="green">{{ $stats['tepat'] }}</b><span>/ {{ $stats['total'] }} Siswa</span></div></div>
    <div class="card stat"><div class="stat-top"><span class="mono lbl">TERLAMBAT</span><span class="stat-ico amber"><x-icon name="clock" :size="18" /></span></div>
      <div class="stat-val"><b class="c-amber">{{ $stats['telat'] }}</b><span>Siswa</span></div></div>
    <div class="card stat"><div class="stat-top"><span class="mono lbl">IZIN / SAKIT</span><span class="stat-ico blue"><x-icon name="file-text" :size="18" /></span></div>
      <div class="stat-val"><b class="c-blue">{{ $stats['izin'] }}</b><span>Siswa</span></div></div>
        <div class="card stat"><div class="stat-top"><span class="mono lbl">{{ $tgl < $hariIni ? 'ALPHA' : 'BELUM PRESENSI' }}</span><span class="stat-ico red"><x-icon name="alert" :size="18" /></span></div>
      <div class="stat-val"><b class="c-red">{{ $tgl < $hariIni ? $stats['alpha'] : $stats['belum'] }}</b><span>Siswa{{ $tgl === $hariIni && $stats['alpha'] ? ' · '.$stats['alpha'].' alpha' : '' }}</span></div></div>
  </div>

  <section class="card panel">
    <form method="GET" action="{{ route('admin.monitoring.index') }}" class="filter-bar">
      @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
      <span class="filter-label">Filter:</span>
      <input type="date" name="tanggal" class="sel" value="{{ $tgl }}" max="{{ $hariIni }}" onchange="this.form.submit()">
      <select name="kelas" class="sel" onchange="this.form.submit()">
        <option value="">Semua Kelas / Jurusan</option>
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
      <select name="status" class="sel" onchange="this.form.submit()">
        <option value="">Semua Status</option>
        <option value="hadir" @selected($status === 'hadir')>Hadir Tepat Waktu</option>
        <option value="terlambat" @selected($status === 'terlambat')>Terlambat</option>
        <option value="izin" @selected($status === 'izin')>Izin / Sakit</option>
        <option value="belum" @selected($status === 'belum')>Belum Presensi</option>
        <option value="alpha" @selected($status === 'alpha')>Alpha</option>
      </select>
    </form>

    <div class="table-wrap">
      <table class="tbl mon-table">
        <thead>
          <tr><th>Siswa</th><th>Mitra DUDI &amp; Pembimbing</th><th>Waktu Presensi</th><th>Radius</th><th>Status Presensi</th><th class="aksi">Keterangan</th></tr>
        </thead>
        <tbody>
          @forelse ($rows as $r)
            <tr>
              <td>
                <b>{{ $r->nama }}</b>
                <span class="sub">NISN: {{ $r->nis }}</span>
                <span class="sub">{{ $r->kelas }}</span>
              </td>
              <td>
                <b>{{ $r->mitra ?? '-' }}</b>
                <span class="sub">Dudi: <b>{{ $r->dudi ?? '-' }}</b></span>
                <span class="sub">Pembimbing: <b>{{ $r->guru ?? '-' }}</b></span>
              </td>
              <td>
                @if ($r->masuk)
                  <span class="wk">{{ $r->masuk }} WIB
                    @if ($r->status === 'hadir')<span class="tag ok">(Masuk)</span>@elseif ($r->status === 'terlambat')<span class="tag late">(Terlambat)</span>@endif
                  </span>
                  @if ($r->status === 'izin')
                    @if ($r->ket)<span class="sub">{{ $r->ket }}</span>@endif
                  @elseif ($r->pulang)
                    <span class="wk">{{ $r->pulang }} WIB <span class="tag ok">(Pulang)</span></span>
                  @else
                    <span class="sub">Belum Pulang</span>
                  @endif
                @else
                  <span class="dash">----------</span>
                @endif
              </td>
              <td>
                @if (in_array($r->status, ['hadir', 'terlambat'], true) && $r->jarak !== null)
                  <span class="wk">{{ round($r->jarak) }} m</span>
                  <span class="note {{ $r->akurat ? 'ok' : 'late' }}">{{ $r->akurat ? 'Dalam Radius' : 'Luar Radius' }}</span>
                @else
                  <span class="dash">----------</span>
                @endif
              </td>
              <td><span class="badge {{ $badge[$r->status][0] }}">&bull; {{ $badge[$r->status][1] }}</span></td>
              <td class="aksi"><button type="button" class="btn-detail" data-detail="{{ json_encode($r->detail) }}">Detail</button></td>
            </tr>
          @empty
            <tr><td colspan="6" class="empty">Tidak ada siswa dengan penempatan aktif yang cocok dengan filter ini.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @include('admin._pagination')
  </section>
@endsection

@section('modals')
<div class="modal" id="presensiModal" hidden>
  <div class="modal-box modal-lg" role="dialog" aria-modal="true" aria-labelledby="pmTitle">
    <button type="button" class="modal-x" data-close aria-label="Tutup"><x-icon name="x" :size="18" /></button>
    <h3 id="pmTitle">Detail Presensi</h3>
    <div id="pmBody"></div>
  </div>
</div>
@endsection