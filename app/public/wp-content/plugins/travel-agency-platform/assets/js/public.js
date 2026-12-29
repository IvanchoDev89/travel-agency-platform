
/* Language and currency selectors: delegated handlers + globals kept for
   backwards compatibility (inline scripts/styles moved here for CSP). */
window.tapSetLang = window.tapSetLang || function(code) {
    var u = new URL(window.location.href);
    u.searchParams.set('lang', code);
    window.location.href = u.toString();
};
window.tapSetCurrency = window.tapSetCurrency || function(code) {
    var fd = new FormData();
    fd.append('action', 'tap_set_currency');
    fd.append('currency', code);
    fd.append('nonce', (window.tapDash && window.tapDash.nonce) || (window.tapAgencyWizard && window.tapAgencyWizard.listingNonce) || '');
    fetch((window.tapDash && window.tapDash.ajax_url) || (window.ajaxurl || '/wp-admin/admin-ajax.php'), { method: 'POST', body: fd, credentials: 'same-origin' })
    .then(function() { window.location.reload(); });
};

jQuery(document).ready(function($) {

    // Escape untrusted strings before any HTML string interpolation. Used for
    // server-supplied values (titles, urls, cities) that flow into innerHTML.
    function tapEscape(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    var Favorites = {
        init: function() {
            if (typeof tap_ajax === 'undefined') return;
            $(document).on('click', '.tap-fav-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var $btn = $(this);
                var postId = $btn.data('post-id');
                if (tap_ajax.is_logged_in !== '1') {
                    var sep = tap_ajax.login_url.indexOf('?') > -1 ? '&' : '?';
                    window.location.href = tap_ajax.login_url + sep + 'redirect_to=' + encodeURIComponent(window.location.href);
                    return;
                }
                $.post(tap_ajax.ajax_url, {
                    action: 'tap_toggle_favorite',
                    post_id: postId,
                    nonce: tap_ajax.nonce
                }, function(res) {
                    if (res && res.success) {
                        $('button.tap-fav-btn[data-post-id="' + postId + '"]')
                            .toggleClass('active', !!res.data.added)
                            .attr('aria-pressed', res.data.added ? 'true' : 'false');
                        var i18n = window.tapI18n || {};
                        Favorites.toast(res.data.added ? (i18n.favAdded || 'Guardado en favoritos') : (i18n.favRemoved || 'Quitado de favoritos'));
                        if ($btn.closest('.tap-fav-card').length && !res.data.added) {
                            $btn.closest('.tap-fav-card').fadeOut(250, function() {
                                $(this).remove();
                                if (!$('.tap-fav-card').length) {
                                    window.location.reload();
                                }
                            });
                        }
                    } else if (res && res.data && res.data.needs_login) {
                        var sep = tap_ajax.login_url.indexOf('?') > -1 ? '&' : '?';
                        window.location.href = tap_ajax.login_url + sep + 'redirect_to=' + encodeURIComponent(window.location.href);
                    }
                });
            });
        },
        toast: function(msg) {
            var $t = $('.tap-toast');
            if (!$t.length) {
                $t = $('<div class="tap-toast" role="status" aria-live="polite" aria-atomic="true"></div>').appendTo('body');
            }
            $t.text(msg).addClass('show');
            clearTimeout(this._t);
            this._t = setTimeout(function() {
                $t.removeClass('show');
            }, 1800);
        }
    };

    var tap = {
        init: function() {
            this.dateInputs();
            this.searchForm();
        },

        dateInputs: function() {
            $('input[type="date"]').each(function() {
                if (!$(this).val()) {
                    var today = new Date().toISOString().split('T')[0];
                    if ($(this).attr('id') === 'tap_check_in') {
                        $(this).attr('min', today);
                    }
                    if ($(this).attr('id') === 'tap_check_out') {
                        $(this).attr('min', today);
                    }
                }
            });
        },

        searchForm: function() {
            $('.tap-search-form-inline').on('submit', function(e) {
                e.preventDefault();
                var form = $(this);
                var data = form.serialize();

                $.ajax({
                    url: tap_ajax.ajax_url,
                    type: 'POST',
                    data: data + '&action=tap_search_services&nonce=' + tap_ajax.nonce,
                    success: function(res) {
                        if (res.success) {
                            var container = form.find('.tap-search-results');
                            if (!container.length) {
                                container = $('<div class="tap-search-results"></div>');
                                form.after(container);
                            }
                            container.empty();
                            if (res.data.count > 0) {
                                container.append('<p>' + res.data.count + ' ' + tapLabels.resultsFound + '</p>');
                                $.each(res.data.results, function(i, item) {
                                    var html = '<div class="tap-search-result-item">';
                                    if (item.thumbnail) {
                                        html += '<img src="' + tapEscape(item.thumbnail) + '" alt="' + tapEscape(item.title) + '" loading="lazy" decoding="async">';
                                    }
                                    html += '<div class="tap-search-result-info">';
                                    html += '<a href="' + tapEscape(item.permalink) + '"><strong>' + tapEscape(item.title) + '</strong></a>';
                                    html += '<span class="tap-search-type">' + tapEscape(item.type_name) + '</span>';
                                    html += '</div></div>';
                                    container.append(html);
                                });
                            } else {
                                container.append('<p>' + tapLabels.noResults + '</p>');
                            }
                        }
                    }
                });
            });
        }
    };

    var tapI18n = window.tapI18n || {};
    var tapLabels = {
        resultsFound: tapI18n.resultsFound || 'results found',
        noResults: tapI18n.noResults || 'No results found'
    };

    /* ===== Lightbox ===== */
    var Lightbox = {
        images: [],
        current: 0,
        overlay: null,
        init: function(selector) {
            var self = this;
            this.build();
            $(document).on('click', selector, function(e) {
                e.preventDefault();
                var $container = $(this).closest('[data-lightbox]');
                if (!$container.length) return;
                self.lastTrigger = e.currentTarget;
                var src = $(this).is('img') ? $(this).attr('src') : $(this).data('src');
                var imgs = $container.find('img');
                self.images = [];
                imgs.each(function() {
                    self.images.push($(this).attr('src'));
                });
                var idx = self.images.indexOf(src);
                if (idx === -1) idx = 0;
                self.open(idx);
            });
            $(document).on('keydown', function(e) {
                if (!self.overlay || !self.overlay.hasClass('open')) return;
                if (e.key === 'Escape') self.close();
                if (e.key === 'ArrowLeft') self.prev();
                if (e.key === 'ArrowRight') self.next();
                if (e.key === 'Tab') {
                    var $els = self.overlay.find('button');
                    if (!$els.length) return;
                    var first = $els[0];
                    var last = $els[$els.length - 1];
                    if (e.shiftKey && document.activeElement === first) {
                        e.preventDefault();
                        last.focus();
                    } else if (!e.shiftKey && document.activeElement === last) {
                        e.preventDefault();
                        first.focus();
                    }
                }
            });
        },
        build: function() {
            if (document.querySelector('.tap-lightbox-overlay')) return;
            this.overlay = $(
                '<div class="tap-lightbox-overlay" role="dialog" aria-modal="true" aria-label="' + (tapI18n.galleryLabel || 'Image gallery') + '">' +
                '<button class="tap-lightbox-close" aria-label="' + (tapI18n.closeLabel || 'Close image gallery') + '">&times;</button>' +
                '<button class="tap-lightbox-prev" aria-label="' + (tapI18n.prevLabel || 'Previous image') + '">&lsaquo;</button>' +
                '<button class="tap-lightbox-next" aria-label="' + (tapI18n.nextLabel || 'Next image') + '">&rsaquo;</button>' +
                '<img class="tap-lightbox-img" alt="">' +
                '<div class="tap-lightbox-counter"></div>' +
                '</div>'
            ).appendTo('body');
            var self = this;
            this.overlay.find('.tap-lightbox-close').on('click', function() { self.close(); });
            this.overlay.find('.tap-lightbox-prev').on('click', function() { self.prev(); });
            this.overlay.find('.tap-lightbox-next').on('click', function() { self.next(); });
            this.overlay.on('click', function(e) {
                if ($(e.target).hasClass('tap-lightbox-overlay')) self.close();
            });
        },
        open: function(idx) {
            this.current = idx;
            this.show();
            this.overlay.addClass('open').attr('aria-hidden', 'false');
            $('body').css('overflow', 'hidden');
            this.overlay.find('.tap-lightbox-close').trigger('focus');
        },
        close: function() {
            this.overlay.removeClass('open').attr('aria-hidden', 'true');
            $('body').css('overflow', '');
            if (this.lastTrigger && this.lastTrigger.focus) this.lastTrigger.focus();
        },
        show: function() {
            if (this.images.length === 0) return;
            this.overlay.find('.tap-lightbox-img').attr('src', this.images[this.current]);
            this.overlay.find('.tap-lightbox-counter').text((this.current + 1) + ' / ' + this.images.length);
        },
        prev: function() {
            if (this.images.length <= 1) return;
            this.current = (this.current - 1 + this.images.length) % this.images.length;
            this.show();
        },
        next: function() {
            if (this.images.length <= 1) return;
            this.current = (this.current + 1) % this.images.length;
            this.show();
        }
    };

    /* ===== Autocomplete ===== */
    var Autocomplete = {
        timer: null,
        active: -1,
        items: [],
        init: function() {
            var self = this;

            $(document).on('input', '.tap-search-destino input, #hs-destino, .tap-sf-search input', function() {
                clearTimeout(self.timer);
                self.active = -1;
                var val = $(this).val();
                self.input = this;
                if (val.length < 2) { self.close(); return; }
                self.timer = setTimeout(function() { self.search(val); }, 250);
            });

            $(document).on('keydown', '.tap-search-destino input, #hs-destino, .tap-sf-search input', function(e) {
                self.input = this;
                var $box = $('.tap-hs-suggestions');
                var count = $box.find('.tap-hs-suggestion-item').length;
                if (!$box.is(':visible') || count === 0) return;

                switch (e.key) {
                    case 'ArrowDown':
                        e.preventDefault();
                        self.active = (self.active + 1) % count;
                        self.highlight();
                        break;
                    case 'ArrowUp':
                        e.preventDefault();
                        self.active = (self.active <= 0) ? count - 1 : self.active - 1;
                        self.highlight();
                        break;
                    case 'Enter':
                        if (self.active >= 0 && self.items[self.active]) {
                            e.preventDefault();
                            window.location.href = self.items[self.active].url;
                        }
                        break;
                    case 'Escape':
                        e.preventDefault();
                        self.close();
                        break;
                }
            });

            $(document).on('mouseenter click', '.tap-hs-suggestion-item', function(e) {
                if (e.type === 'click') return; // let the <a> handle navigation
                var idx = $(this).index();
                self.active = idx;
                self.highlight();
            });

            $(document).on('click', function(e) {
                if (!$(e.target).closest('.tap-search-destino, .tap-hs-destino, .tap-sf-search').length) {
                    self.close();
                }
            });
        },
        search: function(keyword) {
            var self = this;
            $.post(tap_ajax.ajax_url, {
                action: 'tap_search_suggestions',
                keyword: keyword,
                nonce: tap_ajax.nonce
            }, function(res) {
                self.items = (res.data && res.data.results) ? res.data.results : [];
                self.render(self.items);
            });
        },
        render: function(results) {
            var $box = $(this.input).closest('.tap-search-destino').find('.tap-hs-suggestions');
            if (!$box.length) $box = $('.tap-hs-suggestions');
            if (!results || !results.length) {
                if (!$box.length) { this.close(); return; }
                $box.html('<div class="tap-hs-suggestion-empty">' + tapEscape(tapLabels.noResults) + '</div>').show();
                $(this.input).attr('aria-expanded', 'true');
                this.items = [];
                this.active = -1;
                return;
            }

            var self = this;
            var html = '';
            $.each(results, function(i, r) {
                var imgHtml = r.img
                    ? '<img class="tap-hs-suggestion-img" src="' + tapEscape(r.img) + '" alt="">'
                    : '<div class="tap-hs-suggestion-img-placeholder">' + (r.type === 'Destino' ? '&#128205;' : '&#127983;') + '</div>';
                html += '<a class="tap-hs-suggestion-item" href="' + tapEscape(r.url) + '" role="option" id="tap-hs-opt-' + i + '">' +
                    imgHtml +
                    '<div class="tap-hs-suggestion-info">' +
                    '<div class="tap-hs-suggestion-title">' + tapEscape(r.label) + '</div>' +
                    '<div class="tap-hs-suggestion-type">' + tapEscape(r.type) + '</div>' +
                    '</div></a>';
            });
            $box.attr('role', 'listbox').html(html).show();
            var listboxId = $(this.input).attr('aria-controls') || 'tap-hs-listbox';
            $(this.input).attr('aria-expanded', 'true').attr('aria-activedescendant', '').attr('aria-controls', listboxId);
            $box.attr('id', listboxId);
            this.active = -1;
        },
        highlight: function() {
            var $items = $('.tap-hs-suggestion-item');
            $items.removeClass('active');
            if (this.active >= 0 && this.active < $items.length) {
                var $el = $items.eq(this.active);
                $el.addClass('active');
                if ($el.length && $el[0].scrollIntoView) {
                    $el[0].scrollIntoView({ block: 'nearest' });
                }
                $(this.input).attr('aria-activedescendant', $el.attr('id'));
            }
        },
        close: function() {
            $('.tap-hs-suggestions').hide().empty();
            $(this.input || '#hs-destino').attr('aria-expanded', 'false').removeAttr('aria-activedescendant');
            this.items = [];
            this.active = -1;
        }
    };

    /** Fase 4 — Chat widget: toggle panel, send messages, render replies + chips. */
    var Chat = {
        init: function() {
            if (typeof tap_ajax === 'undefined') return;
            $('.tap-chat').each(function() {
                var $root = $(this).addClass('tap-chat--js').attr('aria-expanded', 'false');
                var $panel = $root.find('.tap-chat-panel');
                var $form  = $root.find('.tap-chat-input');
                var $input = $root.find('.tap-chat-field');
                var $msgs  = $root.find('.tap-chat-messages');
                var opened = false;

                function toggle(force) {
                    opened = (typeof force === 'boolean') ? force : !opened;
                    $panel.attr('aria-hidden', opened ? 'false' : 'true').toggleClass('is-open', opened);
                    $root.attr('aria-expanded', opened ? 'true' : 'false').toggleClass('is-open', opened);
                    if (opened) { setTimeout(function() { $input.trigger('focus'); }, 50); }
                }

                $root.on('click', '.tap-chat-header', function(e) {
                    if (!$(e.target).closest('.tap-chat-input, .tap-chat-panel, .tap-chat-msg').length) {
                        toggle();
                    }
                });

                $root.on('click', '.tap-chat-chip', function() {
                    Chat.send($msgs, $input, $(this).text());
                });

                $form.on('submit', function(e) {
                    e.preventDefault();
                    var msg = ($input.val() || '').trim();
                    if (!msg) return;
                    Chat.send($msgs, $input, msg);
                });
            });
        },
        send: function($msgs, $input, text) {
            var i18n = window.tapI18n || {};
            var $user = $('<div class="tap-chat-msg tap-chat-msg--user"></div>').text(text);
            $msgs.append($user).scrollTop($msgs[0].scrollHeight);
            $input.val('');
            var $typing = $('<div class="tap-chat-msg tap-chat-msg--bot tap-chat-msg--thinking"></div>').text(i18n.chatThinking || 'Pensando…');
            $msgs.append($typing).scrollTop($msgs[0].scrollHeight);
            $.post(tap_ajax.ajax_url, {
                action: 'tap_chatbot_message',
                nonce:   tap_ajax.nonce,
                message: text
            }, function(res) {
                $typing.remove();
                if (res && res.success) {
                    var d = res.data;
                    var $bot = $('<div class="tap-chat-msg tap-chat-msg--bot"></div>').text(d.reply || '');
                    $msgs.append($bot);
                    if (Array.isArray(d.links)) {
                        var $lnk = $('<div class="tap-chat-links"></div>');
                        $.each(d.links, function(_, l) {
                            $('<a class="tap-chat-link" target="_blank" rel="noopener"></a>').attr('href', l.url).text(l.label).appendTo($lnk);
                        });
                        if ($lnk.children().length) $msgs.append($lnk);
                    }
                    if (Array.isArray(d.suggestions) && d.suggestions.length) {
                        var $chips = $('<div class="tap-chat-chips"></div>');
                        $.each(d.suggestions, function(_, c) {
                            $('<button type="button" class="tap-chat-chip"></button>').text(c).appendTo($chips);
                        });
                        $msgs.append($chips);
                    }
                    $msgs.scrollTop($msgs[0].scrollHeight);
                } else {
                    var msg = (res && res.data && res.data.message) ? res.data.message : (i18n.chatError || 'Error');
                    $msgs.append($('<div class="tap-chat-msg tap-chat-msg--error"></div>').text(msg));
                }
                $input.trigger('focus');
            }).fail(function() {
                $typing.remove();
                $msgs.append($('<div class="tap-chat-msg tap-chat-msg--error"></div>').text(i18n.chatError || 'Error'));
                $input.trigger('focus');
            });
        }
    };

    /* ===== Lead form (extracted from inline shortcode script) ===== */
    var Leads = {
        init: function() {
            $(document).on('submit', '.tap-lead-form', function(e) {
                e.preventDefault();
                var form = this;
                var wrap = $(form).closest('.tap-lead-form-wrap')[0] || null;
                var msg = wrap ? wrap.querySelector('.tap-lead-msg') : null;
                var i18n = window.tapI18n || {};
                if (msg) msg.textContent = '';
                if (!form.tap_name.value.trim() || !form.tap_email.value.trim()) {
                    if (msg) {
                        msg.textContent = i18n.leadNameEmail || 'Completa tu nombre y correo.';
                        msg.style.color = '#b91c1c';
                    }
                    return;
                }
                var fd = new FormData(form);
                if (msg) msg.textContent = i18n.leadSending || 'Enviando…';
                fetch((window.tap_ajax && tap_ajax.ajax_url) || '/wp-admin/admin-ajax.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(res) {
                        if (res && res.success) {
                            if (msg) {
                                msg.textContent = i18n.leadSent || 'Mensaje enviado. La agencia te contactará pronto.';
                                msg.style.color = '#047857';
                            }
                            form.reset();
                        } else if (msg) {
                            msg.textContent = (res && res.data && res.data.message) ? res.data.message : (i18n.leadError || 'No se pudo enviar el mensaje.');
                            msg.style.color = '#b91c1c';
                        }
                    })
                    .catch(function() {
                        if (msg) {
                            msg.textContent = i18n.leadConnError || 'Error de conexión. Inténtalo de nuevo.';
                            msg.style.color = '#b91c1c';
                        }
                    });
            });
        }
    };

    /* ===== Support center search (extracted from inline shortcode script) ===== */
    var SupportSearch = {
        init: function() {
            var searchInput = document.getElementById('tap-support-search-input');
            var resultsBox = document.getElementById('tap-support-search-results');
            if (!searchInput || !resultsBox) return;
            var i18n = window.tapI18n || {};
            var timer = null;
            searchInput.addEventListener('input', function() {
                clearTimeout(timer);
                var q = searchInput.value.trim();
                if (q.length < 3) {
                    resultsBox.innerHTML = '';
                    resultsBox.style.display = 'none';
                    return;
                }
                timer = setTimeout(function() {
                    var fd = new FormData();
                    fd.append('action', 'tap_search_help');
                    fd.append('q', q);
                    fd.append('nonce', (window.tap_ajax || {}).nonce || '');
                    fetch((window.tap_ajax || {}).ajax_url || '/wp-admin/admin-ajax.php', { method: 'POST', body: fd })
                        .then(function(r) { return r.json(); })
                        .then(function(res) {
                            if (res.success && res.data.html) {
                                resultsBox.innerHTML = res.data.html;
                                resultsBox.style.display = 'block';
                            } else {
                                resultsBox.innerHTML = '<p class="tap-support-search-empty">' + (i18n.supportEmpty || 'No se encontraron resultados.') + '</p>';
                                resultsBox.style.display = 'block';
                            }
                        })
                        .catch(function() {
                            resultsBox.style.display = 'none';
                        });
                }, 300);
            });
            document.addEventListener('click', function(e) {
                if (!searchInput.contains(e.target) && !resultsBox.contains(e.target)) {
                    resultsBox.style.display = 'none';
                }
            });
        }
    };

    /* ===== Push subscribe button (extracted from inline shortcode script) ===== */
    var PushSubscribe = {
        init: function() {
            var btn = document.getElementById('tap-push-subscribe');
            var status = document.getElementById('tap-push-status');
            if (!btn) return;
            if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
                if (status) status.textContent = 'Tu navegador no soporta notificaciones push.';
                btn.disabled = true;
                return;
            }
            var swUrl = btn.getAttribute('data-sw-url') || '';
            var vapidPublic = btn.getAttribute('data-vapid') || '';
            if (!swUrl || !vapidPublic) return;
            function urlB64ToUint8Array(base64String) {
                var padding = '='.repeat((4 - base64String.length % 4) % 4);
                var base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
                var rawData = window.atob(base64);
                var outputArray = new Uint8Array(rawData.length);
                for (var i = 0; i < rawData.length; ++i) outputArray[i] = rawData.charCodeAt(i);
                return outputArray;
            }
            navigator.serviceWorker.register(swUrl).then(function(reg) {
                btn.addEventListener('click', function() {
                    Notification.requestPermission().then(function(perm) {
                        if (perm !== 'granted') { if (status) status.textContent = 'Permiso denegado.'; return; }
                        reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlB64ToUint8Array(vapidPublic) })
                        .then(function(sub) {
                            var json = sub.toJSON();
                            var fd = new FormData();
                            fd.append('action', 'tap_push_subscribe_client');
                            fd.append('endpoint', json.endpoint);
                            fd.append('p256dh', json.keys.p256dh);
                            fd.append('auth', json.keys.auth);
                            fd.append('nonce', (window.tapDash && window.tapDash.nonce) || (window.tapAgencyWizard && window.tapAgencyWizard.listingNonce) || '');
                            fetch((window.tapDash && window.tapDash.ajax_url) || '/wp-admin/admin-ajax.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                            .then(function() { if (status) status.textContent = 'Notificaciones activadas.'; btn.disabled = true; });
                        });
                    });
                });
            }).catch(function(e) { if (status) status.textContent = 'Error: ' + e.message; });
        }
    };

    $(document).on('change', '.tap-lang-select', function() {
        if (window.tapSetLang) window.tapSetLang(this.value);
    });
    $(document).on('change', '.tap-currency-select', function() {
        if (window.tapSetCurrency) window.tapSetCurrency(this.value);
    });

    if (typeof tap_ajax !== 'undefined') {
        tap.init();
        Lightbox.init('.tap-lightbox-trigger');

        Autocomplete.init();
        Favorites.init();
        Chat.init();
        Leads.init();
        SupportSearch.init();
        PushSubscribe.init();
    }
});

