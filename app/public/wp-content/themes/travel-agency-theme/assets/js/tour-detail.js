/**
 * Tour detail page (single-tap_tour.php): lazy Leaflet map, tour date/slot
 * sync, live quote + booking submit and the mobile booking CTA.
 * Config comes from <script type="application/json" id="tap-tour-config">.
 */
(function () {
    'use strict';

    var configEl = document.getElementById('tap-tour-config');
    var cfg = {};
    try { cfg = JSON.parse(configEl ? configEl.textContent : '{}') || {}; } catch (e) { cfg = {}; }
    var i18n = cfg.i18n || {};

    function tapUuid() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        return 'tap-' + Date.now().toString(16) + '-' + Math.random().toString(16).slice(2);
    }

    /* ---- 1) Lazy Leaflet map (only loads when "Punto de encuentro" is visible) ---- */
    (function () {
        var placeholder = document.getElementById('tap-tour-map-placeholder');
        var mapEl = document.getElementById('tap-tour-map');
        if (!placeholder || !mapEl) return;
        var loaded = false;
        var queue = null;

        function loadLeaflet(cb) {
            if (window.L) { cb(); return; }
            if (queue) { queue.push(cb); return; }
            queue = [cb];
            var base = cfg.pluginUrl || '';
            var link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = base + 'assets/leaflet/leaflet.css';
            document.head.appendChild(link);
            var script = document.createElement('script');
            script.src = base + 'assets/leaflet/leaflet.js';
            script.onload = function () {
                var pending = queue || [];
                queue = null;
                pending.forEach(function (fn) { try { fn(); } catch (e) {} });
            };
            script.onerror = function () { queue = null; loaded = false; };
            document.body.appendChild(script);
        }

        function initMap() {
            placeholder.style.display = 'none';
            mapEl.style.display = 'block';
            var lat = parseFloat(placeholder.dataset.lat);
            var lng = parseFloat(placeholder.dataset.lng);
            var popup = placeholder.dataset.popup;
            var map = L.map('tap-tour-map').setView([lat, lng], 14);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap' }).addTo(map);
            L.marker([lat, lng]).addTo(map).bindPopup(popup);
        }

        function loadMap() {
            if (loaded) return;
            loaded = true;
            loadLeaflet(initMap);
        }

        placeholder.addEventListener('click', loadMap);
        if ('IntersectionObserver' in window) {
            var obs = new IntersectionObserver(function (entries) {
                entries.forEach(function (e) {
                    if (e.isIntersecting) { loadMap(); obs.disconnect(); }
                });
            }, { rootMargin: '200px' });
            obs.observe(placeholder);
        }
    })();

    /* ---- 2) Tour date -> slot select -> booking hidden fields ---- */
    (function () {
            document.addEventListener('DOMContentLoaded', function() {
            (function(){
                var hasSlots = !!cfg.hasSlots;
                var slotsData = cfg.slotsData || {};
                var dateSel = document.getElementById('bw-tour-date');
                var slotSel = document.getElementById('bw-tour-slot');
                var slotId = document.getElementById('bw-slot-id');
                var checkIn = document.getElementById('bw-check-in');
                var checkOut = document.getElementById('bw-check-out');
                if (!dateSel) return;

                function syncDate(d) {
                    if (slotId) slotId.value = '';
                    if (checkIn) checkIn.value = d;
                    if (checkOut) checkOut.value = d;
                    // The shared pricing/validation handler listens on check-in.
                    if (checkIn) checkIn.dispatchEvent(new Event('change', { bubbles: true }));
                }

                function requiredSeats() {
                    var a = document.getElementById('bw-adults');
                    var c = document.getElementById('bw-children');
                    return Math.max(1, parseInt(a ? a.value : 1, 10) || 1)
                        + Math.max(0, parseInt(c ? c.value : 0, 10) || 0);
                }

                // Disable departures that cannot seat the whole party instead of
                // letting the traveller hit a server error after submitting.
                function refreshSlotAvailability() {
                    if (!hasSlots || !slotSel) return;
                    var seats = requiredSeats();
                    var anyBookable = false;
                    var hasSlotOptions = false;
                    Array.prototype.forEach.call(slotSel.options, function(opt){
                        if (!opt.value) return;
                        hasSlotOptions = true;
                        var avail = Number(opt.dataset.avail || 0);
                        opt.disabled = avail < seats;
                        if (!opt.disabled) anyBookable = true;
                    });
                    if (slotSel.value && slotSel.options[slotSel.selectedIndex] && slotSel.options[slotSel.selectedIndex].disabled) {
                        slotSel.value = '';
                        if (slotId) slotId.value = '';
                    }
                    if (hasSlotOptions && slotSel.options[0]) {
                        slotSel.options[0].textContent = anyBookable
                            ? i18n.selectSlot
                            : i18n.noSlotsForPeople.replace('%d', seats);
                    }
                }

                dateSel.addEventListener('change', function(){
                    var d = dateSel.value;
                    if (!hasSlots || !slotSel) {
                        syncDate(d);
                        return;
                    }
                    slotSel.innerHTML = '<option value="">' + i18n.selectSlot + '</option>';
                    slotSel.disabled = true;
                    if (slotsData[d] && slotsData[d].length > 0) {
                        slotsData[d].forEach(function(sl){
                            var opt = document.createElement('option');
                            opt.value = sl.id;
                            var time = sl.time_slot ? sl.time_slot.substring(0,5) : '';
                            var cap = Number(sl.effective_capacity || sl.capacity || 0);
                            var avail = cap > 0 ? Math.max(0, cap - (sl.booked || 0)) : '∞';
                            var label = (time || i18n.allDay) + (sl.label ? ' · ' + sl.label : '') + ' — ' + avail + ' ' + (avail === 1 ? i18n.seat1 : i18n.seats);
                            opt.textContent = label;
                            opt.disabled = !!sl.is_blocked || (cap > 0 && (sl.booked || 0) >= cap);
                            opt.dataset.price = sl.price || 0;
                            opt.dataset.avail = avail;
                            slotSel.appendChild(opt);
                        });
                        // Mostrar mensaje si no hay disponibilidad de slots (agregar opción al final)
                        var availableSlots = slotsData[d].filter(function(sl) { return !sl.is_blocked && (sl.effective_capacity || sl.capacity || 0) > (sl.booked || 0); }).length;
                        if (availableSlots === 0) {
                            var dispOpt = document.createElement('option');
                            dispOpt.value = '';
                            dispOpt.disabled = true;
                            dispOpt.className = 'disabled-option';
                            dispOpt.textContent = i18n.noAvailabilityDate;
                            slotSel.appendChild(dispOpt);
                        }
                    } else {
                        // No hay datos de slots configurados para esta fecha (tour legacy)
                        var dispOpt = document.createElement('option');
                        dispOpt.value = '';
                        dispOpt.disabled = true;
                        dispOpt.className = 'disabled-option';
                        dispOpt.textContent = i18n.noSlotsDate;
                        slotSel.appendChild(dispOpt);
                    }
                    slotSel.disabled = false;
                    refreshSlotAvailability();
                    syncDate(d);
                });

                if (slotSel) {
                    slotSel.addEventListener('change', function(){
                        if (slotId) slotId.value = slotSel.value;
                        if (checkIn) {
                            checkIn.value = dateSel.value;
                            checkIn.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                        if (checkOut) checkOut.value = dateSel.value;
                    });
                }

                ['bw-adults', 'bw-children'].forEach(function(inputId){
                    var input = document.getElementById(inputId);
                    if (input) input.addEventListener('change', refreshSlotAvailability);
                });

                // The authoritative total comes from tap_calculate_booking_total
                // (fee, coupons, referral, extras and private upgrade included).
                // Keep this no-op so older listeners stay harmless.
                function updatePriceSummary() { return; }
                var adultsInput = document.getElementById('bw-adults');
                var childrenInput = document.getElementById('bw-children');
                if (adultsInput) adultsInput.addEventListener('change', updatePriceSummary);
                if (childrenInput) childrenInput.addEventListener('change', updatePriceSummary);
                if (adultsInput) adultsInput.addEventListener('input', updatePriceSummary);
                if (childrenInput) childrenInput.addEventListener('input', updatePriceSummary);
                document.querySelectorAll('#tap-booking-form input[name="extras[]"]').forEach(function(cb){
                    cb.addEventListener('change', updatePriceSummary);
                });
                var privateCb = document.getElementById('bw-private-upgrade');
                if (privateCb) privateCb.addEventListener('change', updatePriceSummary);

                // Prefill from "Volver a reservar": select the date, build the
                // departure options and pick the same slot when it still exists.
                var presetDate = cfg.prefillDate || '';
                var presetSlot = parseInt(cfg.prefillSlot || 0, 10);
                if (presetDate && dateSel.value === presetDate) {
                    dateSel.dispatchEvent(new Event('change'));
                    if (presetSlot && slotSel) {
                        slotSel.value = String(presetSlot);
                        if (slotSel.value) slotSel.dispatchEvent(new Event('change'));
                    }
                }
            })();
            });
    })();

    /* ---- 3) Live quote, validation and booking submit ---- */
    jQuery(document).ready(function($) {
      // Last authoritative quote: never book a $0 service with no published price.
      var tapLastTotal = null;
      var tapQuoteReady = false;
      var tapI18n = window.tapI18n || {};
      var tapSym = tap_ajax.currency_symbol + ' ';
      var tapDecimals = parseInt(tap_ajax.currency_decimals || '2', 10);
      var tapFull = false;
      var debounce = null;

      function showFormError(message) {
        var $msg = $('#bw-form-message');
        if (!$msg.length) return;
        $msg.removeClass('tap-success').addClass('tap-error').empty().append($('<p>').text(message));
        $msg[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        $msg.focus();
      }

      function checkFormReady() {
        var ready = true;
        var needsDate = !!cfg.needsDate;
        var tourHasSlots = !!cfg.hasSlots;
        if (needsDate && !$('#bw-check-in').val()) ready = false;
        if (needsDate && tourHasSlots && !$('#bw-slot-id').val()) ready = false;
        if (tapFull) ready = false;
        $('#bw-submit').prop('disabled', !ready);
      }

      function calculateTotal() {
        var checkIn = $('#bw-check-in').val() || '';
        var checkOut = $('#bw-check-out').val() || '';
        var slotId = $('#bw-slot-id').val() || 0;
        tapQuoteReady = false;
        $.post(tap_ajax.ajax_url, {
          action: 'tap_calculate_booking_total',
          nonce: tap_ajax.nonce,
          service_type: cfg.serviceType,
          service_id: cfg.serviceId,
          check_in: checkIn,
          check_out: checkOut,
          adults: parseInt($('#bw-adults').val() || '1', 10),
          children: parseInt($('#bw-children').val() || '0', 10),
          slot_id: slotId,
          private_upgrade: $('#bw-private-upgrade').is(':checked') ? 1 : 0,
          referral_code: $('input[name="referral_code"]').val() || '',
          coupon_code: $('#bw-coupon-code').val() || '',
          insurance_plan: $('input[name="insurance_plan"]:checked').val() || ''
        }).done(function(res) {
          if (res && res.success) {
            tapQuoteReady = true;
            tapLastTotal = Number(res.data.total || 0);
            $('#bw-total').show();
            var referralDiscount = Number(res.data.referral_discount || 0);
            if (referralDiscount > 0) {
              $('#bw-referral-amount').text('-' + tapSym + referralDiscount.toFixed(tapDecimals));
              $('#bw-referral').show();
            } else {
              $('#bw-referral').hide();
            }
            var couponDiscount = Number(res.data.coupon_discount || 0);
            if (couponDiscount > 0) {
              $('#bw-coupon-amount').text('-' + tapSym + couponDiscount.toFixed(tapDecimals));
              $('#bw-coupon').show();
              $('#bw-coupon-status').text(i18n.couponApplied).css('color', '#0f766e');
            } else if (res.data.coupon_code) {
              $('#bw-coupon').hide();
              $('#bw-coupon-status').text(i18n.couponInvalid).css('color', '#dc2626');
            } else {
              $('#bw-coupon').hide();
              $('#bw-coupon-status').text('').css('color', '');
            }
            $('#bw-total-amount').text(tapSym + res.data.total.toFixed(tapDecimals));
            tapFull = false;
            $('#bw-capacity').hide().empty();
            if (res.data.capacity) {
              var cap = res.data.capacity;
              if (cap.remaining > 0) {
                $('#bw-capacity').show().removeClass('tap-full').text((tapI18n.capacityAvailable || 'Cupos disponibles: %s de %s').replace('%s', cap.remaining).replace('%s', cap.capacity));
              } else {
                tapFull = true;
                $('#bw-capacity').show().addClass('tap-full').text((tapI18n.capacityFull || 'Cupo completo para esta fecha (%s/%s). Elige otra fecha.').replace('%s', cap.capacity).replace('%s', cap.capacity));
              }
            }
            checkFormReady();
          }
        });
      }

      $('#bw-check-in, #bw-check-out, #bw-adults, #bw-children').on('change', function() {
        checkFormReady();
        if (debounce) clearTimeout(debounce);
        debounce = setTimeout(calculateTotal, 300);
      });

      // Apply coupon (and re-quote in place) without reloading the page.
      $('#bw-apply-coupon').on('click', function() {
        calculateTotal();
        $('#bw-coupon-code').trigger('blur');
      });
      $('#bw-coupon-code').on('keydown', function(e) {
        if (e.key === 'Enter') {
          e.preventDefault();
          calculateTotal();
        }
      });

        $('input[name="insurance_plan"]').on('change', function(){ if (typeof calculateTotal === 'function') calculateTotal(); });
      $('#tap-booking-form').on('submit', function(e) {
        e.preventDefault();
        var $btn = $('#bw-submit');
        var $form = $('#tap-booking-form');
        if (tapFull) {
          showFormError(i18n.tourFull);
          return;
        }
        if (!$form.find('input[name="tap_privacy_consent"]').is(':checked')) {
          showFormError(i18n.consentRequired);
          return;
        }
        var slotId = $('#bw-slot-id').val();
        var tourHasSlots = !!cfg.hasSlots;
        if (tapQuoteReady && tapLastTotal <= 0) {
          showFormError(i18n.noPrice);
          return;
        }
        if (tourHasSlots && !slotId) {
          showFormError(i18n.selectDateSlot);
          return;
        }
        $('#bw-form-message').removeClass('tap-error tap-success').empty();
        $btn.prop('disabled', true).text('...');
        $.post(tap_ajax.ajax_url, {
          action: 'tap_booking_create',
          nonce: cfg.createNonce,
          idempotency_key: tapUuid(),
          service_type: cfg.serviceType,
          service_id: cfg.serviceId,
          slot_id: $('#bw-slot-id').val() || 0,
          check_in: $('#bw-check-in').val() || '',
          check_out: $('#bw-check-out').val() || '',
          adults: parseInt($('#bw-adults').val() || '1', 10),
          children: parseInt($('#bw-children').val() || '0', 10),
          guest_name: $('#bw-guest-name').val() || '',
          guest_email: $('#bw-guest-email').val() || '',
          guest_phone: $('#bw-guest-phone').val() || '',
          private_upgrade: $('#bw-private-upgrade').is(':checked') ? 1 : 0,
          coupon_code: $('#bw-coupon-code').val() || '',
          referral_code: $('input[name="referral_code"]').val() || '',
          extras: $form.find('input[name="extras[]"]:checked').map(function(){ return this.value; }).get(),
          tap_privacy_consent: $form.find('input[name="tap_privacy_consent"]').is(':checked') ? '1' : '',
          insurance_plan: $form.find('input[name="insurance_plan"]:checked').val() || ''
        }).done(function(res) {
          if (res && res.success && res.data.booking_code) {
            window.location.href = (res.data.redirect || (cfg.checkoutUrl + '?code=' + res.data.booking_code));
          } else {
            $btn.prop('disabled', false).text((cfg.isRequest ? i18n.requestBooking : i18n.bookNow));
            showFormError(res && res.data && res.data.message ? res.data.message : i18n.genericError);
          }
        }).fail(function() {
          $btn.prop('disabled', false).text((cfg.isRequest ? i18n.requestBooking : i18n.bookNow));
          showFormError(i18n.bookingFailed);
        });
      });
    });

    /* ---- 4) Mobile booking CTA + booking widget accordion ---- */
    (function () {
    (function(){
        var cta = document.getElementById('tap-bw-mobile-cta');
        var widget = document.getElementById('tap-booking-widget');
        if (cta && widget) {
            cta.addEventListener('click', function(){
                widget.classList.add('is-open');
                var toggle = widget.querySelector('.tap-bw-toggle-btn');
                if (toggle) toggle.setAttribute('aria-expanded', 'true');
                widget.scrollIntoView({behavior:'smooth', block:'start'});
                var first = widget.querySelector('select, input');
                if (first) first.focus();
            });
        }
        var toggle = document.getElementById('tap-bw-toggle');
        if (toggle && widget) {
            toggle.addEventListener('click', function(){
                var isOpen = widget.classList.toggle('is-open');
                toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            });
        }
    })();
    })();

    /* ---- 5) Hero gallery: thumbs, arrows, counter and lightbox ---- */
    (function () {
        var images = Array.isArray(cfg.gallery) ? cfg.gallery.filter(function (img) { return img && img.src; }) : [];
        var mainImg = document.getElementById('tap-tour-hero-img');
        var counter = document.getElementById('tap-tour-hero-counter');
        var thumbs = Array.prototype.slice.call(document.querySelectorAll('[data-tap-gallery-index]'));
        var navBtns = Array.prototype.slice.call(document.querySelectorAll('.tap-tour-hero-nav-btn'));
        var zoomBtn = document.querySelector('.tap-tour-hero-zoom');
        var moreBtn = document.querySelector('[data-tap-gallery-more]');
        if (!images.length || !mainImg) return;

        var current = 0;
        var modal = null;
        var modalImg = null;
        var modalCounter = null;
        var lastFocus = null;

        function show(index) {
            current = (index + images.length) % images.length;
            var img = images[current];
            mainImg.classList.add('is-swapping');
            mainImg.src = img.src;
            if (img.srcset) {
                mainImg.srcset = img.srcset;
            } else {
                mainImg.removeAttribute('srcset');
            }
            if (img.alt) mainImg.alt = img.alt;
            window.setTimeout(function () { mainImg.classList.remove('is-swapping'); }, 160);
            if (counter) counter.textContent = (current + 1) + ' / ' + images.length;
            thumbs.forEach(function (thumb) {
                var active = parseInt(thumb.getAttribute('data-tap-gallery-index'), 10) === current;
                thumb.classList.toggle('is-active', active);
                thumb.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            if (modal && modal.classList.contains('is-open')) {
                modalImg.src = img.src;
                modalImg.alt = img.alt || '';
                modalCounter.textContent = (current + 1) + ' / ' + images.length;
            }
        }

        function buildModal() {
            if (modal) return;
            modal = document.createElement('div');
            modal.className = 'tap-tour-gallery-modal';
            modal.setAttribute('role', 'dialog');
            modal.setAttribute('aria-modal', 'true');
            modal.setAttribute('aria-label', i18n.galleryLabel || 'Galería de imágenes');
            modal.innerHTML =
                '<button type="button" class="tap-tour-gallery-close" aria-label="' + (i18n.closeGallery || 'Cerrar') + '">&times;</button>' +
                '<button type="button" class="tap-tour-gallery-prev" aria-label="' + (i18n.prevImage || 'Anterior') + '">&lsaquo;</button>' +
                '<img class="tap-tour-gallery-img" alt="">' +
                '<button type="button" class="tap-tour-gallery-next" aria-label="' + (i18n.nextImage || 'Siguiente') + '">&rsaquo;</button>' +
                '<span class="tap-tour-gallery-counter"></span>';
            document.body.appendChild(modal);
            modalImg = modal.querySelector('.tap-tour-gallery-img');
            modalCounter = modal.querySelector('.tap-tour-gallery-counter');
            modal.querySelector('.tap-tour-gallery-close').addEventListener('click', closeModal);
            modal.querySelector('.tap-tour-gallery-prev').addEventListener('click', function () { show(current - 1); });
            modal.querySelector('.tap-tour-gallery-next').addEventListener('click', function () { show(current + 1); });
            modal.addEventListener('click', function (e) {
                if (e.target === modal) closeModal();
            });
        }

        function openModal(index) {
            buildModal();
            lastFocus = document.activeElement;
            modal.classList.add('is-open');
            document.body.classList.add('tap-gallery-open');
            show(index);
            modal.querySelector('.tap-tour-gallery-close').focus({ preventScroll: true });
        }

        function closeModal() {
            if (!modal) return;
            modal.classList.remove('is-open');
            document.body.classList.remove('tap-gallery-open');
            if (lastFocus && lastFocus.focus) lastFocus.focus({ preventScroll: true });
        }

        thumbs.forEach(function (thumb) {
            thumb.addEventListener('click', function () {
                show(parseInt(thumb.getAttribute('data-tap-gallery-index'), 10) || 0);
            });
        });
        navBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                show(current + (parseInt(btn.getAttribute('data-dir'), 10) || 1));
            });
        });
        if (zoomBtn) {
            zoomBtn.addEventListener('click', function () { openModal(current); });
        }
        if (moreBtn) {
            moreBtn.addEventListener('click', function () { openModal(5); });
        }
        mainImg.addEventListener('click', function () {
            if (images.length > 0) openModal(current);
        });
        document.addEventListener('keydown', function (e) {
            if (!modal || !modal.classList.contains('is-open')) return;
            if (e.key === 'Escape') { e.preventDefault(); closeModal(); }
            else if (e.key === 'ArrowLeft') { e.preventDefault(); show(current - 1); }
            else if (e.key === 'ArrowRight') { e.preventDefault(); show(current + 1); }
        });
    })();
})();
