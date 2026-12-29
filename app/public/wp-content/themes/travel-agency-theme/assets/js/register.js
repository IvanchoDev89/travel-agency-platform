/**
 * Registration page: 4-step agency wizard + agency signup submit.
 * Config comes from wp_localize_script('travel-agency-register', 'tapRegister', ...).
 */
(function ($) {
    'use strict';

    var cfg = window.tapRegister || {};

    function initWizard() {
        var $form = $('#tap-agency-register-form');
        if (!$form.length) {
            return;
        }
        var $stepper = $('#tap-reg-stepper');
        var $fieldsets = $form.find('.tap-reg-fieldset');
        var $prev = $form.find('.tap-reg-prev');
        var $next = $form.find('.tap-reg-next');
        var $submit = $form.find('.tap-reg-submit-btn');
        var total = $fieldsets.length;
        var current = 1;

        function fieldsetFor(step) {
            return $fieldsets.filter('[data-step="' + step + '"]').first();
        }

        function validateStep(step) {
            var $fs = fieldsetFor(step);
            if (!$fs.length) {
                return true;
            }
            var fields = $fs[0].querySelectorAll('input, select, textarea');
            for (var i = 0; i < fields.length; i++) {
                if (!fields[i].checkValidity()) {
                    fields[i].reportValidity();
                    fields[i].focus();
                    return false;
                }
            }
            return true;
        }

        function showStep(step) {
            step = Math.max(1, Math.min(total, step));
            current = step;
            $form.attr('data-active-step', String(step));
            $fieldsets.each(function () {
                var s = parseInt($(this).attr('data-step'), 10) || 1;
                var active = s === step;
                $(this).toggleClass('is-active', active);
                if (active) {
                    this.removeAttribute('hidden');
                } else {
                    this.setAttribute('hidden', 'hidden');
                }
            });
            $stepper.find('.tap-reg-step').each(function () {
                var s = parseInt($(this).attr('data-step'), 10) || 1;
                var active = s === step;
                $(this).toggleClass('is-active', active).toggleClass('is-done', s < step);
                $(this).attr('aria-selected', active ? 'true' : 'false');
            });
            if ($stepper.length) {
                $stepper[0].style.setProperty('--tap-progress', total > 1 ? String((step - 1) / (total - 1)) : '0');
            }
            if (step <= 1) {
                $prev.attr('hidden', 'hidden');
            } else {
                $prev.removeAttr('hidden');
            }
            if (step >= total) {
                $next.attr('hidden', 'hidden');
                $submit.removeAttr('hidden');
            } else {
                $next.removeAttr('hidden');
                $submit.attr('hidden', 'hidden');
            }
        }

        $next.on('click', function () {
            if (validateStep(current)) {
                showStep(current + 1);
            }
        });
        $prev.on('click', function () {
            showStep(current - 1);
        });
        $stepper.on('click', '.tap-reg-step', function () {
            var target = parseInt($(this).attr('data-step'), 10) || 1;
            if (target === current) {
                return;
            }
            if (target > current && !validateStep(current)) {
                return;
            }
            showStep(target);
        });

        // Enter advances the wizard on steps 1-3; on the last step it submits.
        $form.on('keydown', 'input', function (e) {
            if (e.key === 'Enter' && current < total) {
                e.preventDefault();
                $next.trigger('click');
            }
        });

        $(document).on('click', '.tap-password-toggle', function () {
            var $btn = $(this);
            var target = document.getElementById($btn.attr('data-target'));
            if (!target) {
                return;
            }
            var show = target.type === 'password';
            target.type = show ? 'text' : 'password';
            $btn.attr('aria-pressed', show ? 'true' : 'false');
            $btn.attr('aria-label', show ? (cfg.hidePassword || 'Ocultar contraseña') : (cfg.showPassword || 'Mostrar contraseña'));
            target.focus();
        });

        $('#tap_reg_kyc_doc_type').on('change', function () {
            var isLegal = $(this).val() === 'juridica';
            var $wrap = $('#tap_reg_kyc_tax_wrap');
            if (isLegal) {
                $wrap.removeAttr('hidden');
            } else {
                $wrap.attr('hidden', 'hidden');
            }
            $wrap.find('input').prop('required', isLegal);
        }).trigger('change');

        showStep(1);
    }

    $(function () {
        if ($('#tap-agency-register-form').length) {
            initWizard();
        }

        $('#tap-agency-register-form').on('submit', function (e) {
            e.preventDefault();
            var $form = $(this);
            var $btn = $form.find('.tap-reg-submit-btn');
            var $msg = $('#tap-register-message');
            var submitText = cfg.submitText || $btn.text();

            // Final validation: if an earlier step is invalid, jump to it.
            var invalidStep = 0;
            $form.find('.tap-reg-fieldset').each(function () {
                if (invalidStep) {
                    return;
                }
                var step = parseInt($(this).attr('data-step'), 10) || 1;
                var fields = this.querySelectorAll('input, select, textarea');
                for (var i = 0; i < fields.length; i++) {
                    if (!fields[i].checkValidity()) {
                        invalidStep = step;
                        break;
                    }
                }
            });
            if (invalidStep) {
                $form.find('.tap-reg-step[data-step="' + invalidStep + '"]').trigger('click');
                var $fs = $form.find('.tap-reg-fieldset[data-step="' + invalidStep + '"]');
                var firstInvalid = null;
                $fs.find('input, select, textarea').each(function () {
                    if (!firstInvalid && !this.checkValidity()) {
                        firstInvalid = this;
                    }
                });
                if (firstInvalid) {
                    firstInvalid.reportValidity();
                    firstInvalid.focus();
                }
                return;
            }

            var data = {
                action: 'tap_agency_register',
                nonce: tap_ajax.register_nonce
            };
            $.each($form.serializeArray(), function (i, f) {
                data[f.name] = f.value;
            });
            $msg.removeClass('tap-success tap-error').html('');
            $btn.prop('disabled', true).text(cfg.submitting || '...');
            $.post(tap_ajax.ajax_url, data)
                .done(function (res) {
                    if (res && res.success) {
                        $msg.removeClass('tap-error').addClass('tap-success').empty().append($('<p>').text(res.data.message || 'OK'));
                        if (res.data.redirect) {
                            window.location.href = res.data.redirect;
                            return;
                        }
                    } else {
                        var message = (res && res.data && res.data.message) ? res.data.message : (cfg.errorText || 'Error');
                        $msg.removeClass('tap-success').addClass('tap-error').empty().append($('<p>').text(message));
                    }
                    $btn.prop('disabled', false).text(submitText);
                })
                .fail(function () {
                    $msg.removeClass('tap-success').addClass('tap-error').empty().append($('<p>').text(cfg.networkError || 'Error'));
                    $btn.prop('disabled', false).text(submitText);
                });
        });
    });
})(jQuery);