/* Global toast helper */
window.tapToast = function(msg, type) {
    var $t = jQuery('.tap-toast');
    if (!$t.length) {
        $t = jQuery('<div class="tap-toast"></div>').appendTo('body');
    }
    $t.removeClass('is-success is-error').addClass(type === 'error' ? 'is-error' : (type === 'success' ? 'is-success' : ''));
    $t.text(msg).addClass('show');
    clearTimeout(window._tapToastTimer);
    window._tapToastTimer = setTimeout(function() { $t.removeClass('show'); }, 2200);
};

/* Global accessible confirm (same modal language as the dashboard).
   dashboard.js replaces it with its own version when loaded. */
window.tapConfirm = window.tapConfirm || function (title, message, onAccept) {
    var overlay = document.createElement('div');
    overlay.className = 'tap-modal-overlay';
    overlay.setAttribute('role', 'presentation');
    overlay.innerHTML = '<div class="tap-modal" role="dialog" aria-modal="true" aria-labelledby="tap-public-modal-title">'
        + '<div class="tap-modal-head"><h3 class="tap-modal-title" id="tap-public-modal-title"></h3></div>'
        + '<div class="tap-modal-body"><p class="tap-modal-message"></p></div>'
        + '<div class="tap-modal-foot">'
        + '<button type="button" class="tap-btn tap-btn-sm" data-act="cancel"></button>'
        + '<button type="button" class="tap-btn tap-btn-sm tap-btn-primary" data-act="ok"></button>'
        + '</div></div>';
    overlay.querySelector('.tap-modal-title').textContent = title || '';
    overlay.querySelector('.tap-modal-message').textContent = message || '';
    var cancelBtn = overlay.querySelector('[data-act="cancel"]');
    var okBtn = overlay.querySelector('[data-act="ok"]');
    cancelBtn.textContent = (window.tapI18n && window.tapI18n.confirmNo) || 'Cancelar';
    okBtn.textContent = (window.tapI18n && window.tapI18n.confirmYes) || 'Confirmar';
    function close() {
        document.removeEventListener('keydown', onKey);
        if (overlay.parentNode) { overlay.parentNode.removeChild(overlay); }
    }
    function onKey(e) {
        if (e.key === 'Escape') { close(); }
    }
    overlay.addEventListener('click', function (e) {
        if (e.target === overlay) { close(); return; }
        var act = e.target.getAttribute('data-act');
        if (act === 'ok') { close(); onAccept(); }
        if (act === 'cancel') { close(); }
    });
    document.addEventListener('keydown', onKey);
    document.body.appendChild(overlay);
    okBtn.focus();
};

