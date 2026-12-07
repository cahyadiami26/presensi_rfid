/* ==================================================================
   HadirQu — UI Scripts
   ================================================================== */
(function () {
    'use strict';

    /* ---------- Dropdown profil ---------- */
    document.querySelectorAll('[data-dropdown-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var dd = btn.closest('.dropdown');
            document.querySelectorAll('.dropdown.is-open').forEach(function (o) {
                if (o !== dd) o.classList.remove('is-open');
            });
            dd.classList.toggle('is-open');
        });
    });
    document.addEventListener('click', function () {
        document.querySelectorAll('.dropdown.is-open').forEach(function (o) {
            o.classList.remove('is-open');
        });
    });

    /* ---------- Navigasi mobile ---------- */
    var navToggle = document.getElementById('navToggle');
    var mainNav = document.getElementById('mainNav');
    if (navToggle && mainNav) {
        navToggle.addEventListener('click', function () {
            mainNav.classList.toggle('is-open');
        });
    }

    /* ---------- Flash auto-dismiss ---------- */
    document.querySelectorAll('.alert-dismissible').forEach(function (el) {
        setTimeout(function () {
            el.style.transition = 'opacity .5s';
            el.style.opacity = '0';
            setTimeout(function () { el.remove(); }, 500);
        }, 5000);
    });
    document.querySelectorAll('[data-dismiss-alert]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var alert = btn.closest('.alert');
            if (alert) alert.remove();
        });
    });

    /* ---------- Konfirmasi hapus / aksi berbahaya ---------- */
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (!window.confirm(form.getAttribute('data-confirm') || 'Yakin?')) {
                e.preventDefault();
            }
        });
    });

    /* ---------- Toggle lihat password ---------- */
    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.getAttribute('data-toggle-password'));
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.innerHTML = show
                ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>'
                : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
        });
    });

    /* ---------- Jam live pada hero ---------- */
    var clockTime = document.getElementById('clockTime');
    var clockDate = document.getElementById('clockDate');
    if (clockTime) {
        var pad = function (n) { return n < 10 ? '0' + n : '' + n; };
        var days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        var months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        var tick = function () {
            var d = new Date();
            clockTime.textContent = pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
            if (clockDate) {
                clockDate.textContent = days[d.getDay()] + ', ' + pad(d.getDate()) + ' ' +
                    months[d.getMonth()] + ' ' + d.getFullYear();
            }
        };
        tick();
        setInterval(tick, 1000);
    }

    /* ---------- Default Chart.js ---------- */
    if (window.Chart) {
        Chart.defaults.font.family = "'Inter', -apple-system, 'Segoe UI', sans-serif";
        Chart.defaults.color = '#8a92b2';
        Chart.defaults.borderColor = 'rgba(232, 235, 245, .8)';
    }
})();
