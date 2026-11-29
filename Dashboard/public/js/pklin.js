(function () {
  // Jam berjalan (WIB)
  var clock = document.getElementById('clock');
  if (clock) {
    var tick = function () {
      var d = new Date();
      var wib = new Date(d.getTime() + d.getTimezoneOffset() * 60000 + 7 * 3600000);
      var p = function (n) { return String(n).padStart(2, '0'); };
      clock.textContent = p(wib.getHours()) + ':' + p(wib.getMinutes()) + ':' + p(wib.getSeconds());
    };
    tick(); setInterval(tick, 1000);
  }

  // Tombol muat ulang
  var rf = document.querySelector('[data-refresh]');
  if (rf) rf.addEventListener('click', function () { location.reload(); });

  // Toast untuk fitur yang belum tersedia
  var toast = document.getElementById('toast'), tt;
  document.addEventListener('click', function (ev) {
    var el = ev.target.closest('[data-soon]');
    if (!el || !toast) return;
    ev.preventDefault();
    toast.textContent = 'Fitur ini belum tersedia (akan dikembangkan berikutnya).';
    toast.classList.add('show');
    clearTimeout(tt); tt = setTimeout(function () { toast.classList.remove('show'); }, 2200);
  });

  // Tampilkan / sembunyikan kata sandi
  var btn = document.getElementById('pwToggle'), pw = document.getElementById('password');
  if (btn && pw) {
    btn.addEventListener('click', function () {
      var show = pw.type === 'password';
      pw.type = show ? 'text' : 'password';
      btn.querySelector('[data-eye]').hidden = show;
      btn.querySelector('[data-eye-off]').hidden = !show;
      btn.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    });
  }

    // Dropdown Tahun Ajaran
  var ta = document.getElementById('taDropdown');
  if (ta) {
    var tbtn = ta.querySelector('[data-ta-toggle]'), menu = ta.querySelector('.ta-menu');
    var closeMenu = function () { menu.hidden = true; tbtn.setAttribute('aria-expanded', 'false'); };
    tbtn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = menu.hidden;
      menu.hidden = !open;
      tbtn.setAttribute('aria-expanded', String(open));
      if (open) { var a = menu.querySelector('a.active'); if (a) menu.scrollTop = a.offsetTop - 6; }
    });
    document.addEventListener('click', function (e) { if (!ta.contains(e.target)) closeMenu(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeMenu(); });
  }

    // Pop up detail presensi (dashboard pembimbing)
  var pm = document.getElementById('presensiModal');
  if (pm) {
    var pmBody = document.getElementById('pmBody');
    var mk = function (tag, cls, text) {
      var n = document.createElement(tag);
      if (cls) n.className = cls;
      if (text != null) n.textContent = text;
      return n;
    };
    var info = function (k, v) {
      var f = document.createDocumentFragment();
      f.appendChild(mk('span', 'pm-k', k));
      var s = mk('span', 'pm-v');
      if (v instanceof Node) s.appendChild(v); else s.textContent = (v == null || v === '') ? '-' : v;
      f.appendChild(s);
      return f;
    };
    var foto = function (judul, src) {
      var f = mk('figure', 'pm-foto');
      f.appendChild(mk('figcaption', null, judul));
      if (src) {
        var a = mk('a'); a.href = src; a.target = '_blank'; a.rel = 'noopener';
        var i = mk('img'); i.src = src; i.alt = judul;
        a.appendChild(i); f.appendChild(a);
      } else {
        f.appendChild(mk('div', 'pm-empty', 'Belum ada foto'));
      }
      return f;
    };
    var sesi = function (judul, s, radius) {
      var sec = mk('section', 'pm-sec');
      sec.appendChild(mk('h4', null, judul));
      var g = mk('div', 'pm-grid');
      g.appendChild(info('Waktu', s.waktu ? s.waktu + ' WIB' + (s.ket ? ' (' + s.ket + ')' : '') : null));
      g.appendChild(info('Jarak', s.jarak != null ? Math.round(s.jarak) + ' m dari lokasi mitra (batas ' + radius + ' m)' : null));
      var peta = null;
      if (s.lat != null && s.lng != null) {
        peta = mk('a', null, 'Lihat di peta');
        peta.href = 'https://www.google.com/maps?q=' + s.lat + ',' + s.lng;
        peta.target = '_blank'; peta.rel = 'noopener';
      }
      g.appendChild(info('Lokasi', peta));
      sec.appendChild(g);
      sec.appendChild(foto('Foto ' + judul.toLowerCase(), s.foto));
      return sec;
    };
    var render = function (d) {
      pmBody.textContent = '';
      var idn = mk('section', 'pm-sec'), g = mk('div', 'pm-grid');
      [['Nama', d.nama], ['NIS', d.nis], ['Kelas', d.kelas], ['Penempatan', d.mitra], ['Tanggal', d.tanggal], ['Status', d.status_label]]
        .forEach(function (x) { g.appendChild(info(x[0], x[1])); });
      idn.appendChild(g);
      pmBody.appendChild(idn);

      if (d.status === 'belum') pmBody.appendChild(mk('p', 'pm-note', 'Siswa belum melakukan presensi hari ini.'));
      if (d.status === 'hadir') {
        pmBody.appendChild(sesi('Presensi Masuk', d.masuk, d.radius));
        pmBody.appendChild(sesi('Presensi Pulang', d.pulang, d.radius));
      }
      if (d.status === 'izin') {
        var b = mk('section', 'pm-sec');
        b.appendChild(mk('h4', null, 'Bukti Izin'));
        b.appendChild(foto('Surat dokter / bukti izin', d.bukti));
        pmBody.appendChild(b);
      }
      if (d.catatan) {
        var c = mk('section', 'pm-sec');
        c.appendChild(mk('h4', null, 'Catatan'));
        c.appendChild(mk('p', 'pm-note', d.catatan));
        pmBody.appendChild(c);
      }
    };
    document.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-detail]');
      if (btn) { render(JSON.parse(btn.dataset.detail)); pm.hidden = false; return; }
      if (ev.target === pm || ev.target.closest('#presensiModal [data-close]')) pm.hidden = true;
    });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') pm.hidden = true; });
  }

    // Pop up form (Kelola Data)
  document.addEventListener('click', function (ev) {
    var op = ev.target.closest('[data-modal-open]');
    if (op) { var m = document.getElementById(op.dataset.modalOpen); if (m) m.hidden = false; return; }
    var box = ev.target.closest('.js-modal');
    if (ev.target.classList.contains('js-modal') || (box && ev.target.closest('[data-modal-close]'))) box.hidden = true;
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') document.querySelectorAll('.js-modal').forEach(function (m) { m.hidden = true; });
  });
  var auto = document.querySelector('[data-auto-open]');
  if (auto) { var am = document.getElementById(auto.dataset.autoOpen); if (am) am.hidden = false; }

  // Centang semua baris
  var chkAll = document.getElementById('checkAll');
  if (chkAll) chkAll.addEventListener('change', function () {
    document.querySelectorAll('.rowchk').forEach(function (c) { c.checked = chkAll.checked; });
  });
})();