/* Opt-in QR for the referral widget: the external image is only requested
   after an explicit click (no automatic third-party request on page load). */
(function () {
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.tap-referral-qr-load');
        if (!btn) { return; }
        var src = btn.getAttribute('data-qr-src');
        if (!src || !btn.parentNode) { return; }
        var img = document.createElement('img');
        img.src = src;
        img.alt = btn.getAttribute('data-qr-alt') || '';
        img.width = 150;
        img.height = 150;
        img.loading = 'lazy';
        img.referrerPolicy = 'no-referrer';
        btn.parentNode.replaceChild(img, btn);
    });
})();

// Generic data-action handlers (CSP hardening: replaces inline onclick/onchange).
(function () {
    document.addEventListener('click', function (e) {
        var copy = e.target.closest('[data-tap-copy]');
        if (copy) {
            var text = copy.getAttribute('data-tap-copy') || '';
            if (copy.getAttribute('data-tap-copy-url') === 'current') { text = window.location.href; }
            var copiedLabel = copy.getAttribute('data-tap-copied') || 'Copiado';
            var done = function () {
                var old = copy.textContent;
                copy.textContent = copiedLabel;
                setTimeout(function () { copy.textContent = old; }, 1500);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done).catch(function () {});
            } else {
                var ta = document.createElement('textarea');
                ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
                document.body.appendChild(ta); ta.select();
                try { document.execCommand('copy'); done(); } catch (err) {}
                document.body.removeChild(ta);
            }
            return;
        }
        var printBtn = e.target.closest('[data-tap-print]');
        if (printBtn) { window.print(); return; }
        var scroll = e.target.closest('[data-tap-scroll-to]');
        if (scroll) {
            var target = document.querySelector(scroll.getAttribute('data-tap-scroll-to'));
            if (target) target.scrollIntoView({behavior:'smooth', block:'start'});
            return;
        }
        var sel = e.target.closest('[data-tap-select-all]');
        if (sel && sel.tagName === 'INPUT') { sel.select(); }
    });
    document.addEventListener('focusin', function (e) {
        var el = e.target;
        if (el && el.matches && el.matches('[data-tap-select-all]')) {
            try { el.select(); } catch (err) {}
        }
    });
    document.addEventListener('change', function (e) {
        var nav = e.target.closest('[data-tap-nav-select]');
        if (nav) {
            var url = nav.value;
            if (url) { window.location.href = url; }
            return;
        }
        var navBase = e.target.closest('[data-tap-nav-base]');
        if (navBase) {
            var v = navBase.value;
            var base = navBase.getAttribute('data-tap-nav-base') || '';
            if (v && base) { window.location.href = base + encodeURIComponent(v); }
        }
    });
})();

