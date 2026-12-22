jQuery(document).ready(function($) {
    $('.tap-booking-status-select').on('change', function() {
        var select = $(this);
        var bookingId = select.data('booking-id');
        var status = select.val();
        if (!window.tapAdmin || !tapAdmin.nonce) return;

        $.ajax({
            url: tapAdmin.ajax_url || ajaxurl,
            type: 'POST',
            data: {
                action: 'tap_update_booking_status',
                booking_id: bookingId,
                status: status,
                _ajax_nonce: tapAdmin.nonce
            },
            success: function(res) {
                if (res.success) {
                    select.closest('tr').find('.tap-status-display')
                        .removeClass('tap-status-pending tap-status-confirmed tap-status-cancelled tap-status-completed')
                        .addClass('tap-status-' + status)
                        .text(status.charAt(0).toUpperCase() + status.slice(1));
                }
            }
        });
    });
});

// Generic admin behaviors (CSP hardening: replaces inline onclick/onchange).
jQuery(document).on('click', '[data-tap-confirm]', function (e) {
    var msg = jQuery(this).attr('data-tap-confirm');
    if (msg && !window.confirm(msg)) {
        e.preventDefault();
        e.stopImmediatePropagation();
        return false;
    }
});
jQuery(document).on('click', '[data-tap-select-all]', function () {
    this.select();
});
jQuery(document).on('click', '.tap-invoice-print', function (e) {
    e.preventDefault();
    window.print();
});
jQuery(document).on('click', '[data-tap-copy]', function (e) {
    e.preventDefault();
    var text = jQuery(this).attr('data-tap-copy') || '';
    var btn = this;
    var done = function () {
        var old = btn.textContent;
        btn.textContent = btn.getAttribute('data-tap-copied') || old;
        setTimeout(function () { btn.textContent = old; }, 1500);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(function () {});
    }
});
jQuery(document).on('change', '[data-tap-nav-select]', function () {
    var url = jQuery(this).val();
    if (url) { window.location.href = url; }
});

// Settings: tab switching (moved from an inline script in the settings page).
(function () {
    var links = document.querySelectorAll('.tap-settings-tab-link');
    var contents = document.querySelectorAll('.tap-settings-tab-content');
    if (!links.length || !contents.length) return;
    var STORE_KEY = 'tap-settings-tab';
    function show(tab, remember) {
        if (!document.querySelector('.tap-settings-tab-content[data-tab="' + tab + '"]')) return;
        contents.forEach(function (c) { c.style.display = (c.getAttribute('data-tab') === tab) ? '' : 'none'; });
        links.forEach(function (l) { l.classList.toggle('is-active', l.getAttribute('data-tab') === tab); });
        if (remember) {
            try { sessionStorage.setItem(STORE_KEY, tab); } catch (e) {}
            if (history.replaceState) { history.replaceState(null, '', '#tab-' + tab); }
        }
    }
    links.forEach(function (l) {
        l.addEventListener('click', function (e) { e.preventDefault(); show(l.getAttribute('data-tab'), true); });
    });
    var initial = location.hash ? location.hash.replace('#tab-', '') : '';
    if (!initial) {
        try { initial = sessionStorage.getItem(STORE_KEY) || ''; } catch (e) {}
    }
    if (initial) { show(initial, false); }
})();

// Settings: decimals typed with a comma (Spanish keyboards) and fee unit.
(function () {
    var scope = document.querySelector('.tap-settings-tab-content');
    if (!scope) return;

    // Number inputs that accept decimals become text + inputmode so "12,5"
    // is not silently rejected by the browser before submitting.
    document.querySelectorAll('.tap-settings-tab-content input[type="number"]').forEach(function (input) {
        var step = input.getAttribute('step') || '';
        if (step.indexOf('.') === -1) return;
        input.type = 'text';
        input.setAttribute('inputmode', 'decimal');
    });
    function normalize(input) {
        var v = String(input.value || '').replace(',', '.').replace(/[^0-9.\-]/g, '');
        if (v !== input.value) input.value = v;
    }
    document.addEventListener('blur', function (e) {
        if (e.target && e.target.matches && e.target.matches('.tap-settings-tab-content input[inputmode="decimal"]')) {
            normalize(e.target);
        }
    }, true);
    document.querySelectorAll('.tap-settings-tab-content form').forEach(function (form) {
        form.addEventListener('submit', function () {
            form.querySelectorAll('input[inputmode="decimal"]').forEach(normalize);
        });
    });

    // Booking fee unit follows the selected fee type.
    var feeType = document.getElementById('tap_booking_fee_type');
    var feeUnit = document.getElementById('tap-fee-unit');
    if (feeType && feeUnit) {
        var currency = feeUnit.textContent;
        var syncFee = function () {
            feeUnit.textContent = feeType.value === 'percent' ? '%' : (feeType.value === 'fixed' ? currency : '');
        };
        feeType.addEventListener('change', syncFee);
        syncFee();
    }
})();
