/* TAP agency back-office wizard.
 * Plain JS, no jQuery dependency. Provides:
 *   - toasts, confirm dialogs and busy buttons
 *   - listing / policies / room form submission over ajax
 *   - bed builder, number steppers, accordions and char counters
 *   - the Media Library image uploader (drag & drop, paste, URL fallback)
 *   - explicit publish / unpublish
 * Exposes window.TapWizard so the calendar view reuses the same helpers.
 */
(function (window, document) {
    'use strict';

    var cfg = window.tapAgencyWizard || {};
    var i18n = cfg.i18n || {};

    function qs(sel, root) { return (root || document).querySelector(sel); }
    function qsa(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
    function on(el, ev, fn) { if (el) { el.addEventListener(ev, fn); } }

    function escapeHtml(value) {
        var d = document.createElement('div');
        d.textContent = value == null ? '' : String(value);
        return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function t(key, fallback) {
        return i18n[key] != null ? i18n[key] : fallback;
    }

    /* cfg.stepUrl is a base URL string ("…?id=N&step=") localized by PHP,
     * not a function; navigate with stepUrl(n). */
    function stepUrl(step) {
        return (cfg.stepUrl || '') + step;
    }

    /* ── unsaved changes guard ──────────────────────────────────────── */

    var tapDirty = false;

    function markDirty() { tapDirty = true; }
    function clearDirty() { tapDirty = false; }

    /* All in-app navigations go through here so a successful save never
     * triggers the beforeunload prompt for the form that was just saved. */
    function navigate(url) {
        clearDirty();
        window.location.href = url;
    }

    function money(value) {
        var num = parseFloat(value || 0);
        var dec = cfg.decimals != null ? parseInt(cfg.decimals, 10) : 2;
        return (cfg.currency || '') + num.toFixed(dec);
    }

    /* ── toasts ──────────────────────────────────────────────────────── */

    var toastTimer = null;

    function toast(message, type) {
        var el = qs('.tap-toast');
        if (!el) {
            el = document.createElement('div');
            el.className = 'tap-toast';
            document.body.appendChild(el);
        }
        el.className = 'tap-toast' + (type ? ' tap-toast-' + type : '');
        el.textContent = message;
        /* force reflow so the transition replays on repeated messages */
        void el.offsetWidth;
        el.classList.add('show');
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(function () {
            el.classList.remove('show');
        }, type === 'error' ? 5200 : 3200);
    }

    /* ── busy buttons ────────────────────────────────────────────────── */

    function setBusy(button, busy) {
        if (!button) { return; }
        if (busy) {
            if (!button.dataset.busyLabel) {
                button.dataset.busyLabel = button.textContent;
            }
            button.classList.add('is-busy');
            button.disabled = true;
        } else {
            button.classList.remove('is-busy');
            button.disabled = false;
        }
    }

    /* ── confirm dialog ──────────────────────────────────────────────── */

    var openOverlay = null;

    function closeOverlay() {
        if (!openOverlay) { return; }
        if (openOverlay.parentNode) {
            openOverlay.parentNode.removeChild(openOverlay);
        }
        openOverlay = null;
        document.removeEventListener('keydown', onOverlayKey);
    }

    function onOverlayKey(ev) {
        if (ev.key === 'Escape' && openOverlay) {
            ev.preventDefault();
            var cancel = openOverlay.querySelector('[data-modal-cancel]');
            closeOverlay();
            if (cancel) { cancel.focus(); }
        }
    }

    /**
     * Promise based confirm. onConfirm returning false keeps the dialog open,
     * which is what the room delete needs while the ajax call is in flight.
     */
    function confirmDialog(opts) {
        var settings = opts || {};
        return new Promise(function (resolve) {
            closeOverlay();

            var overlay = document.createElement('div');
            overlay.className = 'tap-modal-overlay';
            overlay.innerHTML =
                '<div class="tap-modal" role="dialog" aria-modal="true" aria-labelledby="tap-modal-title">' +
                    '<div class="tap-modal-head">' +
                        '<h3 class="tap-modal-title" id="tap-modal-title">' + escapeHtml(settings.title || t('confirm', 'Confirmar')) + '</h3>' +
                        (settings.subtitle ? '<p class="tap-modal-sub">' + escapeHtml(settings.subtitle) + '</p>' : '') +
                    '</div>' +
                    '<div class="tap-modal-foot">' +
                        '<button type="button" class="tap-btn tap-btn-sm" data-modal-cancel>' + escapeHtml(settings.cancelText || t('cancel', 'Cancelar')) + '</button>' +
                        '<button type="button" class="tap-btn tap-btn-sm ' + (settings.danger ? 'tap-btn-danger' : 'tap-btn-primary') + '" data-modal-ok>' + escapeHtml(settings.okText || t('confirm', 'Confirmar')) + '</button>' +
                    '</div>' +
                '</div>';

            var okBtn = qs('[data-modal-ok]', overlay);
            var cancelBtn = qs('[data-modal-cancel]', overlay);

            on(overlay, 'click', function (ev) {
                if (ev.target === overlay) {
                    closeOverlay();
                    resolve(false);
                }
            });
            on(cancelBtn, 'click', function () {
                closeOverlay();
                resolve(false);
            });
            on(okBtn, 'click', function () {
                var outcome = settings.onConfirm ? settings.onConfirm(okBtn) : true;
                if (outcome && typeof outcome.then === 'function') {
                    outcome.then(function (result) {
                        if (result === false) { return; }
                        closeOverlay();
                        resolve(true);
                    });
                    return;
                }
                if (outcome === false) { return; }
                closeOverlay();
                resolve(true);
            });

            document.body.appendChild(overlay);
            openOverlay = overlay;
            document.addEventListener('keydown', onOverlayKey);
            okBtn.focus();
        });
    }

    /* ── generic form modal ──────────────────────────────────────────── */

    /**
     * Renders a small form inside the shared modal shell.
     * fields: [{name, label, type: text|number|select|date, value, placeholder,
     *           min, max, step, options:[{value,label}], hint}]
     * Resolves with a {name: value} map, or null when dismissed.
     * A field named "__clear" resolves {__clear:true} instead.
     */
    function formModal(opts) {
        var settings = opts || {};
        return new Promise(function (resolve) {
            closeOverlay();

            var fields = settings.fields || [];
            var body = '';
            fields.forEach(function (field) {
                var id = 'tap-fm-' + field.name;
                var control;
                if (field.type === 'select') {
                    control = '<select class="tap-field-input" id="' + escapeHtml(id) + '" name="' + escapeHtml(field.name) + '">';
                    (field.options || []).forEach(function (opt) {
                        control += '<option value="' + escapeHtml(opt.value) + '"' +
                            (String(opt.value) === String(field.value) ? ' selected' : '') + '>' +
                            escapeHtml(opt.label) + '</option>';
                    });
                    control += '</select>';
                } else if (field.type === 'textarea') {
                    control = '<textarea class="tap-field-input" id="' + escapeHtml(id) + '" name="' + escapeHtml(field.name) +
                        '" rows="3" placeholder="' + escapeHtml(field.placeholder || '') + '">' + escapeHtml(field.value || '') + '</textarea>';
                } else {
                    control = '<input type="' + escapeHtml(field.type || 'text') + '" class="tap-field-input" id="' + escapeHtml(id) +
                        '" name="' + escapeHtml(field.name) + '" value="' + escapeHtml(field.value == null ? '' : field.value) + '"' +
                        (field.placeholder ? ' placeholder="' + escapeHtml(field.placeholder) + '"' : '') +
                        (field.min != null ? ' min="' + escapeHtml(field.min) + '"' : '') +
                        (field.max != null ? ' max="' + escapeHtml(field.max) + '"' : '') +
                        (field.step != null ? ' step="' + escapeHtml(field.step) + '"' : '') +
                        (field.inputmode ? ' inputmode="' + escapeHtml(field.inputmode) + '"' : '') +
                        (field.autofocus ? ' autofocus' : '') + '>';
                }
                body += '<div class="tap-field' + (field.wide ? ' tap-span-2' : '') + '">' +
                    '<label for="' + escapeHtml(id) + '">' + escapeHtml(field.label || '') + '</label>' + control +
                    (field.hint ? '<span class="tap-field-hint">' + escapeHtml(field.hint) + '</span>' : '') +
                    '</div>';
            });

            var overlay = document.createElement('div');
            overlay.className = 'tap-modal-overlay';
            overlay.innerHTML =
                '<form class="tap-modal tap-modal-form" role="dialog" aria-modal="true" aria-labelledby="tap-fm-title">' +
                    '<div class="tap-modal-head">' +
                        '<h3 class="tap-modal-title" id="tap-fm-title">' + escapeHtml(settings.title || '') + '</h3>' +
                        (settings.subtitle ? '<p class="tap-modal-sub">' + escapeHtml(settings.subtitle) + '</p>' : '') +
                    '</div>' +
                    '<div class="tap-modal-body"><div class="tap-form-grid">' + body + '</div></div>' +
                    '<p class="tap-form-msg" role="status" aria-live="polite"></p>' +
                    '<div class="tap-modal-foot">' +
                        (settings.extraLabel
                            ? '<button type="button" class="tap-btn tap-btn-sm tap-btn-danger tap-modal-extra">' + escapeHtml(settings.extraLabel) + '</button>'
                            : '') +
                        '<button type="button" class="tap-btn tap-btn-sm" data-modal-cancel>' + escapeHtml(settings.cancelText || t('cancel', 'Cancelar')) + '</button>' +
                        '<button type="submit" class="tap-btn tap-btn-sm ' + (settings.danger ? 'tap-btn-danger' : 'tap-btn-primary') + '">' + escapeHtml(settings.okText || t('save', 'Guardar')) + '</button>' +
                    '</div>' +
                '</form>';

            var form = qs('form', overlay);
            var finish = function (result) {
                closeOverlay();
                resolve(result);
            };

            on(overlay, 'click', function (ev) {
                if (ev.target === overlay) { finish(null); }
            });
            on(qs('[data-modal-cancel]', overlay), 'click', function () { finish(null); });

            var extra = qs('.tap-modal-extra', overlay);
            if (extra) {
                on(extra, 'click', function () { finish({ __clear: true }); });
            }

            on(form, 'submit', function (ev) {
                ev.preventDefault();
                if (!form.reportValidity()) { return; }
                var values = {};
                qsa('[name]', form).forEach(function (el) {
                    values[el.name] = el.value;
                });
                finish(values);
            });

            document.body.appendChild(overlay);
            openOverlay = overlay;
            document.addEventListener('keydown', onOverlayKey);

            var first = qs('.tap-modal-extra', overlay) ? qs('.tap-modal-extra', overlay) : qs('[data-modal-cancel]', overlay);
            if (first) { first.focus(); }
            var auto = qs('[autofocus]', form);
            if (auto) { auto.focus(); }
        });
    }

    /* ── ajax ────────────────────────────────────────────────────────── */

    function post(action, formData, nonce) {
        var fd = formData instanceof FormData ? formData : new FormData();
        fd.append('action', action);
        fd.set('nonce', nonce);
        return window.fetch(cfg.ajaxUrl, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        }).then(function (res) {
            return res.json();
        });
    }

    function formMessage(form, message, isError) {
        var box = qs('.tap-form-msg', form) || qs('.tap-ac-msg', form);
        if (!box) {
            return;
        }
        box.textContent = message || '';
        box.classList.toggle('is-error', !!isError);
    }

    /* ── bed builder ─────────────────────────────────────────────────── */

    function bedRowHtml(type, count) {
        var options = '';
        Object.keys(cfg.bedTypes || {}).forEach(function (key) {
            options += '<option value="' + escapeHtml(key) + '"' + (key === type ? ' selected' : '') + '>' + escapeHtml(cfg.bedTypes[key]) + '</option>';
        });
        return '<div class="tap-bed-row">' +
            '<select class="tap-bed-type" aria-label="' + escapeHtml(t('bedType', 'Tipo de cama')) + '">' + options + '</select>' +
            '<input type="number" class="tap-bed-count tap-num-input" min="1" step="1" value="' + (parseInt(count, 10) || 1) + '" aria-label="' + escapeHtml(t('bedCount', 'Cantidad')) + '">' +
            '<button type="button" class="tap-bed-remove" aria-label="' + escapeHtml(t('removeBed', 'Quitar cama')) + '">&times;</button>' +
        '</div>';
    }

    function bindBedBuilder(scope) {
        var form = scope.classList && scope.classList.contains('tap-manage-form') ? scope : qs('.tap-manage-form', scope);
        if (!form) { return; }
        var rows = qs('.tap-beds-rows', form);
        var json = qs('.tap-beds-json', form);
        var add = qs('.tap-bed-add', form);
        if (!rows) { return; }

        on(add, 'click', function () {
            rows.insertAdjacentHTML('beforeend', bedRowHtml('double', 1));
            var last = qs('.tap-bed-row:last-child .tap-bed-type', rows);
            if (last) { last.focus(); }
            serialize();
        });

        on(rows, 'click', function (ev) {
            var btn = ev.target.closest ? ev.target.closest('.tap-bed-remove') : null;
            if (btn) {
                btn.closest('.tap-bed-row').remove();
                serialize();
            }
        });

        on(rows, 'change', function () { serialize(); });

        function serialize() {
            var list = [];
            qsa('.tap-bed-row', rows).forEach(function (row) {
                var bedType = qs('.tap-bed-type', row);
                var bedCount = qs('.tap-bed-count', row);
                var amount = parseInt(bedCount ? bedCount.value : 0, 10) || 0;
                if (bedType && amount > 0) {
                    list.push({ type: bedType.value, count: amount });
                }
            });
            if (json) { json.value = JSON.stringify(list); }
            form.dispatchEvent(new CustomEvent('tap:beds', { bubbles: true, detail: list }));
        }

        on(form, 'submit', serialize);
        serialize();
    }

    /* ── image uploader ──────────────────────────────────────────────── */

    function initUploader(root) {
        if (!root || root.dataset.tapReady === '1') { return; }
        root.dataset.tapReady = '1';

        var grid = qs('.tap-uploader-grid', root);
        var drop = qs('.tap-uploader-drop', root);
        var fileInput = qs('input[type="file"]', root);
        var status = qs('.tap-uploader-progress', root);
        var mainInput = qs('[data-role="main-id"]', root);
        var galleryInput = qs('[data-role="gallery-ids"]', root);
        var mainUrl = qs('[data-role="main-url"]', root);
        var galleryUrls = qs('[data-role="gallery-urls"]', root);
        var urlWrap = qs('.tap-uploader-url-wrap', root);
        var urlInput = qs('.tap-uploader-url', root);
        var urlToggle = qs('.tap-uploader-url-toggle', root);
        var urlAdd = qs('.tap-uploader-url-add', root);
        var libraryBtn = qs('.tap-uploader-library-toggle', root);
        var libraryPanel = qs('.tap-uploader-library', root);
        var libraryGrid = qs('.tap-uploader-library-grid', root);
        var postId = root.dataset.postId || '0';
        var parentId = root.dataset.parentId || postId;
        var postType = root.dataset.postType || '';
        var maxBytes = parseInt(root.dataset.maxBytes || cfg.maxUploadBytes || 0, 10);
        var items = [];

        try {
            items = JSON.parse(root.dataset.initial || '[]');
        } catch (err) {
            items = [];
        }
        if (!Array.isArray(items)) { items = []; }

        function setStatus(message, isError) {
            if (!status) { return; }
            status.textContent = message || '';
            status.classList.toggle('is-error', !!isError);
        }

        function syncInputs() {
            var ids = items.filter(function (item) { return item.id; });
            var urls = items.filter(function (item) { return item.url; });
            var firstIsId = items.length > 0 && !!items[0].id;
            var nameMain = mainInput ? mainInput.dataset.name : '';
            var nameGallery = galleryInput ? galleryInput.dataset.name : '';
            var nameMainUrl = mainUrl ? mainUrl.dataset.name : '';
            var nameGalleryUrls = galleryUrls ? galleryUrls.dataset.name : '';

            function setField(el, name, value) {
                if (!el) { return; }
                if ('' === value) { el.value = ''; el.removeAttribute('name'); }
                else { el.value = value; el.setAttribute('name', name); }
            }

            // The first item owns the "main" slot. The other source still goes
            // into its gallery field, so mixed uploads + URLs are not lost.
            if (firstIsId) {
                setField(mainInput, nameMain, ids.length ? ids[0].id : '');
                setField(galleryInput, nameGallery, ids.slice(1).map(function (i) { return i.id; }).join(','));
                setField(mainUrl, nameMainUrl, '');
                setField(galleryUrls, nameGalleryUrls, urls.map(function (i) { return i.url; }).join('\n'));
            } else if (items.length) {
                setField(mainUrl, nameMainUrl, urls.length ? urls[0].url : '');
                setField(galleryUrls, nameGalleryUrls, urls.slice(1).map(function (i) { return i.url; }).join('\n'));
                setField(mainInput, nameMain, '');
                setField(galleryInput, nameGallery, ids.map(function (i) { return i.id; }).join(','));
            } else {
                [mainInput, galleryInput, mainUrl, galleryUrls].forEach(function (el) {
                    if (el) { el.value = ''; el.removeAttribute('name'); }
                });
            }
        }

        function render() {
            if (!grid) { return; }
            grid.innerHTML = '';
            items.forEach(function (item, index) {
                var figure = document.createElement('figure');
                figure.className = 'tap-uploader-item' + (index === 0 ? ' is-main' : '');
                figure.setAttribute('draggable', 'true');
                figure.innerHTML =
                    '<img src="' + escapeHtml(item.thumb || item.url) + '" alt="' + escapeHtml(item.alt || '') + '" loading="lazy">' +
                    (index === 0 ? '<span class="tap-uploader-main-flag">' + escapeHtml(t('main', 'Principal')) + '</span>' : '') +
                    '<figcaption class="tap-uploader-item-tools">' +
                        '<button type="button" class="tap-uploader-main" title="' + escapeHtml(t('setMain', 'Usar como foto principal')) + '" aria-label="' + escapeHtml(t('setMain', 'Usar como foto principal')) + '">&#9733;</button>' +
                        '<button type="button" class="tap-uploader-del" title="' + escapeHtml(t('removeImage', 'Quitar imagen')) + '" aria-label="' + escapeHtml(t('removeImage', 'Quitar imagen')) + '">&times;</button>' +
                        (item.id
                            ? '<input type="text" class="tap-uploader-alt" value="' + escapeHtml(item.alt || '') + '" placeholder="' + escapeHtml(t('altText', 'Texto alternativo')) + '" aria-label="' + escapeHtml(t('altText', 'Texto alternativo')) + '">' +
                              '<button type="button" class="tap-uploader-delete-file" title="' + escapeHtml(t('deleteFile', 'Borrar archivo')) + '">&#128465;</button>'
                            : '') +
                    '</figcaption>';
                on(qs('.tap-uploader-main', figure), 'click', function () {
                    if (index === 0) { return; }
                    var picked = items.splice(index, 1)[0];
                    items.unshift(picked);
                    syncInputs();
                    render();
                });
                on(qs('.tap-uploader-del', figure), 'click', function () {
                    items.splice(index, 1);
                    syncInputs();
                    render();
                    setStatus('');
                });
                var altField = qs('.tap-uploader-alt', figure);
                if (altField) {
                    on(altField, 'change', function () {
                        item.alt = altField.value;
                        var fd = new FormData();
                        fd.append('attachment_id', item.id);
                        fd.append('alt', item.alt);
                        post('tap_agency_media_update', fd, cfg.uploadNonce || '')
                            .then(function (json) { toast((json && json.data && json.data.message) || t('saved', 'Guardado.'), 'success'); })
                            .catch(function () { toast(t('networkError', 'Error de conexión.'), 'error'); });
                    });
                }
                var deleteFile = qs('.tap-uploader-delete-file', figure);
                if (deleteFile) {
                    on(deleteFile, 'click', function () {
                        confirmDialog({
                            title: t('deleteFile', 'Borrar archivo'),
                            subtitle: t('deleteFileSub', 'Se eliminará también de la biblioteca de la agencia.'),
                            okText: t('delete', 'Eliminar'),
                            danger: true,
                            onConfirm: function () {
                                var fd = new FormData();
                                fd.append('attachment_id', item.id);
                                return post('tap_agency_media_delete', fd, cfg.uploadNonce || '').then(function (json) {
                                    if (!json || !json.success) {
                                        toast((json && json.data && json.data.message) || t('error', 'Error'), 'error');
                                        return false;
                                    }
                                    items.splice(index, 1);
                                    syncInputs();
                                    render();
                                    toast(json.data.message || t('deleted', 'Eliminado.'), 'success');
                                    return true;
                                });
                            }
                        });
                    });
                }
                on(figure, 'dragstart', function (ev) {
                    ev.dataTransfer.setData('text/plain', String(index));
                    figure.classList.add('is-dragging');
                });
                on(figure, 'dragend', function () { figure.classList.remove('is-dragging'); });
                on(figure, 'dragover', function (ev) { ev.preventDefault(); });
                on(figure, 'drop', function (ev) {
                    ev.preventDefault();
                    var from = parseInt(ev.dataTransfer.getData('text/plain'), 10);
                    if (isNaN(from) || from === index) { return; }
                    var moved = items.splice(from, 1)[0];
                    items.splice(index, 0, moved);
                    syncInputs();
                    render();
                });
                grid.appendChild(figure);
            });
            syncInputs();
        }

        function fail(message) {
            setStatus(message, true);
            toast(message, 'error');
        }

        function uploadOne(file) {
            if (!/^image\//i.test(file.type || '')) {
                fail(file.name + ': ' + t('badType', 'solo se permiten imágenes.'));
                return Promise.resolve(false);
            }
            if (maxBytes && file.size > maxBytes) {
                fail(file.name + ': ' + t('tooBig', 'la imagen supera el tamaño máximo.'));
                return Promise.resolve(false);
            }
            var fd = new FormData();
            fd.append('file', file);
            fd.append('action', 'tap_agency_upload_image');
            fd.append('nonce', cfg.uploadNonce || '');
            fd.append('listing_id', postId);
            if (postType) { fd.append('listing_type', postType); }
            if (parentId && parentId !== postId) { fd.append('parent_id', parentId); }

            return new Promise(function (resolve) {
                var xhr = new XMLHttpRequest();
                xhr.open('POST', cfg.ajaxUrl, true);
                xhr.upload.addEventListener('progress', function (ev) {
                    if (!ev.lengthComputable) { return; }
                    setStatus(t('uploading', 'Subiendo') + ' ' + file.name + ' ' + Math.round((ev.loaded / ev.total) * 100) + '%');
                });
                xhr.onload = function () {
                    var payload = null;
                    try { payload = JSON.parse(xhr.responseText); } catch (err) { payload = null; }
                    if (!payload || !payload.success) {
                        fail((payload && payload.data && payload.data.message) || t('uploadFailed', 'No se pudo subir la imagen.'));
                        resolve(false);
                        return;
                    }
                    items.push({
                        id: payload.data.attachment_id,
                        url: payload.data.url,
                        thumb: payload.data.thumb || payload.data.url
                    });
                    render();
                    resolve(true);
                };
                xhr.onerror = function () {
                    fail(t('networkError', 'Error de conexión.'));
                    resolve(false);
                };
                xhr.send(fd);
            });
        }

        function uploadQueue(files) {
            var list = Array.prototype.slice.call(files || []);
            if (!list.length) { return; }
            var total = list.length;
            var done = 0;
            var ok = 0;
            var chain = Promise.resolve();
            list.forEach(function (file) {
                chain = chain.then(function () {
                    return uploadOne(file).then(function (success) {
                        done += 1;
                        if (!success) { return; }
                        ok += 1;
                        setStatus(t('uploadingDone', 'Subiendo') + ' ' + done + '/' + total);
                    });
                });
            });
            chain.then(function () {
                if (!ok) { return; }
                setStatus(t('uploadedCount', '') + ' ' + ok + '/' + total);
                window.setTimeout(function () {
                    if (status && status.textContent.indexOf('/' + total) > -1) {
                        setStatus('');
                    }
                }, 4000);
                toast(ok === 1 ? t('uploadedOne', 'Imagen subida.') : t('uploaded', 'Imágenes subidas.'), 'success');
            });
        }

        on(fileInput, 'change', function () {
            uploadQueue(fileInput.files);
            fileInput.value = '';
        });

        if (drop) {
            on(drop, 'click', function () { if (fileInput) { fileInput.click(); } });
            on(drop, 'keydown', function (ev) {
                if (ev.key === 'Enter' || ev.key === ' ') {
                    ev.preventDefault();
                    if (fileInput) { fileInput.click(); }
                }
            });
            ['dragenter', 'dragover'].forEach(function (type) {
                on(drop, type, function (ev) {
                    ev.preventDefault();
                    drop.classList.add('is-over');
                });
            });
            ['dragleave', 'drop'].forEach(function (type) {
                on(drop, type, function (ev) {
                    ev.preventDefault();
                    drop.classList.remove('is-over');
                });
            });
            on(drop, 'drop', function (ev) {
                uploadQueue(ev.dataTransfer && ev.dataTransfer.files);
            });
            on(drop, 'paste', function (ev) {
                var clip = ev.clipboardData;
                if (!clip) { return; }
                uploadQueue(clip.files);
            });
        }

        on(urlToggle, 'click', function () {
            if (!urlWrap) { return; }
            var open = urlWrap.classList.toggle('is-open');
            if (open && urlInput) { urlInput.focus(); }
        });

        function addUrl() {
            var value = urlInput ? urlInput.value.trim() : '';
            if (!value) { return; }
            items.push({ id: 0, url: value, thumb: value });
            if (urlInput) { urlInput.value = ''; }
            render();
            toast(t('added', 'Imagen añadida.'), 'success');
        }

        on(urlAdd, 'click', addUrl);
        on(urlInput, 'keydown', function (ev) {
            if (ev.key === 'Enter') {
                ev.preventDefault();
                addUrl();
            }
        });

        function loadLibrary() {
            if (!libraryGrid) { return; }
            setStatus(t('loadingLibrary', 'Cargando biblioteca…'));
            post('tap_agency_media_library', new FormData(), cfg.uploadNonce || '')
                .then(function (json) {
                    setStatus('');
                    if (!json || !json.success) {
                        toast((json && json.data && json.data.message) || t('error', 'Error'), 'error');
                        return;
                    }
                    libraryGrid.innerHTML = '';
                    (json.data.items || []).forEach(function (media) {
                        var cell = document.createElement('div');
                        cell.className = 'tap-uploader-library-item';
                        cell.innerHTML =
                            '<img src="' + escapeHtml(media.thumb || media.url) + '" alt="' + escapeHtml(media.alt || '') + '" loading="lazy">' +
                            '<button type="button" class="tap-uploader-library-add">' + escapeHtml(t('add', 'Añadir')) + '</button>';
                        on(qs('.tap-uploader-library-add', cell), 'click', function () {
                            if (items.some(function (i) { return i.id === media.id; })) {
                                toast(t('alreadyAdded', 'Esta imagen ya está en el listado.'), 'error');
                                return;
                            }
                            items.push({ id: media.id, url: media.url, thumb: media.thumb, alt: media.alt || '' });
                            render();
                            if (libraryPanel) { libraryPanel.hidden = true; }
                            toast(t('added', 'Imagen añadida.'), 'success');
                        });
                        libraryGrid.appendChild(cell);
                    });
                })
                .catch(function () { setStatus(''); toast(t('networkError', 'Error de conexión.'), 'error'); });
        }

        on(libraryBtn, 'click', function () {
            if (!libraryPanel) { return; }
            var open = libraryPanel.hidden;
            libraryPanel.hidden = !open;
            if (open) { loadLibrary(); }
        });
        on(qs('.tap-uploader-library-close', root), 'click', function () {
            if (libraryPanel) { libraryPanel.hidden = true; }
        });

        render();
    }

    /* ── accordions, steppers, counters ──────────────────────────────── */

    function initGroups() {
        qsa('.tap-group-head').forEach(function (head) {
            on(head, 'click', function (ev) {
                /* Ignore clicks on nested controls, but not on the head itself
                   (the head is a button, so closest() would always match). */
                var inner = ev.target !== head && ev.target.closest
                    ? ev.target.closest('a, button, input, select, textarea')
                    : null;
                if (inner && inner !== head) { return; }
                var group = head.closest('.tap-group');
                if (!group) { return; }
                var open = group.classList.toggle('is-open');
                head.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        });
    }

    /**
     * Existing units collapse to their summary card so the page stays readable;
     * the "add unit" form only appears when it is asked for.
     */
    function initUnitCards() {
        var forms = qsa('.tap-room-form[data-room]:not([data-new])');
        var collapse = forms.length > 1;
        forms.forEach(function (form) {
            var body = qs('.tap-unit-card-body', form);
            var toggle = qs('.tap-unit-toggle', form);
            if (!body || !toggle) { return; }
            var setOpen = function (open) {
                body.hidden = !open;
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            };
            if (collapse) { setOpen(false); }
            on(toggle, 'click', function () {
                setOpen(body.hidden);
            });
        });

        qsa('[data-role="show-new-room"]').forEach(function (btn) {
            on(btn, 'click', function () {
                var target = document.getElementById(btn.getAttribute('aria-controls') || '');
                if (!target) { return; }
                target.hidden = false;
                btn.setAttribute('aria-expanded', 'true');
                var first = qs('input[name="title"]', target);
                if (first) { first.focus(); }
            });
        });
    }

    function initSteppers() {
        qsa('.tap-number-row').forEach(function (row) {
            var input = qs('input', row);
            if (!input) { return; }
            qsa('[data-step]', row).forEach(function (btn) {
                on(btn, 'click', function () {
                    var step = parseFloat(btn.dataset.step) || 1;
                    var min = input.min === '' ? -Infinity : parseFloat(input.min);
                    var max = input.max === '' ? Infinity : parseFloat(input.max);
                    var next = (parseFloat(input.value) || min || 0) + step;
                    if (next < min) { next = min; }
                    if (next > max) { next = max; }
                    input.value = next;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                });
            });
        });
    }

    function initCounters() {
        qsa('[data-count-for]').forEach(function (counter) {
            var input = document.getElementById(counter.dataset.countFor) || qs('[name="' + counter.dataset.countFor + '"]');
            if (!input) { return; }
            var max = parseInt(counter.dataset.countMax || input.maxLength || 0, 10);
            var update = function () {
                var used = (input.value || '').length;
                counter.textContent = max ? used + '/' + max : String(used);
                counter.classList.toggle('is-near', !!max && used > max * 0.9);
            };
            on(input, 'input', update);
            update();
        });
    }

    /* ── forms ───────────────────────────────────────────────────────── */

    /**
     * The wizard footer lives outside the form and submits it through the
     * `form` attribute, so the busy state has to find that button too.
     */
    function formSubmitter(form, submitter) {
        if (submitter && submitter.form === form) { return submitter; }
        var inner = qs('[type="submit"]', form);
        if (inner) { return inner; }
        if (!form.id) { return null; }
        return qs('button[form="' + form.id + '"][type="submit"], input[form="' + form.id + '"][type="submit"]');
    }

    function submitListing(form, submitter) {
        var button = formSubmitter(form, submitter);
        // Generic client-side validation: block submit if any field is invalid.
        var invalid = false;
        qsa('input, select, textarea', form).forEach(function (inp) {
            if (inp.type === 'hidden') { return; }
            var v = (inp.value || '').trim();
            var msg = '';
            if (inp.hasAttribute('required') && '' === v) { msg = 'Requerido.'; }
            else if (inp.type === 'email' && v && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) { msg = 'Email inválido.'; }
            else if (inp.type === 'url' && v && !/^https?:\/\//i.test(v)) { msg = 'URL inválida.'; }
            else if (inp.type === 'number') {
                if (v && isNaN(Number(v))) { msg = 'Debe ser numérico.'; }
                else {
                    var mn = inp.getAttribute('min'), mx = inp.getAttribute('max');
                    if (mn !== null && v && Number(v) < Number(mn)) { msg = 'Mínimo ' + mn + '.'; }
                    if (mx !== null && v && Number(v) > Number(mx)) { msg = 'Máximo ' + mx + '.'; }
                }
            }
            if (msg) {
                invalid = true;
                // show under field
                var field = inp.closest ? inp.closest('.tap-field') : null;
                var span = field ? field.querySelector('.tap-field-error') : null;
                if (span) span.textContent = msg;
                inp.classList.add('is-invalid');
            }
        });
        if (invalid) {
            toast('Revisa los campos marcados.', 'error');
            setBusy(button, false);
            return false;
        }
        if (cfg.requireDestination) {
            var destInput = form.querySelector('input[name="destination"]');
            if (!destInput || !destInput.value) {
                formMessage(form, t('destRequired', 'Selecciona un destino para el servicio.'), true);
                toast(t('destRequired', 'Selecciona un destino para el servicio.'), 'error');
                return false;
            }
        }
        setBusy(button, true);
        formMessage(form, '');
        return post('tap_agency_save_listing', new FormData(form), cfg.listingNonce)
            .then(function (json) {
                setBusy(button, false);
                if (!json || !json.success) {
                    var message = (json && json.data && json.data.message) || t('error', 'Error');
                    formMessage(form, message, true);
                    toast(message, 'error');
                    return false;
                }
                toast(json.data.message || t('saved', 'Guardado.'), 'success');
                var target;
                if (cfg.genericEditor) {
                    target = json.data.edit_url || '';
                } else {
                    target = cfg.isEdit ? stepUrl(2) : (json.data.edit_url || '') + '&step=2';
                }
                navigate(target);
                return true;
            })
            .catch(function () {
                setBusy(button, false);
                formMessage(form, t('networkError', 'Error de conexión.'), true);
                toast(t('networkError', 'Error de conexión.'), 'error');
                return false;
            });
    }

    function submitPolicies(form, submitter) {
        var button = formSubmitter(form, submitter);
        setBusy(button, true);
        formMessage(form, '');
        return post('tap_agency_save_listing', new FormData(form), cfg.listingNonce)
            .then(function (json) {
                setBusy(button, false);
                if (!json || !json.success) {
                    var message = (json && json.data && json.data.message) || t('error', 'Error');
                    formMessage(form, message, true);
                    toast(message, 'error');
                    return false;
                }
                toast(json.data.message || t('saved', 'Guardado.'), 'success');
                navigate(stepUrl(5));
                return true;
            })
            .catch(function () {
                setBusy(button, false);
                formMessage(form, t('networkError', 'Error de conexión.'), true);
                return false;
            });
    }

    function submitRoom(form, backToStep, submitter) {
        var button = formSubmitter(form, submitter);
        setBusy(button, true);
        formMessage(form, '');
        return post('tap_agency_save_room', new FormData(form), cfg.listingNonce)
            .then(function (json) {
                setBusy(button, false);
                if (!json || !json.success) {
                    var message = (json && json.data && json.data.message) || t('error', 'Error');
                    formMessage(form, message, true);
                    toast(message, 'error');
                    return false;
                }
                toast(json.data.message || t('saved', 'Guardado.'), 'success');
                navigate(stepUrl(backToStep));
                return true;
            })
            .catch(function () {
                setBusy(button, false);
                formMessage(form, t('networkError', 'Error de conexión.'), true);
                toast(t('networkError', 'Error de conexión.'), 'error');
                return false;
            });
    }

    function deleteRoom(form) {
        var roomId = form.dataset.room;
        confirmDialog({
            title: t('deleteRoom', 'Eliminar unidad'),
            subtitle: t('deleteRoomSub', 'Se borrará la unidad y sus precios. Esta acción no se puede deshacer.'),
            okText: t('delete', 'Eliminar'),
            danger: true,
            onConfirm: function (okBtn) {
                setBusy(okBtn, true);
                var fd = new FormData();
                fd.append('room_id', roomId);
                return post('tap_agency_delete_room', fd, cfg.listingNonce).then(function (json) {
                    setBusy(okBtn, false);
                    if (!json || !json.success) {
                        toast((json && json.data && json.data.message) || t('error', 'Error'), 'error');
                        return false;
                    }
                    toast(t('deleted', 'Unidad eliminada.'), 'success');
                    navigate(stepUrl(2));
                    return true;
                }).catch(function () {
                    setBusy(okBtn, false);
                    toast(t('networkError', 'Error de conexión.'), 'error');
                    return false;
                });
            }
        });
    }

    function togglePublish(button) {
        var publish = button.dataset.publish === '1';
        confirmDialog({
            title: publish ? t('publish', 'Publicar alojamiento') : t('unpublish', 'Despublicar alojamiento'),
            subtitle: publish ? t('publishSub', 'Pasará a ser visible para los viajeros.') : t('unpublishSub', 'Dejará de aparecer en el buscador hasta que lo publiques de nuevo.'),
            okText: publish ? t('publish', 'Publicar') : t('unpublish', 'Despublicar'),
            danger: !publish,
            onConfirm: function (okBtn) {
                setBusy(okBtn, true);
                // The publish button sits outside the step form, so it used to
                // post only id/type/publish and silently discard unsaved edits
                // (SEO, destination, booking mode). Save the current step first.
                var form = button.closest ? button.closest('form') : null;
                var saving = form && tapDirty
                    ? (function () {
                        qsa('.tap-itin-builder', form).forEach(serializeItinerary);
                        return post('tap_agency_save_listing', new FormData(form), cfg.listingNonce);
                    }())
                    : Promise.resolve({ success: true });
                var fd = new FormData();
                fd.append('listing_id', cfg.listingId);
                fd.append('listing_type', cfg.listingType || 'tap_accommodation');
                fd.append('publish', publish ? '1' : '0');
                return saving.then(function (saved) {
                    if (!saved || saved.success === false) {
                        setBusy(okBtn, false);
                        toast((saved && saved.data && saved.data.message) || t('checkFields', 'Revisa los campos marcados.'), 'error');
                        return false;
                    }
                    return post('tap_agency_toggle_publish', fd, cfg.listingNonce).then(function (json) {
                        setBusy(okBtn, false);
                        if (!json || !json.success) {
                            toast((json && json.data && json.data.message) || t('error', 'Error'), 'error');
                            return false;
                        }
                        toast(json.data.message || t('saved', 'Guardado.'), 'success');
                        clearDirty();
                        window.setTimeout(function () { window.location.reload(); }, 900);
                        return true;
                    });
                }).catch(function () {
                    setBusy(okBtn, false);
                    toast(t('networkError', 'Error de conexión.'), 'error');
                    return false;
                });
            }
        });
    }

    /* ── tour wizard ─────────────────────────────────────────────────── */

    /**
     * Client-side validation for the tour step forms. Mirrors the generic
     * validation used by submitListing() but also clears stale messages as the
     * user fixes a field, which matters in a wizard where errors are inline.
     */
    function validateTourForm(form) {
        var invalid = false;
        var first = null;

        qsa('input, select, textarea', form).forEach(function (inp) {
            if (inp.type === 'hidden' || inp.disabled) { return; }

            var field = inp.closest ? inp.closest('.tap-field') : null;
            var errorEl = field ? qs('.tap-field-error', field) : null;
            var value = (inp.value || '').trim();
            var msg = '';

            if (inp.hasAttribute('required') && '' === value) {
                msg = t('fieldRequired', 'Completa este campo.');
            } else if (inp.type === 'number' && '' !== value) {
                var num = Number(value);
                var mn = inp.getAttribute('min');
                var mx = inp.getAttribute('max');
                if (isNaN(num)) {
                    msg = t('fieldNumber', 'Introduce un número válido.');
                } else if (mn !== null && '' !== mn && num < Number(mn)) {
                    msg = t('fieldMin', 'El valor mínimo es %s.').replace('%s', mn);
                } else if (mx !== null && '' !== mx && num > Number(mx)) {
                    msg = t('fieldMax', 'El valor máximo es %s.').replace('%s', mx);
                }
            }

            if (msg) {
                invalid = true;
                if (!first) { first = inp; }
                inp.classList.add('is-invalid');
            } else {
                inp.classList.remove('is-invalid');
            }
            if (errorEl) { errorEl.textContent = msg; }
        });

        // Destination is a hidden picker input, so the generic above skips it.
        // A tour without a destination is invisible in destination search.
        var dest = form.querySelector ? form.querySelector('input[name="destination"]') : null;
        if (dest && '' === (dest.value || '').trim()) {
            var dField = dest.closest ? dest.closest('.tap-field') : null;
            var dError = dField ? qs('.tap-field-error', dField) : null;
            if (dError) { dError.textContent = t('fieldRequired', 'Completa este campo.'); }
            dest.classList.add('is-invalid');
            invalid = true;
            if (!first) { first = dest; }
        }

        if (first) { first.focus(); }
        return !invalid;
    }

    /**
     * Persist one tour step and continue to the next one. The footer button
     * lives outside the form, so the target step travels in data-next-step.
     */
    function submitTourStep(form, submitter) {
        var button = formSubmitter(form, submitter);
        qsa('.tap-itin-builder', form).forEach(serializeItinerary);

        if (!validateTourForm(form)) {
            toast(t('checkFields', 'Revisa los campos marcados.'), 'error');
            return false;
        }

        setBusy(button, true);
        formMessage(form, '');

        return post('tap_agency_save_listing', new FormData(form), cfg.listingNonce)
            .then(function (json) {
                setBusy(button, false);
                if (!json || !json.success) {
                    var message = (json && json.data && json.data.message) || t('error', 'Error');
                    formMessage(form, message, true);
                    toast(message, 'error');
                    return false;
                }

                toast(json.data.message || t('saved', 'Guardado.'), 'success');

                var nextStep = parseInt(form.dataset.nextStep || '0', 10);
                var editUrl = json.data.edit_url || '';
                var target;
                if (nextStep > 0 && editUrl) {
                    target = cfg.stepUrl ? cfg.stepUrl + nextStep : editUrl + '&step=' + nextStep;
                } else {
                    target = editUrl;
                }
                if (target) {
                    navigate(target);
                } else {
                    window.location.reload();
                }
                return true;
            })
            .catch(function () {
                setBusy(button, false);
                formMessage(form, t('networkError', 'Error de conexión.'), true);
                toast(t('networkError', 'Error de conexión.'), 'error');
                return false;
            });
    }

    /* Itinerary builder: rows are serialized to the plain-text format the
     * server reads, so wp-admin keeps showing an editable textarea. */

    function itinRowHtml(row) {
        var data = row || {};
        var day = parseInt(data.day, 10) || 1;
        return '<div class="tap-itin-row">' +
            '<input type="number" class="tap-itin-day" min="1" step="1" value="' + day + '" aria-label="' + escapeHtml(t('day', 'Día')) + '">' +
            '<input type="time" class="tap-itin-time" value="' + escapeHtml(data.time || '') + '" aria-label="' + escapeHtml(t('time', 'Hora')) + '">' +
            '<input type="text" class="tap-itin-title" value="' + escapeHtml(data.title || '') + '" placeholder="' + escapeHtml(t('stopTitleHint', 'Ej.: Mirador del volcán')) + '" aria-label="' + escapeHtml(t('stopTitle', 'Parada')) + '">' +
            '<input type="text" class="tap-itin-desc" value="' + escapeHtml(data.desc || '') + '" placeholder="' + escapeHtml(t('stopDescHint', 'Qué ocurre en esta parada')) + '" aria-label="' + escapeHtml(t('stopDesc', 'Descripción')) + '">' +
            '<button type="button" class="tap-itin-remove" aria-label="' + escapeHtml(t('removeStop', 'Eliminar parada')) + '">&times;</button>' +
        '</div>';
    }

    function nextItinDay(builder) {
        var max = 1;
        qsa('.tap-itin-day', builder).forEach(function (input) {
            var value = parseInt(input.value, 10);
            if (value > max) { max = value; }
        });
        return max;
    }

    function serializeItinerary(builder) {
        var target = qs('.tap-itin-value', builder);
        if (!target) { return; }

        var lines = [];
        qsa('.tap-itin-row', builder).forEach(function (row) {
            var day = parseInt(qs('.tap-itin-day', row).value, 10) || 1;
            var time = (qs('.tap-itin-time', row).value || '').trim();
            var title = (qs('.tap-itin-title', row).value || '').trim();
            var desc = (qs('.tap-itin-desc', row).value || '').trim();
            if ('' === title && '' === desc) { return; }
            lines.push(t('day', 'Día') + ' ' + day + (time ? ' · ' + time : '') + ' | ' + title + ' | ' + desc);
        });
        target.value = lines.join('\n');
    }

    function initItineraryBuilders() {
        qsa('.tap-itin-builder').forEach(function (builder) {
            var rowsEl = qs('.tap-itin-rows', builder);
            if (!rowsEl) { return; }

            var rows = [];
            var seed = qs('.tap-itin-seed', builder);
            if (seed) {
                try {
                    rows = JSON.parse(seed.textContent) || [];
                } catch (err) {
                    rows = [];
                }
            }
            if (!rows.length) { rows = [{ day: 1 }]; }
            rowsEl.innerHTML = rows.map(itinRowHtml).join('');
            serializeItinerary(builder);

            on(builder, 'input', function () { serializeItinerary(builder); });

            on(builder, 'click', function (ev) {
                var target = ev.target;
                if (!target || !target.closest) { return; }

                var remove = target.closest('.tap-itin-remove');
                if (remove) {
                    var row = remove.closest('.tap-itin-row');
                    if (row) { row.parentNode.removeChild(row); }
                    if (!qs('.tap-itin-row', rowsEl)) {
                        rowsEl.insertAdjacentHTML('beforeend', itinRowHtml({ day: 1 }));
                    }
                    serializeItinerary(builder);
                    return;
                }

                var add = target.closest('.tap-itin-add');
                if (add) {
                    rowsEl.insertAdjacentHTML('beforeend', itinRowHtml({ day: nextItinDay(builder) }));
                    serializeItinerary(builder);
                    var last = qs('.tap-itin-row:last-child .tap-itin-title', rowsEl);
                    if (last) { last.focus(); }
                }
            });
        });
    }

    /* Tour availability: recurring departures and per-slot actions. */

    function slotItemHtml(slot) {
        var classes = 'tap-sched-item';
        if (slot.is_blocked) { classes += ' is-blocked'; }
        else if (slot.full) { classes += ' is-full'; }

        var places = t('places', '%1$s/%2$s reservados')
            .replace('%1$s', String(slot.booked || 0))
            .replace('%2$s', slot.capacity > 0 ? String(slot.capacity) : '∞');
        var time = slot.time_slot ? String(slot.time_slot).slice(0, 5) : t('allDay', 'Todo el día');

        return '<li class="' + classes + '" data-slot="' + (parseInt(slot.id, 10) || 0) + '">' +
            '<span class="tap-sched-date">' + escapeHtml(slot.date_label || slot.date || '') + '</span>' +
            '<span class="tap-sched-time">' + escapeHtml(time) + '</span>' +
            '<span class="tap-sched-places">' + escapeHtml(places) + '</span>' +
            (slot.price_label ? '<span class="tap-sched-price">' + escapeHtml(slot.price_label) + '</span>' : '') +
            (slot.label ? '<span class="tap-sched-tag">' + escapeHtml(slot.label) + '</span>' : '') +
            '<span class="tap-sched-item-actions">' +
                '<button type="button" class="tap-btn tap-btn-sm tap-sched-edit" data-slot-id="' + (parseInt(slot.id, 10) || 0) + '">' +
                    escapeHtml(t('edit', 'Editar') || 'Editar') +
                '</button>' +
                '<button type="button" class="tap-btn tap-btn-sm tap-sched-op" data-op="' + (slot.is_blocked ? 'unblock' : 'block') + '">' +
                    escapeHtml(slot.is_blocked ? t('unblock', 'Desbloquear') : t('block', 'Bloquear')) +
                '</button>' +
                '<button type="button" class="tap-btn tap-btn-sm tap-btn-danger tap-sched-op" data-op="delete"' +
                    ((parseInt(slot.booked, 10) || 0) > 0 ? ' disabled' : '') + '>' +
                    escapeHtml(t('delete', 'Eliminar')) +
                '</button>' +
            '</span>' +
        '</li>';
    }

    function initTourSchedules() {
        qsa('.tap-tour-sched').forEach(function (panel) {
            var serviceId = panel.dataset.service;
            var list = qs('.tap-sched-list', panel);
            var empty = qs('.tap-sched-empty', panel);
            var count = qs('.tap-sched-count', panel);
            var status = qs('.tap-sched-msg', panel);
            var generate = qs('.tap-sched-generate', panel);
            var calGrid = qs('.tap-sched-cal-grid', panel);
            var calTitle = qs('.tap-cal-title', panel);
            var calPrev = qs('.tap-cal-prev', panel);
            var calNext = qs('.tap-cal-next', panel);
            var listTitle = qs('.tap-sched-list-title', panel);
            var clearFilterBtn = qs('.tap-cal-clear-filter', panel);
            var calMonth = new Date();
            calMonth.setDate(1);
            var calSlots = [];
            var selectedDate = null;

            function setStatus(message, isError) {
                if (!status) { return; }
                status.textContent = message || '';
                status.classList.toggle('is-error', !!isError);
            }

            var allSlots = [];

            function renderCalendar() {
                if (!calGrid || !calTitle) return;
                var year = calMonth.getFullYear();
                var month = calMonth.getMonth();
                var monthNames = (i18n.monthNames && i18n.monthNames.length === 12) ? i18n.monthNames : ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
                calTitle.textContent = monthNames[month] + ' ' + year;
                var byDate = {};
                allSlots.forEach(function (s) {
                    if (!byDate[s.date]) byDate[s.date] = 0;
                    byDate[s.date]++;
                });
                var firstDay = new Date(year, month, 1);
                var startDow = (firstDay.getDay() + 6) % 7; // Mon=0
                var daysInMonth = new Date(year, month + 1, 0).getDate();
                var html = '';
                for (var i = 0; i < startDow; i++) {
                    html += '<div style="min-height:44px;"></div>';
                }
                var todayStr = new Date().toISOString().slice(0,10);
                for (var d = 1; d <= daysInMonth; d++) {
                    var dateStr = year + '-' + String(month+1).padStart(2,'0') + '-' + String(d).padStart(2,'0');
                    var countD = byDate[dateStr] || 0;
                    var isSel = selectedDate === dateStr;
                    var isToday = dateStr === todayStr;
                    var isPast = dateStr < todayStr;
                    var bg = isSel ? '#eff6ff' : (isToday ? '#fffbeb' : '#fff');
                    var border = isSel ? '2px solid #2563eb' : (isToday ? '2px solid #f59e0b' : '1px solid #e5e7eb');
                    html += '<button type="button" class="tap-cal-day" data-date="' + dateStr + '" style="min-height:52px;border:' + border + ';border-radius:8px;background:' + bg + ';cursor:pointer;padding:6px 8px;text-align:left;font-size:12px;opacity:' + (isPast ? '0.5' : '1') + ';transition:box-shadow 0.15s;" onmouseover="this.style.boxShadow=\'0 2px 8px rgba(0,0,0,0.08)\'" onmouseout="this.style.boxShadow=\'none\'">';
                    html += '<div style="font-weight:700;color:#1e293b;font-size:13px;">' + d + '</div>';
                    if (countD > 0) html += '<div style="font-size:10px;color:#0f5c75;margin-top:4px;font-weight:600;">' + countD + ' ' + (countD === 1 ? (t('schedOne','sal.') || 'sal.') : (t('schedMany','sal.') || 'sal.')) + '</div>';
                    html += '</button>';
                }
                calGrid.innerHTML = html;
                qsa('.tap-cal-day', calGrid).forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var dt = btn.getAttribute('data-date');
                        selectedDate = (selectedDate === dt) ? null : dt;
                        // Pre-fill generator with selected date
                        if (selectedDate) {
                            var startEl = qs('.tap-sched-start', panel);
                            var endEl = qs('.tap-sched-end', panel);
                            if (startEl) startEl.value = selectedDate;
                            if (endEl) endEl.value = selectedDate;
                            // set day of week checkbox
                            try {
                                var dObj = new Date(selectedDate + 'T12:00:00');
                                var dow = dObj.getDay();
                                var isoDow = dow === 0 ? 7 : dow;
                                qsa('.tap-sched-day-input', panel).forEach(function (cb) {
                                    cb.checked = (parseInt(cb.value,10) === isoDow);
                                });
                                var daySlots = allSlots.filter(function(s){ return s.date === selectedDate && s.time_slot; }).sort(function(a,b){ return (a.time_slot||'').localeCompare(b.time_slot||''); });
                                if (daySlots.length > 0) {
                                    var timesEl = qs('.tap-sched-times', panel);
                                    if (timesEl) {
                                        var uniqueTimes = [];
                                        daySlots.forEach(function(s){
                                            var t = String(s.time_slot).slice(0,5);
                                            if (uniqueTimes.indexOf(t) < 0) uniqueTimes.push(t);
                                        });
                                        timesEl.value = uniqueTimes.join(', ');
                                    }
                                }
                            } catch(e) {}
                        }
                        renderCalendar();
                        render();
                    });
                });
            }

            function loadMonthSlots() {
                var year = calMonth.getFullYear();
                var month = calMonth.getMonth();
                var from = year + '-' + String(month+1).padStart(2,'0') + '-01';
                var lastDay = new Date(year, month + 1, 0).getDate();
                var to = year + '-' + String(month+1).padStart(2,'0') + '-' + String(lastDay).padStart(2,'0');
                var fd = new FormData();
                fd.append('service_id', serviceId);
                fd.append('from', from);
                fd.append('to', to);
                post('tap_agency_tour_slots_list', fd, cfg.listingNonce)
                    .then(function (json) {
                        if (json && json.success && json.data && json.data.slots) {
                            allSlots = json.data.slots;
                            renderCalendar();
                            render();
                        }
                    })
                    .catch(function () { /* silent */ });
            }

            function render(slots) {
                if (Array.isArray(slots)) {
                    allSlots = slots;
                }
                var shown = allSlots;
                var limited = false;
                if (selectedDate) {
                    shown = allSlots.filter(function (s) { return s.date === selectedDate; });
                } else {
                    if (shown.length > 30) {
                        shown = shown.slice(0, 30);
                        limited = true;
                    }
                }
                if (list) {
                    if (selectedDate) {
                        list.innerHTML = shown.map(slotItemHtml).join('');
                    } else {
                        // group by date
                        var groups = {};
                        var order = [];
                        shown.forEach(function (s) {
                            if (!groups[s.date]) { groups[s.date] = []; order.push(s.date); }
                            groups[s.date].push(s);
                        });
                        var html = '';
                        order.forEach(function (date) {
                            var parts = date.split('-');
                            var dObj = new Date(parseInt(parts[0],10), parseInt(parts[1],10)-1, parseInt(parts[2],10));
                            var monthNames = (i18n.monthNames && i18n.monthNames.length === 12) ? i18n.monthNames : ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
                            var label = parseInt(parts[2],10) + ' ' + monthNames[dObj.getMonth()].substring(0,3);
                            html += '<li style="list-style:none;padding:6px 0 2px;font-weight:600;color:#475569;font-size:12px;border-top:1px solid #e2e8f0;margin-top:4px;">' + label + '</li>';
                            html += groups[date].map(slotItemHtml).join('');
                        });
                        list.innerHTML = html;
                    }
                }
                if (empty) { empty.hidden = shown.length > 0; }
                var blockedCount = shown.filter(function(s){ return s.is_blocked; }).length;
                if (count) {
                    if (selectedDate) {
                        count.textContent = shown.length + (blockedCount > 0 ? ' (' + blockedCount + ' bloq.)' : '');
                    } else if (limited) {
                        count.textContent = (shown.length + ' de ' + allSlots.length + (t('schedInMonth',' en el mes') || ' en el mes'));
                    } else {
                        count.textContent = shown.length ? String(shown.length) : '';
                    }
                }
                if (clearFilterBtn) {
                    clearFilterBtn.style.display = selectedDate ? 'inline-flex' : 'none';
                }
                if (listTitle) {
                    if (selectedDate) {
                        try {
                            var parts = selectedDate.split('-');
                            var dObj = new Date(parseInt(parts[0],10), parseInt(parts[1],10)-1, parseInt(parts[2],10));
                            var monthNames = (i18n.monthNames && i18n.monthNames.length === 12) ? i18n.monthNames : ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
                            var label = parseInt(parts[2],10) + ' de ' + monthNames[dObj.getMonth()] + ' ' + parts[0];
                            listTitle.textContent = (t('schedForDate', 'Salidas del ') || 'Salidas del ') + label;
                        } catch(e) {
                            listTitle.textContent = (t('schedForDate', 'Salidas del ') || 'Salidas del ') + selectedDate;
                        }
                    } else {
                        listTitle.textContent = t('schedThisMonth', 'Salidas de este mes') || 'Salidas de este mes';
                    }
                }
            }

            function normalizeTimes() {
                return (qs('.tap-sched-times', panel).value || '').split(',').map(function (value) {
                    return value.trim();
                }).filter(function (value) {
                    return /^\d{1,2}:\d{2}$/.test(value);
                }).map(function (value) {
                    var parts = value.split(':');
                    var h = parseInt(parts[0], 10);
                    var m = parseInt(parts[1], 10);
                    if (isNaN(h) || isNaN(m) || h < 0 || h > 23 || m < 0 || m > 59) return null;
                    return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
                }).filter(function (v) { return v !== null; }).filter(function (v, i, a) { return a.indexOf(v) === i; });
            }

            var previewBtn = qs('.tap-sched-preview', panel);
            var previewMsg = qs('.tap-sched-preview-msg', panel);
            function setPreviewMsg(message, isError) {
                if (!previewMsg) return;
                previewMsg.textContent = message || '';
                previewMsg.style.color = isError ? '#991b1b' : '#334155';
            }

            on(previewBtn, 'click', function () {
                var start = (qs('.tap-sched-start', panel).value || '').trim();
                var end = (qs('.tap-sched-end', panel).value || '').trim();
                var times = normalizeTimes();
                var days = qsa('.tap-sched-day-input', panel).filter(function (input) {
                    return input.checked;
                }).map(function (input) {
                    return input.value;
                });
                setPreviewMsg('');
                if ('' === start || '' === end) {
                    setPreviewMsg(t('schedBadRange', 'Revisa el rango de fechas.'), true);
                    return;
                }
                if (!days.length) {
                    setPreviewMsg(t('schedNeedDays', 'Selecciona al menos un día de la semana.'), true);
                    return;
                }
                if (!times.length) {
                    setPreviewMsg(t('schedNeedTimes', 'Indica al menos un horario válido (HH:MM).'), true);
                    return;
                }
                var fd = new FormData();
                fd.append('service_id', serviceId);
                fd.append('start_date', start);
                fd.append('end_date', end);
                days.forEach(function (day) { fd.append('days[]', day); });
                fd.append('times', JSON.stringify(times));
                setBusy(previewBtn, true);
                post('tap_agency_tour_schedule_preview', fd, cfg.listingNonce)
                    .then(function (json) {
                        setBusy(previewBtn, false);
                        if (!json || !json.success) {
                            var message = (json && json.data && json.data.message) || t('error', 'Error');
                            setPreviewMsg(message, true);
                            return;
                        }
                        var msg = (json.data.message || '');
                        if (json.data.sample && json.data.sample.length) {
                            msg += ' ' + (t('schedPreviewSample', 'Ejemplos: ') || 'Ejemplos: ') + json.data.sample.join(', ');
                            if ((json.data.to_create || 0) > json.data.sample.length) {
                                msg += '…';
                            }
                        }
                        setPreviewMsg(msg, false);
                    })
                    .catch(function () {
                        setBusy(previewBtn, false);
                        setPreviewMsg(t('networkError', 'Error de conexión.'), true);
                    });
            });

            on(calPrev, 'click', function () {
                calMonth.setMonth(calMonth.getMonth() - 1);
                loadMonthSlots();
            });
            on(calNext, 'click', function () {
                calMonth.setMonth(calMonth.getMonth() + 1);
                loadMonthSlots();
            });
            on(clearFilterBtn, 'click', function () {
                selectedDate = null;
                renderCalendar();
                render();
            });
            // initial load
            loadMonthSlots();

            on(generate, 'click', function () {
                var start = (qs('.tap-sched-start', panel).value || '').trim();
                var end = (qs('.tap-sched-end', panel).value || '').trim();
                var times = normalizeTimes();
                var days = qsa('.tap-sched-day-input', panel).filter(function (input) {
                    return input.checked;
                }).map(function (input) {
                    return input.value;
                });

                setStatus('');
                setPreviewMsg('');
                if ('' === start || '' === end) {
                    setStatus(t('schedBadRange', 'Revisa el rango de fechas.'), true);
                    return;
                }
                if (!days.length) {
                    setStatus(t('schedNeedDays', 'Selecciona al menos un día de la semana.'), true);
                    return;
                }
                if (!times.length) {
                    setStatus(t('schedNeedTimes', 'Indica al menos un horario válido (HH:MM).'), true);
                    return;
                }

                var fd = new FormData();
                fd.append('service_id', serviceId);
                fd.append('start_date', start);
                fd.append('end_date', end);
                days.forEach(function (day) { fd.append('days[]', day); });
                fd.append('times', JSON.stringify(times));
                fd.append('capacity', (qs('.tap-sched-capacity', panel).value || '').trim());
                fd.append('price', (qs('.tap-sched-price', panel).value || '').trim());
                fd.append('label', (qs('.tap-sched-label', panel).value || '').trim());

                setBusy(generate, true);
                setStatus(t('schedWorking', 'Generando horarios…'));

                post('tap_agency_tour_schedule', fd, cfg.listingNonce)
                    .then(function (json) {
                        setBusy(generate, false);
                        if (!json || !json.success) {
                            var message = (json && json.data && json.data.message) || t('error', 'Error');
                            setStatus(message, true);
                            toast(message, 'error');
                            return;
                        }
                        render(json.data.slots);
                        loadMonthSlots();
                        var shown = (json.data.slots || []).length;
                        var notice = json.data.message || t('schedDone', 'Horarios actualizados.');
                        setStatus(notice);
                        toast(json.data.message || t('schedDone', 'Horarios actualizados.'), 'success');
                    })
                    .catch(function () {
                        setBusy(generate, false);
                        setStatus(t('networkError', 'Error de conexión.'), true);
                        toast(t('networkError', 'Error de conexión.'), 'error');
                    });
            });

            on(list, 'click', function (ev) {
                var editBtn = ev.target && ev.target.closest ? ev.target.closest('.tap-sched-edit') : null;
                if (editBtn) {
                    var slotIdEdit = parseInt(editBtn.getAttribute('data-slot-id'), 10);
                    var slot = allSlots.find(function (s) { return parseInt(s.id, 10) === slotIdEdit; });
                    if (!slot) { toast(t('error', 'Error'), 'error'); return; }
                    var bookedCount = parseInt(slot.booked || 0, 10);
                    formModal({
                        title: t('editSlot', 'Editar horario') || 'Editar horario',
                        subtitle: t('editSlotHint', 'Reservados: %1. La capacidad no puede ser menor a ese número.') .replace('%1', bookedCount),
                        fields: [
                            { name: 'time_slot', label: t('time', 'Hora') || 'Hora', type: 'time', value: (slot.time_slot || '').slice(0,5) },
                            { name: 'time_end', label: t('timeEnd', 'Hora fin') || 'Hora fin', type: 'time', value: (slot.time_end || '').slice(0,5), hint: t('optional', 'Opcional') || 'Opcional' },
                            { name: 'capacity', label: t('capacity', 'Capacidad') || 'Capacidad', type: 'number', value: slot.capacity_raw || slot.capacity || '', min: String(bookedCount) },
                            { name: 'price', label: t('priceOverride', 'Precio (vacío = base)') || 'Precio (vacío = base)', type: 'number', value: slot.price != null ? slot.price : '', min: '0', step: '0.01' },
                            { name: 'label', label: t('label', 'Etiqueta') || 'Etiqueta', type: 'text', value: slot.label || '' },
                        ],
                        okText: t('save', 'Guardar'),
                        cancelText: t('cancel', 'Cancelar')
                    }).then(function (values) {
                        if (!values) return;
                        if (values.time_slot && values.time_end && values.time_slot >= values.time_end) {
                            toast(t('timeOrder', 'La hora de fin debe ser posterior a la hora de inicio.') || 'La hora de fin debe ser posterior a la hora de inicio.', 'error');
                            return;
                        }
                        var newCap = parseInt(values.capacity || '0', 10);
                        if (!isNaN(newCap) && newCap < bookedCount) {
                            toast((t('capTooLow', 'La capacidad no puede ser menor a los reservados (%1).') || 'La capacidad no puede ser menor a los reservados (%1).').replace('%1', bookedCount), 'error');
                            return;
                        }
                        var fd = new FormData();
                        fd.append('service_id', serviceId);
                        fd.append('slot_id', String(slotIdEdit));
                        fd.append('op', 'update');
                        fd.append('time_slot', values.time_slot || '');
                        fd.append('time_end', values.time_end || '');
                        fd.append('capacity', values.capacity || '0');
                        fd.append('price', values.price || '');
                        fd.append('label', values.label || '');
                        fd.append('is_blocked', slot.is_blocked ? '1' : '0');
                        post('tap_agency_tour_slot', fd, cfg.listingNonce)
                            .then(function (json) {
                                if (!json || !json.success) {
                                    toast((json && json.data && json.data.message) || t('error', 'Error'), 'error');
                                    return;
                                }
                                render(json.data.slots);
                                loadMonthSlots();
                                toast(json.data.message || t('saved', 'Guardado.'), 'success');
                            })
                            .catch(function () { toast(t('networkError', 'Error de conexión.'), 'error'); });
                    });
                    return;
                }
                var button = ev.target && ev.target.closest ? ev.target.closest('.tap-sched-op') : null;
                if (!button || button.disabled) { return; }

                var item = button.closest('.tap-sched-item');
                if (!item) { return; }

                var op = button.dataset.op;
                var slotId = item.dataset.slot;

                var run = function (okBtn) {
                    setBusy(okBtn || button, true);
                    var fd = new FormData();
                    fd.append('service_id', serviceId);
                    fd.append('slot_id', slotId);
                    fd.append('op', op);

                    return post('tap_agency_tour_slot', fd, cfg.listingNonce)
                        .then(function (json) {
                            setBusy(okBtn || button, false);
                            if (!json || !json.success) {
                                var message = (json && json.data && json.data.message) || t('error', 'Error');
                                toast(message, 'error');
                                return false;
                            }
                            render(json.data.slots);
                            loadMonthSlots();
                            toast(json.data.message || t('saved', 'Guardado.'), 'success');
                            return true;
                        })
                        .catch(function () {
                            setBusy(okBtn || button, false);
                            toast(t('networkError', 'Error de conexión.'), 'error');
                            return false;
                        });
                };

                if ('delete' === op) {
                    confirmDialog({
                        title: t('deleteSlot', 'Eliminar horario'),
                        subtitle: t('deleteSlotSub', 'Se borrará esta salida. Esta acción no se puede deshacer.'),
                        okText: t('delete', 'Eliminar'),
                        danger: true,
                        onConfirm: run
                    });
                    return;
                }
                run(null);
            });
        });
    }

    /* Meeting-point map for the tour logistics step. */
    function initTourMap() {
        var el = document.getElementById('tap-tour-map');
        if (!el || el.dataset.ready === '1') { return; }
        if (typeof window.L === 'undefined') {
            window.setTimeout(initTourMap, 150);
            return;
        }
        el.dataset.ready = '1';

        var latInput = qs('input[name="_tap_tour_lat"]');
        var lngInput = qs('input[name="_tap_tour_lng"]');
        var lat = parseFloat(latInput && latInput.value) || 9.93;
        var lng = parseFloat(lngInput && lngInput.value) || -84.08;

        var map = window.L.map(el).setView([lat, lng], latInput && latInput.value ? 14 : 10);
        window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap',
            maxZoom: 19
        }).addTo(map);

        var marker = window.L.marker([lat, lng], { draggable: true }).addTo(map);

        function sync(position) {
            if (latInput) { latInput.value = position.lat.toFixed(6); }
            if (lngInput) { lngInput.value = position.lng.toFixed(6); }
        }

        marker.on('dragend', function (ev) {
            sync(ev.target.getLatLng());
        });
        map.on('click', function (ev) {
            marker.setLatLng(ev.latlng);
            sync(ev.latlng);
        });
        window.setTimeout(function () { map.invalidateSize(); }, 120);
    }

    /* ── boot ────────────────────────────────────────────────────────── */

    function init() {
        var listing = qs('#tap-listing-form');
        if (listing) {
            on(listing, 'submit', function (ev) {
                ev.preventDefault();
                submitListing(listing, ev.submitter);
            });
        }

        var policies = qs('#tap-policies-form');
        if (policies) {
            on(policies, 'submit', function (ev) {
                ev.preventDefault();
                submitPolicies(policies, ev.submitter);
            });
        }

        /* Tour wizard: one form per URL step. */
        qsa('.tap-tour-step-form').forEach(function (form) {
            on(form, 'submit', function (ev) {
                ev.preventDefault();
                submitTourStep(form, ev.submitter);
            });
        });
        initItineraryBuilders();
        initTourSchedules();
        initTourMap();

        qsa('.tap-room-form').forEach(function (form) {
            bindBedBuilder(form);
            on(form, 'submit', function (ev) {
                ev.preventDefault();
                submitRoom(form, 2, ev.submitter);
            });
            var del = qs('.tap-delete-room', form);
            if (del) {
                on(del, 'click', function () {
                    deleteRoom(form);
                });
            }
        });

        qsa('[data-publish]').forEach(function (button) {
            on(button, 'click', function () {
                togglePublish(button);
            });
        });

        qsa('.tap-uploader').forEach(initUploader);
        initGroups();
        initUnitCards();
        initSteppers();
        initCounters();

        /* Dirty tracking: only 'change' events (not every keystroke). A real
           beforeunload guard warns when leaving with unsaved edits; the old
           sessionStorage flag was never read by anything. navigate() clears
           the flag on a successful save so it never blocks that path. */
        qsa('form').forEach(function (form) {
            form.addEventListener('change', markDirty);
        });
        window.addEventListener('beforeunload', function (event) {
            if (!tapDirty) { return; }
            event.preventDefault();
            event.returnValue = '';
            return '';
        });
    }

    window.TapWizard = {
        toast: toast,
        confirm: confirmDialog,
        formModal: formModal,
        money: money,
        escapeHtml: escapeHtml,
        setBusy: setBusy,
        t: t
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
