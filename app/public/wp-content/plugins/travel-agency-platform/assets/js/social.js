/**
 * Traveller community (Phase 1): follow buttons and public-profile settings.
 * Config comes from wp_localize_script('tap-social', 'tapSocial', ...).
 */
(function ($) {
    'use strict';

    var cfg = window.tapSocial || {};
    var i18n = cfg.i18n || {};

    function updateButtons(type, id, following, followers) {
        document.querySelectorAll('.tap-follow-btn[data-follow-type="' + type + '"][data-follow-target="' + id + '"]').forEach(function (btn) {
            btn.classList.toggle('is-following', following);
            btn.classList.toggle('tap-btn-primary', !following);
            btn.classList.toggle('tap-btn-outline', following);
            btn.setAttribute('aria-pressed', following ? 'true' : 'false');
            btn.textContent = following ? (i18n.following || 'Siguiendo') : (i18n.follow || 'Seguir');
        });
        document.querySelectorAll('[data-follow-count-type="' + type + '"][data-follow-count-id="' + id + '"]').forEach(function (el) {
            el.textContent = String(followers);
        });
    }

    function notifyError(message) {
        if (window.tapToast) {
            window.tapToast(message || i18n.error || 'Error', 'error');
        }
    }

    $(document).on('click', '.tap-follow-btn', function () {
        var btn = this;
        if (btn.getAttribute('data-busy') === '1') {
            return;
        }
        btn.setAttribute('data-busy', '1');
        btn.setAttribute('disabled', 'disabled');
        var type = btn.getAttribute('data-follow-type');
        var id = parseInt(btn.getAttribute('data-follow-target'), 10) || 0;
        $.post(cfg.ajax_url, {
            action: 'tap_follow_toggle',
            nonce: cfg.nonce,
            target_type: type,
            target_id: id
        }).done(function (res) {
            if (res && res.success) {
                updateButtons(type, id, !!res.data.following, parseInt(res.data.followers, 10) || 0);
            } else {
                notifyError(res && res.data && res.data.message);
            }
        }).fail(function () {
            notifyError();
        }).always(function () {
            btn.removeAttribute('data-busy');
            btn.removeAttribute('disabled');
        });
    });

    $(document).on('submit', '.tap-social-profile-form', function (e) {
        e.preventDefault();
        var $form = $(this);
        var $btn = $form.find('button[type="submit"]');
        var $msg = $form.find('.tap-form-msg');
        var $link = $form.closest('.tap-social-profile-card').find('.tap-social-view-link');
        $btn.prop('disabled', true);
        $msg.removeClass('is-error').text(i18n.saving || '...');
        $.post(cfg.ajax_url, {
            action: 'tap_social_profile_save',
            nonce: cfg.nonce,
            public_profile: $form.find('[name="public_profile"]').is(':checked') ? '1' : '',
            public_slug: $form.find('[name="public_slug"]').val() || '',
            public_city: $form.find('[name="public_city"]').val() || '',
            public_bio: $form.find('[name="public_bio"]').val() || ''
        }).done(function (res) {
            if (res && res.success) {
                $msg.removeClass('is-error').text(res.data.message || i18n.profileSaved || 'OK');
                if ($form.find('[name="public_slug"]').val() === '' && res.data.slug) {
                    $form.find('[name="public_slug"]').val(res.data.slug);
                }
                if ($link.length) {
                    if (res.data.url) {
                        $link.attr('href', res.data.url).removeAttr('hidden');
                    } else {
                        $link.attr('hidden', 'hidden');
                    }
                }
            } else {
                $msg.addClass('is-error').text((res && res.data && res.data.message) || i18n.error || 'Error');
            }
        }).fail(function () {
            $msg.addClass('is-error').text(i18n.error || 'Error');
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });
})(jQuery);
