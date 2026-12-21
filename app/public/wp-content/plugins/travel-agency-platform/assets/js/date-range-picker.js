/* Date range picker for the accommodation quick search.
   Progressive enhancement: the native <input type="date"> pair keeps working
   without JS; this script adds a calendar popover that writes into them. */
(function () {
    'use strict';

    var root = document.getElementById('tap-listing-dates');
    if (!root) return;

    var checkin = root.querySelector('input[name="check_in"]');
    var checkout = root.querySelector('input[name="check_out"]');
    var btn = root.querySelector('.tap-listing-qs-dates-btn');
    var summary = root.querySelector('.tap-listing-qs-dates-summary');
    var pop = root.querySelector('.tap-datepicker');
    if (!checkin || !checkout || !btn || !summary || !pop) return;

    var i18n = window.tapI18n || {};
    var locale = document.documentElement.lang || 'es-ES';
    var isOpen = false;
    var selStart = parseISO(checkin.value);
    var selEnd = parseISO(checkout.value);
    var hover = null;
    var view = firstOfMonth(selStart || new Date());
    var backdrop = null;
    var weekdaysCache = weekdays();

    root.classList.add('is-enhanced');

    function pad(n) { return n < 10 ? '0' + n : String(n); }
    function parseISO(v) {
        if (!v) return null;
        var p = String(v).split('-');
        if (p.length !== 3) return null;
        return new Date(+p[0], +p[1] - 1, +p[2]);
    }
    function fmtISO(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function startOfDay(d) { return new Date(d.getFullYear(), d.getMonth(), d.getDate()); }
    function firstOfMonth(d) { return new Date(d.getFullYear(), d.getMonth(), 1); }
    function addMonths(d, n) { return new Date(d.getFullYear(), d.getMonth() + n, 1); }
    function addDays(d, n) { return new Date(d.getFullYear(), d.getMonth(), d.getDate() + n); }
    function sameDay(a, b) { return !!(a && b && a.getTime() === b.getTime()); }
    function today() { return startOfDay(new Date()); }
    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function fmtShort(d) {
        try { return d.toLocaleDateString(locale, { day: 'numeric', month: 'short' }); } catch (e) { return fmtISO(d); }
    }
    function fmtLong(d) {
        try { return d.toLocaleDateString(locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }); } catch (e) { return fmtISO(d); }
    }
    function monthTitle(d) {
        var t;
        try { t = d.toLocaleDateString(locale, { month: 'long', year: 'numeric' }); } catch (e) { t = ''; }
        return t ? t.charAt(0).toUpperCase() + t.slice(1) : '';
    }
    function weekdays() {
        var out = [];
        var base = new Date(2024, 0, 1); // Monday
        for (var i = 0; i < 7; i++) {
            var d = new Date(base.getFullYear(), base.getMonth(), base.getDate() + i);
            var n;
            try { n = d.toLocaleDateString(locale, { weekday: 'narrow' }); } catch (e) { n = ''; }
            out.push((n || '?').toUpperCase());
        }
        return out;
    }
    function nights() {
        if (!selStart || !selEnd) return 0;
        return Math.round((selEnd - selStart) / 86400000);
    }
    function isMobile() { return window.matchMedia('(max-width: 640px)').matches; }

    function updateSummary() {
        var text;
        if (selStart && selEnd) {
            var n = nights();
            text = fmtShort(selStart) + ' – ' + fmtShort(selEnd) + ' · ' + n + ' '
                + (n === 1 ? (i18n.dpNight || '') : (i18n.dpNights || ''));
        } else if (selStart) {
            text = fmtShort(selStart) + ' – ' + (i18n.dpCheckout || '');
        } else {
            text = (i18n.dpCheckin || '') + ' – ' + (i18n.dpCheckout || '');
        }
        summary.textContent = text;
    }

    function syncInputs() {
        checkin.value = selStart ? fmtISO(selStart) : '';
        checkout.value = selEnd ? fmtISO(selEnd) : '';
        var t = today();
        checkin.min = fmtISO(t);
        checkout.min = fmtISO(selStart ? addDays(selStart, 1) : addDays(t, 1));
        updateSummary();
    }

    function statusHTML() {
        var inVal = selStart ? esc(fmtShort(selStart)) : '<span class="tap-dp-status-empty">—</span>';
        var outVal = selEnd ? esc(fmtShort(selEnd)) : '<span class="tap-dp-status-empty">' + esc(i18n.dpSelectCheckout || '') + '</span>';
        if (!selStart) {
            outVal = '<span class="tap-dp-status-empty">—</span>';
        }
        var nightsHtml = '';
        if (selStart && selEnd) {
            var n = nights();
            nightsHtml = '<span class="tap-dp-nights">' + n + ' ' + esc(n === 1 ? (i18n.dpNight || '') : (i18n.dpNights || '')) + '</span>';
        }
        return '<div class="tap-dp-status-fields">'
            + '<span class="tap-dp-status-field"><small>' + esc(i18n.dpCheckin || '') + '</small><strong>' + inVal + '</strong></span>'
            + '<span class="tap-dp-status-arrow" aria-hidden="true">→</span>'
            + '<span class="tap-dp-status-field"><small>' + esc(i18n.dpCheckout || '') + '</small><strong>' + outVal + '</strong></span>'
            + '</div>' + nightsHtml;
    }

    function monthHTML(monthDate) {
        var y = monthDate.getFullYear();
        var m = monthDate.getMonth();
        var offset = (new Date(y, m, 1).getDay() + 6) % 7; // Monday first
        var days = new Date(y, m + 1, 0).getDate();
        var now = today();
        var html = '<div class="tap-dp-month">';
        html += '<div class="tap-dp-month-title">' + esc(monthTitle(monthDate)) + '</div>';
        html += '<div class="tap-dp-weekdays" aria-hidden="true">';
        weekdaysCache.forEach(function (w) { html += '<span>' + esc(w) + '</span>'; });
        html += '</div><div class="tap-dp-grid">';
        for (var b = 0; b < offset; b++) html += '<span class="tap-dp-blank"></span>';
        for (var d = 1; d <= days; d++) {
            var date = new Date(y, m, d);
            var isPast = date < now;
            var cls = ['tap-dp-day'];
            if (isPast) cls.push('is-past');
            if (sameDay(date, now)) cls.push('is-today');
            if (sameDay(date, selStart)) cls.push('is-start');
            if (sameDay(date, selEnd)) cls.push('is-end');
            if (selStart && selEnd && date > selStart && date < selEnd) cls.push('is-in-range');
            if (selStart && !selEnd && hover && date > selStart && date <= hover) cls.push('is-hover-range');
            var pressed = sameDay(date, selStart) || sameDay(date, selEnd) ? 'true' : 'false';
            html += '<button type="button" class="' + cls.join(' ') + '" data-date="' + fmtISO(date) + '"'
                + ' aria-label="' + esc(fmtLong(date)) + '" aria-pressed="' + pressed + '"'
                + (isPast ? ' disabled' : '') + '>' + d + '</button>';
        }
        html += '</div></div>';
        return html;
    }

    function render() {
        var prevDisabled = view <= firstOfMonth(today());
        var html = '<div class="tap-dp-top">';
        html += '<button type="button" class="tap-dp-nav" data-dp-nav="-1" aria-label="'
            + esc(i18n.dpPrev || '') + '"' + (prevDisabled ? ' disabled' : '') + '>&lsaquo;</button>';
        html += '<div class="tap-dp-months">' + monthHTML(view) + monthHTML(addMonths(view, 1)) + '</div>';
        html += '<button type="button" class="tap-dp-nav" data-dp-nav="1" aria-label="'
            + esc(i18n.dpNext || '') + '">&rsaquo;</button>';
        html += '</div>';
        html += '<div class="tap-dp-footer">';
        html += '<div class="tap-dp-status">' + statusHTML() + '</div>';
        html += '<button type="button" class="tap-dp-clear">' + esc(i18n.dpClear || '') + '</button>';
        html += '</div>';
        pop.innerHTML = html;
        pop.classList.toggle('is-range', !!(selStart && !selEnd && hover));
    }

    function position() {
        if (!isOpen) return;
        if (isMobile()) {
            pop.style.top = '';
            pop.style.left = '';
            pop.style.width = '';
            return;
        }
        var r = btn.getBoundingClientRect();
        var w = Math.min(660, window.innerWidth - 24);
        pop.style.width = w + 'px';
        pop.style.left = Math.min(Math.max(12, r.left - 8), window.innerWidth - w - 12) + 'px';
        var h = pop.offsetHeight;
        var top = r.bottom + 10;
        if (top + h > window.innerHeight - 12) top = Math.max(12, r.top - h - 10);
        pop.style.top = top + 'px';
    }

    function onKey(e) {
        if (e.key === 'Escape') {
            e.preventDefault();
            close();
        }
    }

    function open() {
        if (isOpen) return;
        isOpen = true;
        pop.hidden = false;
        btn.setAttribute('aria-expanded', 'true');
        root.classList.add('is-open');
        render();
        position();
        if (isMobile()) {
            backdrop = document.createElement('div');
            backdrop.className = 'tap-dp-backdrop';
            document.body.appendChild(backdrop);
            document.body.classList.add('tap-dp-lock');
            backdrop.addEventListener('click', close);
        }
        document.addEventListener('keydown', onKey);
        window.addEventListener('resize', position);
        window.addEventListener('scroll', position, true);
        var focusDay = pop.querySelector('.tap-dp-day.is-start')
            || pop.querySelector('.tap-dp-day.is-today:not(:disabled)')
            || pop.querySelector('.tap-dp-day:not(:disabled)');
        if (focusDay) focusDay.focus({ preventScroll: true });
    }

    function close() {
        if (!isOpen) return;
        isOpen = false;
        pop.hidden = true;
        btn.setAttribute('aria-expanded', 'false');
        root.classList.remove('is-open');
        if (backdrop && backdrop.parentNode) backdrop.parentNode.removeChild(backdrop);
        backdrop = null;
        document.body.classList.remove('tap-dp-lock');
        document.removeEventListener('keydown', onKey);
        window.removeEventListener('resize', position);
        window.removeEventListener('scroll', position, true);
        btn.focus({ preventScroll: true });
    }

    btn.addEventListener('click', function () {
        if (isOpen) { close(); } else { open(); }
    });

    pop.addEventListener('click', function (e) {
        var nav = e.target.closest('[data-dp-nav]');
        if (nav) {
            var dir = +nav.getAttribute('data-dp-nav');
            var next = addMonths(view, dir);
            if (next < firstOfMonth(today())) return;
            view = next;
            render();
            var again = pop.querySelector('[data-dp-nav="' + dir + '"]');
            if (again && !again.disabled) again.focus();
            return;
        }
        if (e.target.closest('.tap-dp-clear')) {
            selStart = selEnd = hover = null;
            syncInputs();
            render();
            return;
        }
        var dayBtn = e.target.closest('.tap-dp-day');
        if (!dayBtn || dayBtn.disabled) return;
        var d = parseISO(dayBtn.getAttribute('data-date'));
        if (!d) return;
        if (!selStart || selEnd || d < selStart || sameDay(d, selStart)) {
            selStart = d;
            selEnd = null;
            hover = null;
        } else {
            selEnd = d;
        }
        syncInputs();
        render();
        if (selEnd) {
            close();
        } else {
            var startEl = pop.querySelector('.tap-dp-day.is-start');
            if (startEl) startEl.focus({ preventScroll: true });
        }
    });

    /* Arrow keys / PageUp / PageDown move through the calendar. */
    function focusDay(target) {
        var selector = '[data-date="' + fmtISO(target) + '"]';
        var el = pop.querySelector(selector);
        if (!el) {
            view = firstOfMonth(target);
            render();
            el = pop.querySelector(selector);
        }
        if (el && !el.disabled) el.focus({ preventScroll: true });
    }

    pop.addEventListener('keydown', function (e) {
        var day = e.target.closest('.tap-dp-day');
        if (!day) return;
        var base = parseISO(day.getAttribute('data-date'));
        if (!base) return;
        var target = null;
        if (e.key === 'ArrowLeft') target = addDays(base, -1);
        else if (e.key === 'ArrowRight') target = addDays(base, 1);
        else if (e.key === 'ArrowUp') target = addDays(base, -7);
        else if (e.key === 'ArrowDown') target = addDays(base, 7);
        else if (e.key === 'PageUp' || e.key === 'PageDown') {
            target = new Date(base.getFullYear(), base.getMonth() + (e.key === 'PageDown' ? 1 : -1), base.getDate());
        }
        if (!target) return;
        e.preventDefault();
        if (target < today()) target = today();
        focusDay(target);
    });

    pop.addEventListener('mouseover', function (e) {
        if (!selStart || selEnd) return;
        var dayBtn = e.target.closest('.tap-dp-day');
        if (!dayBtn || dayBtn.disabled) return;
        var d = parseISO(dayBtn.getAttribute('data-date'));
        if (!d || sameDay(d, hover)) return;
        hover = d;
        Array.prototype.forEach.call(pop.querySelectorAll('.tap-dp-day'), function (el) {
            var dd = parseISO(el.getAttribute('data-date'));
            el.classList.toggle('is-hover-range', !!(dd && dd > selStart && dd <= hover));
        });
        pop.classList.toggle('is-range', !!(selStart && !selEnd && hover));
    });

    pop.addEventListener('mouseleave', function () {
        if (!hover) return;
        hover = null;
        pop.classList.remove('is-range');
        Array.prototype.forEach.call(pop.querySelectorAll('.tap-dp-day.is-hover-range'), function (el) {
            el.classList.remove('is-hover-range');
        });
    });

    document.addEventListener('click', function (e) {
        if (!isOpen) return;
        // The calendar re-renders on click, so e.target may already be detached
        // from the DOM (root.contains() would then be false and wrongly close
        // the popover). composedPath() reflects the path at dispatch time.
        var path = typeof e.composedPath === 'function' ? e.composedPath() : [];
        if (path.indexOf(pop) !== -1 || path.indexOf(btn) !== -1 || root.contains(e.target)) return;
        close();
    });

    updateSummary();
})();
