/**
 * Tour availability calendar:
 *  - month navigation without reloading the page (AJAX + history.replaceState)
 *  - day selection updates the booking widget date (delegated, so it keeps
 *    working after the month is re-rendered)
 */
(function () {
    'use strict';

    var wrap = document.querySelector('.tap-avcal-wrap[data-tour]');
    if (!wrap) return;

    var tourId = parseInt(wrap.getAttribute('data-tour'), 10) || 0;
    if (!tourId) return;

    var ajaxUrl = (window.tap_ajax && window.tap_ajax.ajax_url) || '/wp-admin/admin-ajax.php';
    var nonce = (window.tap_ajax && window.tap_ajax.nonce) || '';
    var grid = wrap.querySelector('.tap-avcal-grid');
    var label = wrap.querySelector('.tap-avcal-label');
    var prevBtn = wrap.querySelector('.tap-avcal-nav-btn[data-dir="-1"]');
    var nextBtn = wrap.querySelector('.tap-avcal-nav-btn[data-dir="1"]');
    var selected = '';
    var loading = false;

    function setLoading(on) {
        loading = !!on;
        wrap.classList.toggle('is-loading', loading);
        if (grid) grid.setAttribute('aria-busy', loading ? 'true' : 'false');
        wrap.querySelectorAll('.tap-avcal-nav-btn').forEach(function (b) {
            b.classList.toggle('is-loading', loading);
        });
    }

    function fetchMonth(month) {
        if (!month || loading) return;
        setLoading(true);
        var fd = new FormData();
        fd.append('action', 'tap_tour_calendar');
        fd.append('service_id', String(tourId));
        fd.append('month', month);
        fd.append('nonce', nonce);
        fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                if (!json || !json.success || !json.data) return;
                var d = json.data;
                if (label) label.textContent = d.label || '';
                if (grid) grid.innerHTML = d.html || '';
                if (prevBtn && d.prev) {
                    prevBtn.setAttribute('href', prevBtn.getAttribute('href').replace(/cal_month=[0-9-]+/, 'cal_month=' + d.prev));
                    prevBtn.setAttribute('data-month', d.prev);
                }
                if (nextBtn && d.next) {
                    nextBtn.setAttribute('href', nextBtn.getAttribute('href').replace(/cal_month=[0-9-]+/, 'cal_month=' + d.next));
                    nextBtn.setAttribute('data-month', d.next);
                }
                wrap.setAttribute('data-month', d.month || month);
                if (selected && grid) {
                    var sel = grid.querySelector('.tap-avcal-day[data-date="' + selected + '"]');
                    if (sel) sel.classList.add('is-selected');
                }
                try {
                    var u = new URL(window.location.href);
                    u.searchParams.set('cal_month', d.month || month);
                    window.history.replaceState(null, '', u.toString());
                } catch (e) { /* ignore */ }
            })
            .catch(function () { /* keep the current month on failure */ })
            .then(function () { setLoading(false); });
    }

    function selectDay(day) {
        var date = day.getAttribute('data-date');
        if (!date) return;
        var sel = document.getElementById('bw-tour-date');
        if (sel && sel.tagName === 'SELECT') {
            var exists = Array.prototype.some.call(sel.options, function (o) { return o.value === date; });
            if (!exists) return;
        }
        selected = date;
        wrap.querySelectorAll('.tap-avcal-day.is-selected').forEach(function (d) {
            d.classList.remove('is-selected');
        });
        day.classList.add('is-selected');
        if (sel) {
            sel.value = date;
            sel.dispatchEvent(new Event('change', { bubbles: true }));
            var widget = document.getElementById('tap-booking-widget');
            if (widget) widget.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    wrap.addEventListener('click', function (e) {
        var nav = e.target.closest('.tap-avcal-nav-btn');
        if (nav && wrap.contains(nav)) {
            e.preventDefault();
            fetchMonth(nav.getAttribute('data-month') || '');
            return;
        }
        var day = e.target.closest('.tap-avcal-day');
        if (day && !day.classList.contains('disabled') && !day.classList.contains('blocked')) {
            selectDay(day);
        }
    });

    wrap.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        var day = e.target.closest('.tap-avcal-day.available');
        if (day) {
            e.preventDefault();
            selectDay(day);
        }
    });
})();