// Date range: keep checkout after check-in on every search form (the
// sidebar quick search and the search-results filters).
jQuery(function($) {
    $(document).on('change', 'input[name="check_in"]', function() {
        var v = $(this).val();
        if (!v) return;
        var $form = $(this).closest('form');
        var formId = $(this).attr('form') || ($form.attr('id') || '');
        var $out = $form.length
            ? $form.find('input[name="check_out"]')
            : $('input[name="check_out"][form="' + formId + '"]');
        if (!$out.length) return;
        var parts = v.split('-');
        var d = new Date(+parts[0], +parts[1] - 1, +parts[2]);
        d.setDate(d.getDate() + 1);
        var min = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        $out.attr('min', min);
        if ($out.val() && $out.val() < min) { $out.val(min); }
    });
});

// Accommodation archive: filters/sort/mobile toggle (CSP hardening; view toggle handled by public-map.js).
jQuery(function($) {
    // Search results page: auto-apply the sort and the grid/list view.
    var $searchForm = $('#tap-search-filter-form');
    if ($searchForm.length) {
        $('#tap-search-sort').on('change', function() {
            $searchForm.trigger('submit');
        });
        $searchForm.on('submit', function() {
            var $btn = $searchForm.find('.tap-sf-search-submit');
            if ($btn.prop('disabled')) return;
            $btn.prop('disabled', true).text((window.tapI18n && tapI18n.searching) || 'Buscando…');
            $('#tap-search-results').attr('aria-busy', 'true');
            setTimeout(function() {
                $btn.prop('disabled', false);
                $('#tap-search-results').removeAttr('aria-busy');
            }, 8000);
        });
        $(document).on('click', '[data-role="share-search"]', function() {
            var $label = $(this).find('span');
            var old = $label.text();
            var done = function() {
                $label.text((window.tapI18n && tapI18n.linkCopied) || 'Enlace copiado ✓');
                setTimeout(function() { $label.text(old); }, 1800);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(window.location.href).then(done).catch(function() {});
            }
        });
        $('#tap-search-per-page').on('change', function() {
            $searchForm.trigger('submit');
        });

        // Recent keyword searches (localStorage, max 5).
        var RECENT_KEY = 'tap-recent-searches';
        var readRecent = function() {
            try {
                var v = JSON.parse(localStorage.getItem(RECENT_KEY) || '[]');
                return Array.isArray(v) ? v.filter(function(x) { return typeof x === 'string' && x; }).slice(0, 5) : [];
            } catch (e) { return []; }
        };
        var renderRecent = function() {
            var items = readRecent();
            var $box = $('#tap-search-recent .tap-search-recent-chips');
            if (!$box.length) return;
            $box.empty();
            items.forEach(function(kw) {
                $('<button type="button" class="tap-search-recent-chip">').text(kw).attr('data-keyword', kw).appendTo($box);
            });
            $('#tap-search-recent').prop('hidden', items.length === 0);
        };
        renderRecent();
        $(document).on('click', '.tap-search-recent-chip', function() {
            $('#tap-search-keyword').val($(this).attr('data-keyword') || '');
            $searchForm.trigger('submit');
        });
        $(document).on('click', '.tap-search-recent-clear', function() {
            try { localStorage.removeItem(RECENT_KEY); } catch (e) {}
            renderRecent();
        });
        $searchForm.on('submit', function() {
            var kw = $.trim($('#tap-search-keyword').val() || '');
            if (!kw) return;
            var items = readRecent().filter(function(x) { return x.toLowerCase() !== kw.toLowerCase(); });
            items.unshift(kw);
            try { localStorage.setItem(RECENT_KEY, JSON.stringify(items.slice(0, 5))); } catch (e) {}
        });

        $(document).on('click', '.tap-search-view-btn', function() {
            var view = $(this).attr('data-view') === 'list' ? 'list' : 'grid';
            $('.tap-search-view-btn').removeClass('active').attr('aria-pressed', 'false');
            $(this).addClass('active').attr('aria-pressed', 'true');
            $('.tap-search-results').toggleClass('is-list', view === 'list');
            $searchForm.find('input[name="view"]').val(view);
        });
    }
});

