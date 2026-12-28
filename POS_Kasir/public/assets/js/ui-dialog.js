/**
 * Taman Teras Cafe — Custom Modal Dialog & Toast Component (AppUI)
 *
 * Replaces native browser alert() and confirm() with accessible,
 * theme-aware dialogs that match the app's light & dark visual system.
 *
 * API:
 *   AppUI.alert(message, { title?, variant?, okText? }) -> Promise<void>
 *   AppUI.confirm(message, { title?, variant?, okText?, cancelText?, danger? }) -> Promise<boolean>
 *   AppUI.toast(message, variant = 'info', durationMs = 3400)
 */
(function () {
    const ICONS = {
        success: '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>',
        error: '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>',
        warning: '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
        info: '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
        danger: '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
    };

    const TITLES = {
        success: 'Berhasil',
        error: 'Terjadi Kesalahan',
        warning: 'Perhatian',
        info: 'Informasi',
        danger: 'Konfirmasi',
    };

    let dialogQueue = Promise.resolve();
    let overlayEl = null;

    function inferVariant(message, isConfirm) {
        const text = String(message || '').toLowerCase();
        if (isConfirm) {
            if (/hapus|batalkan|tutup shift|tidak dapat dibatalkan|acak baru/.test(text)) {
                return 'danger';
            }
            return 'warning';
        }
        if (/^(gagal|error|terjadi kesalahan)|tidak dapat dibatalkan|tidak dapat/.test(text)) {
            return 'error';
        }
        if (/berhasil|disalin|lunas|dikirim|tersimpan|aktif/.test(text)) {
            return 'success';
        }
        if (/offline|masukkan|minimal|maksimal|tidak valid|silakan|belum|menunggu/.test(text)) {
            return 'warning';
        }
        return 'info';
    }

    function ensureOverlay() {
        if (overlayEl && document.body.contains(overlayEl)) {
            return overlayEl;
        }
        overlayEl = document.createElement('div');
        overlayEl.className = 'app-dialog-overlay';
        overlayEl.id = 'appDialogOverlay';
        overlayEl.setAttribute('aria-hidden', 'true');
        overlayEl.innerHTML = `
            <div class="app-dialog-card" role="alertdialog" aria-modal="true" aria-labelledby="appDialogTitle" aria-describedby="appDialogBody">
                <div class="app-dialog-header">
                    <div class="app-dialog-icon" id="appDialogIcon"></div>
                    <div class="app-dialog-copy">
                        <h3 class="app-dialog-title" id="appDialogTitle"></h3>
                        <p class="app-dialog-body" id="appDialogBody"></p>
                    </div>
                </div>
                <div class="app-dialog-actions" id="appDialogActions">
                    <button type="button" class="btn btn-outline app-dialog-cancel" id="appDialogCancel">Batal</button>
                    <button type="button" class="btn btn-primary app-dialog-ok" id="appDialogOk">Mengerti</button>
                </div>
            </div>
        `;
        document.body.appendChild(overlayEl);
        return overlayEl;
    }

    function openDialog(mode, message, options) {
        const opts = options || {};
        const isConfirm = mode === 'confirm';
        const variant = opts.variant || (opts.danger ? 'danger' : inferVariant(message, isConfirm));
        const title = opts.title || (isConfirm ? (variant === 'danger' ? 'Konfirmasi Tindakan' : 'Konfirmasi') : TITLES[variant] || 'Informasi');
        const okText = opts.okText || (isConfirm ? (variant === 'danger' ? 'Ya, Lanjutkan' : 'Ya, Konfirmasi') : 'Mengerti');
        const cancelText = opts.cancelText || 'Batal';

        const task = () => new Promise((resolve) => {
            const overlay = ensureOverlay();
            const card = overlay.querySelector('.app-dialog-card');
            const iconEl = overlay.querySelector('#appDialogIcon');
            const titleEl = overlay.querySelector('#appDialogTitle');
            const bodyEl = overlay.querySelector('#appDialogBody');
            const cancelBtn = overlay.querySelector('#appDialogCancel');
            const okBtn = overlay.querySelector('#appDialogOk');

            const prevFocus = document.activeElement;
            const prevOverflow = document.body.style.overflow;

            iconEl.className = 'app-dialog-icon is-' + variant;
            iconEl.innerHTML = ICONS[variant] || ICONS.info;
            titleEl.textContent = title;
            bodyEl.textContent = String(message ?? '');

            cancelBtn.textContent = cancelText;
            cancelBtn.style.display = isConfirm ? '' : 'none';

            okBtn.textContent = okText;
            okBtn.className = 'btn app-dialog-ok ' + (variant === 'danger' || variant === 'error' ? 'btn-danger' : 'btn-primary');

            let settled = false;
            const cleanup = (result) => {
                if (settled) return;
                settled = true;
                overlay.classList.remove('active');
                overlay.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = prevOverflow;
                document.removeEventListener('keydown', onKeyDown, true);
                overlay.removeEventListener('click', onBackdrop);
                okBtn.removeEventListener('click', onOk);
                cancelBtn.removeEventListener('click', onCancel);
                if (prevFocus && typeof prevFocus.focus === 'function') {
                    try { prevFocus.focus(); } catch (e) {}
                }
                setTimeout(() => resolve(result), 140);
            };

            const onOk = () => cleanup(isConfirm ? true : undefined);
            const onCancel = () => cleanup(isConfirm ? false : undefined);
            const onBackdrop = (e) => {
                if (e.target === overlay) {
                    cleanup(isConfirm ? false : undefined);
                }
            };
            const onKeyDown = (e) => {
                if (e.key === 'Escape') {
                    e.preventDefault();
                    e.stopPropagation();
                    cleanup(isConfirm ? false : undefined);
                } else if (e.key === 'Enter' && document.activeElement !== cancelBtn) {
                    e.preventDefault();
                    e.stopPropagation();
                    cleanup(isConfirm ? true : undefined);
                }
            };

            okBtn.addEventListener('click', onOk);
            cancelBtn.addEventListener('click', onCancel);
            overlay.addEventListener('click', onBackdrop);
            document.addEventListener('keydown', onKeyDown, true);

            document.body.style.overflow = 'hidden';
            overlay.setAttribute('aria-hidden', 'false');
            // Force reflow so CSS transition plays every time.
            void card.offsetWidth;
            overlay.classList.add('active');
            setTimeout(() => okBtn.focus(), 40);
        });

        const next = dialogQueue.then(task, task);
        dialogQueue = next.catch(() => {});
        return next;
    }

    function showToast(message, variant, durationMs) {
        const type = variant || inferVariant(message, false);
        const ms = typeof durationMs === 'number' ? durationMs : 3400;

        let host = document.getElementById('appToastHost');
        if (!host) {
            host = document.createElement('div');
            host.id = 'appToastHost';
            host.className = 'app-toast-host';
            host.setAttribute('aria-live', 'polite');
            document.body.appendChild(host);
        }

        const item = document.createElement('div');
        item.className = 'app-toast-item is-' + type;

        const iconWrap = document.createElement('span');
        iconWrap.className = 'app-toast-icon';
        iconWrap.innerHTML = ICONS[type] || ICONS.info;

        const textEl = document.createElement('span');
        textEl.className = 'app-toast-text';
        textEl.textContent = String(message ?? '');

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'app-toast-close';
        closeBtn.setAttribute('aria-label', 'Tutup notifikasi');
        closeBtn.innerHTML = '&times;';

        item.appendChild(iconWrap);
        item.appendChild(textEl);
        item.appendChild(closeBtn);
        host.appendChild(item);

        requestAnimationFrame(() => item.classList.add('visible'));

        const dismiss = () => {
            item.classList.remove('visible');
            setTimeout(() => item.remove(), 220);
        };

        closeBtn.addEventListener('click', dismiss);
        setTimeout(dismiss, ms);
    }

    window.AppUI = {
        alert: (message, options) => openDialog('alert', message, options),
        confirm: (message, options) => openDialog('confirm', message, options),
        toast: showToast,
    };
})();
