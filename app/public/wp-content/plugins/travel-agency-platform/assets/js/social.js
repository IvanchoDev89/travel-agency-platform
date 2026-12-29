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

    $(document).on('click', '.tap-recommend-btn', function () {
        var btn = this;
        var id = parseInt(btn.getAttribute('data-service-id'), 10) || 0;
        var box = btn.closest('.tap-recommend-box');
        var share = box ? box.querySelector('.tap-recommend-share') : null;
        var already = btn.getAttribute('data-recommended') === '1';
        if (already) {
            if (share) {
                share.removeAttribute('hidden');
            }
            return;
        }
        if (!id || btn.getAttribute('data-busy') === '1') {
            return;
        }
        btn.setAttribute('data-busy', '1');
        btn.setAttribute('disabled', 'disabled');
        $.post(cfg.ajax_url, {
            action: 'tap_recommend_service',
            nonce: cfg.nonce,
            service_id: id
        }).done(function (res) {
            if (res && res.success) {
                btn.setAttribute('data-recommended', '1');
                btn.setAttribute('aria-pressed', 'true');
                btn.classList.remove('tap-btn-primary');
                btn.classList.add('tap-btn-outline', 'is-recommended');
                btn.textContent = (res.data && res.data.button_label) || (i18n.recommended || 'Recomendado ✓');
                if (share) {
                    share.removeAttribute('hidden');
                }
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

    $(document).on('change', '.tap-social-avatar-input', function () {
        var input = this;
        if (!input.files || !input.files.length) {
            return;
        }
        var card = $(input).closest('.tap-social-profile-card');
        var msg = card.find('.tap-social-avatar-msg');
        var fd = new FormData();
        fd.append('action', 'tap_social_avatar_upload');
        fd.append('nonce', cfg.nonce);
        fd.append('avatar', input.files[0]);
        msg.removeClass('is-error').text(i18n.uploading || '...');
        $.ajax({ url: cfg.ajax_url, type: 'POST', data: fd, processData: false, contentType: false })
            .done(function (res) {
                if (res && res.success) {
                    card.find('.tap-social-avatar-preview').attr('src', res.data.url);
                    document.querySelectorAll('.tap-dash-avatar').forEach(function (img) { img.src = res.data.url; });
                    card.find('.tap-social-avatar-remove').removeAttr('hidden');
                    msg.removeClass('is-error').text(res.data.message || '');
                } else {
                    msg.addClass('is-error').text((res && res.data && res.data.message) || i18n.avatarError || 'Error');
                }
            })
            .fail(function () {
                msg.addClass('is-error').text(i18n.avatarError || 'Error');
            })
            .always(function () {
                input.value = '';
            });
    });

    $(document).on('click', '.tap-social-avatar-remove', function () {
        var btn = this;
        var card = $(btn).closest('.tap-social-profile-card');
        var msg = card.find('.tap-social-avatar-msg');
        btn.disabled = true;
        $.post(cfg.ajax_url, { action: 'tap_social_avatar_remove', nonce: cfg.nonce })
            .done(function (res) {
                if (res && res.success) {
                    card.find('.tap-social-avatar-preview').attr('src', res.data.url);
                    document.querySelectorAll('.tap-dash-avatar').forEach(function (img) { img.src = res.data.url; });
                    card.find('.tap-social-avatar-remove').attr('hidden', 'hidden');
                    msg.removeClass('is-error').text(res.data.message || '');
                } else {
                    msg.addClass('is-error').text((res && res.data && res.data.message) || i18n.error || 'Error');
                }
            })
            .fail(function () {
                msg.addClass('is-error').text(i18n.error || 'Error');
            })
            .always(function () {
                btn.disabled = false;
            });
    });

    $(document).on('click', '.tap-block-btn', function () {
        var btn = this;
        if (btn.disabled) {
            return;
        }
        btn.disabled = true;
        $.post(cfg.ajax_url, {
            action: 'tap_block_toggle',
            nonce: cfg.nonce,
            target_id: btn.getAttribute('data-user-id')
        }).done(function (res) {
            if (res && res.success) {
                window.location.reload();
            } else {
                btn.disabled = false;
                notifyError(res && res.data && res.data.message);
            }
        }).fail(function () {
            btn.disabled = false;
            notifyError();
        });
    });

    $(document).on('submit', '.tap-report-profile-form', function (e) {
        e.preventDefault();
        var $form = $(this);
        var $btn = $form.find('button[type="submit"]');
        var $msg = $form.find('.tap-form-msg');
        $btn.prop('disabled', true);
        $msg.removeClass('is-error').text('');
        $.post(cfg.ajax_url, {
            action: 'tap_report_profile',
            nonce: cfg.nonce,
            target_id: $form.find('[name="target_id"]').val(),
            reason: $form.find('[name="reason"]').val()
        }).done(function (res) {
            if (res && res.success) {
                $msg.removeClass('is-error').text(res.data.message || '');
                $form.find('[name="reason"]').val('');
            } else {
                $msg.addClass('is-error').text((res && res.data && res.data.message) || i18n.error || 'Error');
            }
        }).fail(function () {
            $msg.addClass('is-error').text(i18n.error || 'Error');
        }).always(function () {
            $btn.prop('disabled', false);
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