jQuery(function($) {
    // Collapsible filter panels (listing archives + search results).
    $(document).on('click', '[data-tap-toggle]', function() {
        var sel = $(this).attr('data-tap-toggle');
        var $target = $(sel);
        if (!$target.length) return;
        var open = $target.toggleClass('is-open').hasClass('is-open');
        $(this).attr('aria-expanded', open ? 'true' : 'false');
    });

    var $form = $('#tap-filter-form');
    if (!$form.length) return;

    $('.tap-sort-select').on('change', function() {
        $form.trigger('submit');
    });

    var filterTimer;
    $form.on('change', 'select, input[type="date"], input[type="number"], input[type="checkbox"], input[type="radio"]', function() {
        clearTimeout(filterTimer);
        filterTimer = setTimeout(function() { $form.trigger('submit'); }, 500);
    });

    // Grid/list view toggle (map view is handled by public-map.js).
    $(document).on('click', '.tap-listing-archive .tap-view-btn[data-view]', function() {
        var view = $(this).attr('data-view');
        if (view !== 'grid' && view !== 'list') return;
        $('.tap-listing-archive .tap-view-btn').removeClass('active').attr('aria-pressed', 'false');
        $(this).addClass('active').attr('aria-pressed', 'true');
        $('.tap-listing-archive .tap-listing-archive-grid').toggleClass('tap-archive-list', view === 'list').show();
        $('#tap-map-wrap').hide();
        $('#tap-filter-form input[name="view"]').val(view);
    });

    // Star pills: keep the visual state in sync even without CSS :has().
    $form.on('change', 'input[name="stars"]', function() {
        $('.tap-filter-star-opt').removeClass('is-active');
        $(this).closest('.tap-filter-star-opt').addClass('is-active');
    });

});

