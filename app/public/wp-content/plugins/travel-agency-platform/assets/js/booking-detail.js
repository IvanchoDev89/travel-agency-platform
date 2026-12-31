/**
 * Booking detail / voucher interactions: cancel with accessible modal, copy
 * booking code, chat send and polling.
 * Config: window.tapBookingDetail { ajax_url, nonce, i18n }.
 */
(function ($) {
    'use strict';

    var cfg = window.tapBookingDetail || {};
    var i18n = cfg.i18n || {};
    var ajaxUrl = cfg.ajax_url || (window.tap_ajax && window.tap_ajax.ajax_url) || '/wp-admin/admin-ajax.php';
    var nonce = cfg.nonce || '';

    function showError(message) {
        if (window.tapToast) {
            window.tapToast(message, 'error');
        }
    }

    $('.tap-cancel-booking-btn').on('click', function () {
        var $btn = $(this);
        var id = $btn.data('booking-id');
        var code = $btn.data('confirm') || '';
        var doCancel = function () {
            $btn.prop('disabled', true).text('...');
            var data = { action: 'tap_cancel_booking', nonce: nonce, booking_id: id, booking_code: $btn.data('confirm') || '' };
            var gemail = $btn.data('guest-email') || '';
            if (gemail) { data.guest_email = gemail; }
            $.post(ajaxUrl, data)
                .done(function (res) {
                    if (res && res.success) {
                        location.reload();
                    } else {
                        showError(res && res.data && res.data.message ? res.data.message : (i18n.error || 'Error'));
                        $btn.prop('disabled', false).text(i18n.cancelLabel || 'Cancelar reserva');
                    }
                })
                .fail(function () {
                    showError(i18n.error || 'Error');
                    $btn.prop('disabled', false).text(i18n.cancelLabel || 'Cancelar reserva');
                });
        };
        var title = $btn.attr('data-confirm-title') || '';
        var message = $btn.attr('data-confirm-msg') || ((i18n.confirmPrefix || '¿Cancelar la reserva ') + code + '?');
        var policy = $btn.attr('data-policy') || '';
        var refund = $btn.attr('data-refund') || '';
        if (policy || refund) {
            message += '\n\n'
                + (policy ? (i18n.policy || 'Política aplicable:') + ' ' + policy : '')
                + (policy && refund ? '\n' : '')
                + (refund ? (i18n.refund || 'Reembolso estimado:') + ' ' + refund : '');
        }
        if (window.tapConfirm) {
            window.tapConfirm(title, message, doCancel);
        } else if (window.confirm(message)) {
            doCancel();
        }
    });

    $('.tap-voucher-copy').on('click', function () {
        var code = $(this).data('code');
        var $btn = $(this);
        var old = $btn.text();
        function copied() {
            $btn.text(i18n.copied || 'Copiado ✓');
            setTimeout(function () { $btn.text(old); }, 2000);
        }
        function fallbackCopy() {
            var $t = $('<textarea>').val(code).appendTo('body');
            $t.select();
            try {
                document.execCommand('copy');
                copied();
            } catch (e) {}
            $t.remove();
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(code).then(copied).catch(fallbackCopy);
        } else {
            fallbackCopy();
        }
    });

    $('.tap-chat-form').on('submit', function (e) {
        e.preventDefault();
        var $form = $(this);
        var $box = $form.closest('.tap-voucher-chat').find('.tap-chat-thread');
        var $ta = $form.find('textarea[name=message]');
        var msg = $.trim($ta.val());
        var $btn = $form.find('button[type=submit]');
        if (!msg) { return; }
        $btn.prop('disabled', true);
        var data = { action: 'tap_chat_client_send', nonce: nonce, booking_id: $form.data('booking-id'), booking_code: $form.data('booking-code'), message: msg };
        var gemail = $form.data('guest-email') || '';
        if (gemail) { data.guest_email = gemail; }
        $.post(ajaxUrl, data)
            .done(function (res) {
                if (res && res.success) {
                    $box.find('.tap-empty').remove();
                    $box.append(res.data.row);
                    $ta.val('');
                    chatCount = $box.find('.tap-chat-msg').length;
                } else {
                    showError(res && res.data && res.data.message ? res.data.message : (i18n.error || 'Error'));
                }
            })
            .fail(function () { showError(i18n.error || 'Error'); })
            .always(function () { $btn.prop('disabled', false); });
    });

    var $chatWrap = $('.tap-voucher-chat');
    var chatBase = 15000;
    var chatMax = 120000;
    var chatDelay = chatBase;
    var chatTimer = null;
    var chatCount = $chatWrap.find('.tap-chat-thread .tap-chat-msg').length;
    var chatPoll = function () {
        var $form = $chatWrap.find('.tap-chat-form');
        if (!$form.length) { return; }
        var data = { action: 'tap_chat_client_thread', nonce: nonce, booking_id: $form.data('booking-id'), booking_code: $form.data('booking-code') };
        var gemail = $form.data('guest-email') || '';
        if (gemail) { data.guest_email = gemail; }
        $.post(ajaxUrl, data)
            .done(function (res) {
                if (!res || !res.success) { return; }
                var count = parseInt(res.data.count, 10) || 0;
                if (count === chatCount) { return; }
                chatCount = count;
                var $box = $chatWrap.find('.tap-chat-thread');
                $box.html(res.data.html || '<p class="tap-empty">' + (i18n.noMessages || '') + '</p>');
            })
            .always(function (xhr, status) {
                chatDelay = (status === 'error' || status === 'timeout') ? Math.min(chatDelay * 2, chatMax) : chatBase;
                chatSchedule();
            });
    };
    var chatSchedule = function () {
        if (chatTimer) {
            clearTimeout(chatTimer);
            chatTimer = null;
        }
        if (!$chatWrap.length || document.hidden) { return; }
        chatTimer = setTimeout(chatPoll, chatDelay);
    };
    if ($chatWrap.length) {
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) {
                if (chatTimer) {
                    clearTimeout(chatTimer);
                    chatTimer = null;
                }
            } else {
                chatDelay = chatBase;
                chatPoll();
            }
        });
        chatSchedule();
    }
})(jQuery);
