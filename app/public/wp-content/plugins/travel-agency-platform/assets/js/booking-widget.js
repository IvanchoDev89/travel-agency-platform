/**
 * Mobile booking modal for tour / accommodation / service detail pages.
 * On <=768px the inline booking form becomes a bottom-sheet opened from the
 * "Reservar" CTA; on desktop it stays as the inline sidebar widget.
 */
(function ($) {
    'use strict';

    var widget = document.getElementById('tap-booking-widget');
    if (!widget) { return; }
    var body = widget.querySelector('.tap-bw-body');
    if (!body) { return; }

    var backdrop = null;
    var lastFocus = null;
    var MOBILE_QUERY = '(max-width: 768px)';

    function isMobile() {
        return window.matchMedia ? window.matchMedia(MOBILE_QUERY).matches : window.innerWidth <= 768;
    }

    function focusables() {
        return Array.prototype.filter.call(
            body.querySelectorAll('a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'),
            function (el) { return el.offsetParent !== null; }
        );
    }

    function openModal() {
        if (!isMobile()) {
            widget.scrollIntoView({ behavior: 'smooth', block: 'start' });
            var desktopField = body.querySelector('select:not([disabled]), input:not([type="hidden"]):not([disabled]), textarea:not([disabled])');
            if (desktopField) { desktopField.focus(); }
            return;
        }
        lastFocus = document.activeElement;
        widget.classList.add('is-open');
        document.body.classList.add('tap-bw-modal-open');
        widget.querySelectorAll('.tap-bw-toggle-btn').forEach(function (t) {
            t.setAttribute('aria-expanded', 'true');
        });
        if (!backdrop) {
            backdrop = document.createElement('div');
            backdrop.className = 'tap-bw-backdrop';
            backdrop.setAttribute('aria-hidden', 'true');
            backdrop.addEventListener('click', closeModal);
            document.body.appendChild(backdrop);
        }
        body.setAttribute('role', 'dialog');
        body.setAttribute('aria-modal', 'true');
        var title = body.querySelector('.tap-bw-modal-title');
        if (title) {
            if (!title.id) { title.id = 'tap-bw-modal-title'; }
            body.setAttribute('aria-labelledby', title.id);
        }
        setTimeout(function () {
            var first = body.querySelector('select:not([disabled]), input:not([type="hidden"]):not([disabled]), textarea:not([disabled]), button:not([disabled])');
            if (first) { first.focus({ preventScroll: true }); }
        }, 80);
    }

    function closeModal() {
        if (!widget.classList.contains('is-open')) { return; }
        widget.classList.remove('is-open');
        document.body.classList.remove('tap-bw-modal-open');
        widget.querySelectorAll('.tap-bw-toggle-btn').forEach(function (t) {
            t.setAttribute('aria-expanded', 'false');
        });
        body.removeAttribute('role');
        body.removeAttribute('aria-modal');
        body.removeAttribute('aria-labelledby');
        if (backdrop && backdrop.parentNode) { backdrop.parentNode.removeChild(backdrop); }
        backdrop = null;
        if (lastFocus && typeof lastFocus.focus === 'function') { lastFocus.focus(); }
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('#tap-bw-mobile-cta, [data-tap-booking-open]')) {
            e.preventDefault();
            openModal();
            return;
        }
        if (e.target.closest('[data-tap-bw-close]')) {
            e.preventDefault();
            closeModal();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (!widget.classList.contains('is-open')) { return; }
        if (e.key === 'Escape') {
            e.preventDefault();
            closeModal();
            return;
        }
        if (e.key === 'Tab') {
            var items = focusables();
            if (!items.length) { return; }
            var first = items[0];
            var last = items[items.length - 1];
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        }
    });

    /* ---- Accommodation: room picker inside the modal ---- */
    var roomPicker = document.getElementById('tap-bw-room-picker');
    var roomMsg = document.getElementById('tap-bw-room-availability-msg');
    var serviceInput = body.querySelector('input[name="service_id"]');
    var isAccommodation = !!body.querySelector('input[name="service_type"][value="tap_accommodation"]');
    var accommodationId = isAccommodation && serviceInput ? parseInt(serviceInput.value, 10) || 0 : 0;
    var roomRefreshTimer = null;

    function formatMoney(amount) {
        var sym = (window.tap_ajax && window.tap_ajax.currency_symbol) ? window.tap_ajax.currency_symbol : '$';
        var dec = (window.tap_ajax && window.tap_ajax.currency_decimals !== undefined) ? parseInt(window.tap_ajax.currency_decimals, 10) : 2;
        var value = Number(amount || 0);
        return sym + ' ' + value.toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec });
    }

    function selectedRoomInput() {
        return roomPicker ? roomPicker.querySelector('.tap-bw-room-option input[type="radio"]:checked') : null;
    }

    function updateRoomOptionSelection() {
        if (!roomPicker) { return; }
        roomPicker.querySelectorAll('.tap-bw-room-option').forEach(function (opt) {
            var input = opt.querySelector('input[type="radio"]');
            opt.classList.toggle('is-selected', !!(input && input.checked));
        });
    }

    function selectRoomOption(roomId) {
        if (!roomPicker) { return false; }
        var input = roomPicker.querySelector('.tap-bw-room-option input[type="radio"][value="' + parseInt(roomId, 10) + '"]');
        if (!input || input.disabled) { return false; }
        input.checked = true;
        updateRoomOptionSelection();
        if (typeof window.tapAccSelectRoom === 'function') {
            window.tapAccSelectRoom(parseInt(roomId, 10) || 0);
        } else {
            var hidden = document.getElementById('bw-room-id');
            if (hidden) { hidden.value = String(parseInt(roomId, 10) || 0); }
        }
        return true;
    }

    function refreshModalRooms() {
        if (!roomPicker || !accommodationId || !window.tap_ajax) { return; }
        var checkIn = (document.getElementById('bw-check-in') || {}).value || '';
        var checkOut = (document.getElementById('bw-check-out') || {}).value || '';
        var adults = (document.getElementById('bw-adults') || {}).value || 1;
        $.post(window.tap_ajax.ajax_url, {
            action: 'tap_get_rooms',
            accommodation_id: accommodationId,
            check_in: checkIn,
            check_out: checkOut,
            adults: adults,
            nonce: window.tap_ajax.nonce
        }).done(function (res) {
            if (!res || !res.success || !res.data || !res.data.rooms) { return; }
            var byId = {};
            res.data.rooms.forEach(function (room) { byId[parseInt(room.id, 10)] = room; });
            var anyAvailable = false;
            var currentInput = selectedRoomInput();
            var currentId = currentInput ? (parseInt(currentInput.value, 10) || 0) : 0;
            var currentAvailable = false;

            roomPicker.querySelectorAll('.tap-bw-room-option').forEach(function (opt) {
                var rid = parseInt(opt.getAttribute('data-room-id'), 10) || 0;
                var input = opt.querySelector('input[type="radio"]');
                var room = byId[rid];
                var available = !!room && room.available !== false && room.available !== 0 && room.available !== '0';
                if (available) { anyAvailable = true; }
                if (rid === currentId && available) { currentAvailable = true; }
                opt.classList.toggle('is-unavailable', !available);
                if (input) {
                    input.disabled = !available;
                    if (!available && input.checked) { input.checked = false; }
                }
                var badge = opt.querySelector('.tap-bw-room-option-badge');
                if (badge) {
                    badge.hidden = available;
                    badge.textContent = available ? '' : ((window.tapI18n && window.tapI18n.roomUnavailable) || 'No disponible');
                }
                var priceEl = opt.querySelector('.tap-bw-room-price-value');
                var noteEl = opt.querySelector('.tap-bw-room-price-note');
                if (room && priceEl) {
                    if ((room.nights || 0) > 0 && (room.total || 0) > 0) {
                        priceEl.textContent = formatMoney(room.total);
                        if (noteEl) {
                            noteEl.textContent = ((window.tapI18n && window.tapI18n.totalForNights) || 'Total (%d noches)').replace('%d', room.nights);
                        }
                    } else {
                        priceEl.textContent = formatMoney(room.price || 0);
                        if (noteEl) { noteEl.textContent = (window.tapI18n && window.tapI18n.perNight) || '/ noche'; }
                    }
                }
                // Keep the inline page room list in sync with the dates picked in the modal.
                var pageCard = document.querySelector('.tap-room-card[data-room-id="' + rid + '"]');
                if (pageCard) {
                    pageCard.classList.toggle('tap-room-unavailable', !available);
                    var pageBtn = pageCard.querySelector('.tap-select-room');
                    if (pageBtn) { pageBtn.disabled = !available; }
                }
            });
            updateRoomOptionSelection();

            if (!anyAvailable) {
                var hiddenId = document.getElementById('bw-room-id');
                if (hiddenId) { hiddenId.value = ''; }
                var totalBox = document.getElementById('bw-total');
                if (totalBox) { totalBox.style.display = 'none'; }
                var submit = document.getElementById('bw-submit');
                if (submit) { submit.disabled = true; }
            } else if (!currentAvailable) {
                var firstAvailable = roomPicker.querySelector('.tap-bw-room-option:not(.is-unavailable) input[type="radio"]');
                if (firstAvailable) {
                    selectRoomOption(parseInt(firstAvailable.value, 10) || 0);
                }
            } else if (currentId > 0 && typeof window.tapAccSelectRoom === 'function') {
                window.tapAccSelectRoom(currentId);
            }

            if (roomMsg) {
                roomMsg.textContent = anyAvailable ? '' : ((window.tapI18n && window.tapI18n.noRoomsForDates) || 'No hay habitaciones disponibles para estas fechas.');
            }
        });
    }

    if (roomPicker) {
        document.addEventListener('change', function (e) {
            var input = e.target.closest('.tap-bw-room-option input[type="radio"]');
            if (!input) { return; }
            selectRoomOption(parseInt(input.value, 10) || 0);
        });

        $(document).on('change', '#bw-check-in, #bw-check-out, #bw-adults, #bw-children', function () {
            clearTimeout(roomRefreshTimer);
            roomRefreshTimer = setTimeout(refreshModalRooms, 380);
        });

        // Tapping "Select" on a page room card also opens the modal with that room chosen.
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.tap-select-room');
            if (!btn || btn.disabled || !isMobile()) { return; }
            var rid = parseInt(btn.getAttribute('data-room-id'), 10) || 0;
            var input = roomPicker.querySelector('.tap-bw-room-option input[type="radio"][value="' + rid + '"]');
            if (!input || input.disabled) { return; }
            input.checked = true;
            updateRoomOptionSelection();
            setTimeout(openModal, 0);
        });

        $(function () {
            if (!isMobile()) { return; }
            var initial = roomPicker.querySelector('.tap-bw-room-option input[type="radio"]:checked:not(:disabled)');
            if (initial) {
                var rid = parseInt(initial.value, 10) || 0;
                updateRoomOptionSelection();
                if (typeof window.tapAccSelectRoom === 'function') {
                    window.tapAccSelectRoom(rid);
                }
            }
        });
    }

    var toggle = document.getElementById('tap-bw-toggle');
    if (toggle) {
        toggle.addEventListener('click', function (e) {
            e.preventDefault();
            if (widget.classList.contains('is-open')) { closeModal(); } else { openModal(); }
        });
        toggle.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                toggle.click();
            }
        });
    }

    window.addEventListener('resize', function () {
        if (!isMobile() && widget.classList.contains('is-open')) { closeModal(); }
    });
})(jQuery);
