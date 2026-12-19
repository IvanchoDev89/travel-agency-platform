/**
 * Branded wp-login.php enhancements.
 *
 * Loaded in the head on purpose: applies the light/dark theme before first
 * paint (stored preference, else the system one) and only then wires the
 * DOM-dependent niceties: theme toggle, submit feedback, caps-lock hint and
 * the background video (desktop only, reduced-motion aware).
 */
(function () {
    'use strict';

    var root = document.documentElement;
    var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    var i18n = window.tapLogin || {};
    var stored = null;
    try { stored = localStorage.getItem('tap-theme'); } catch (e) {}

    function wantsDark() {
        if (stored === 'dark') { return true; }
        if (stored === 'light') { return false; }
        return !!(media && media.matches);
    }

    function applyTheme(dark) {
        root.classList.toggle('dark', dark);
        var toggle = document.querySelector('.tap-login-theme-toggle');
        if (!toggle) { return; }
        var label = dark ? (i18n.themeLight || '') : (i18n.themeDark || '');
        toggle.setAttribute('aria-pressed', dark ? 'true' : 'false');
        if (label) {
            toggle.setAttribute('aria-label', label);
            toggle.setAttribute('title', label);
        }
    }

    // Runs before <body> exists: only touches the html element.
    applyTheme(wantsDark());

    function ready(fn) {
        if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); }
    }

    ready(function () {
        var toggle = document.querySelector('.tap-login-theme-toggle');
        if (toggle) {
            applyTheme(wantsDark());
            toggle.addEventListener('click', function () {
                stored = root.classList.contains('dark') ? 'light' : 'dark';
                try { localStorage.setItem('tap-theme', stored); } catch (e) {}
                applyTheme(stored === 'dark');
            });
        }
        if (media) {
            var onSchemeChange = function () { if (!stored) { applyTheme(wantsDark()); } };
            if (media.addEventListener) { media.addEventListener('change', onSchemeChange); }
            else if (media.addListener) { media.addListener(onSchemeChange); }
        }

        // Focus the username field on arrival so typing can start immediately.
        var user = document.getElementById('user_login');
        if (user && !user.value) {
            try { user.focus(); } catch (e) {}
        }

        // Give feedback on submit and prevent double submissions. If the page
        // reloads with a validation error, restore the button after a grace.
        var form = document.getElementById('loginform');
        var submit = document.getElementById('wp-submit');
        if (form && submit) {
            form.addEventListener('submit', function () {
                if (submit.disabled) { return; }
                var original = submit.value;
                submit.disabled = true;
                submit.value = i18n.submitting || 'Ingresando…';
                window.setTimeout(function () {
                    if (submit.disabled) {
                        submit.disabled = false;
                        submit.value = original;
                    }
                }, 8000);
            });
        }

        // Caps-lock hint under the password field.
        var pwd = document.getElementById('user_pass');
        var pwdWrap = pwd ? pwd.closest('.wp-pwd') : null;
        if (pwd && pwdWrap && pwdWrap.parentNode) {
            var hint = document.createElement('p');
            hint.className = 'tap-login-caps';
            hint.setAttribute('role', 'status');
            hint.setAttribute('aria-live', 'polite');
            hint.hidden = true;
            hint.textContent = i18n.capsLock || '';
            pwdWrap.parentNode.insertBefore(hint, pwdWrap.nextSibling);
            var onCaps = function (e) {
                if (typeof e.getModifierState !== 'function') { return; }
                hint.hidden = !e.getModifierState('CapsLock');
            };
            pwd.addEventListener('keydown', onCaps);
            pwd.addEventListener('keyup', onCaps);
            pwd.addEventListener('blur', function () { hint.hidden = true; });
        }

        // Background video: skip it on phones/tablets (data + battery) and
        // when the visitor prefers reduced motion; pause while the tab is hidden.
        var video = document.querySelector('.tap-login-video');
        if (!video) { return; }
        var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var smallScreen = window.matchMedia && window.matchMedia('(max-width: 900px)').matches;
        if (prefersReduced || smallScreen) {
            video.removeAttribute('autoplay');
            try { video.pause(); } catch (e) {}
            return;
        }
        var play = video.play();
        if (play && typeof play.catch === 'function') {
            play.catch(function () {
                /* Autoplay blocked: the poster/background image stays visible. */
            });
        }
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) {
                try { video.pause(); } catch (e) {}
            } else {
                var again = video.play();
                if (again && typeof again.catch === 'function') { again.catch(function () {}); }
            }
        });
    });
})();
