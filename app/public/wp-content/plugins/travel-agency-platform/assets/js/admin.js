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
    function show(tab) {
        contents.forEach(function (c) { c.style.display = (c.getAttribute('data-tab') === tab) ? '' : 'none'; });
        links.forEach(function (l) { l.classList.toggle('is-active', l.getAttribute('data-tab') === tab); });
    }
    links.forEach(function (l) {
        l.addEventListener('click', function (e) { e.preventDefault(); show(l.getAttribute('data-tab')); });
    });
    if (location.hash) { show(location.hash.replace('#tab-', '')); }
})();
