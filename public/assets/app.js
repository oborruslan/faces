(() => {
    'use strict';

    const one = (selector, root = document) => root.querySelector(selector);
    const all = (selector, root = document) => [...root.querySelectorAll(selector)];

    all('[data-dismiss]').forEach((button) => {
        button.addEventListener('click', () => button.closest('.flash')?.remove());
    });
    window.setTimeout(() => all('.flash').forEach((flash) => flash.remove()), 7000);

    const menuToggle = one('[data-menu-toggle]');
    const accountMenu = one('[data-menu]');
    if (menuToggle && accountMenu) {
        menuToggle.addEventListener('click', (event) => {
            event.stopPropagation();
            const open = accountMenu.classList.toggle('is-open');
            menuToggle.setAttribute('aria-expanded', String(open));
        });
        document.addEventListener('click', () => {
            accountMenu.classList.remove('is-open');
            menuToggle.setAttribute('aria-expanded', 'false');
        });
        accountMenu.addEventListener('click', (event) => event.stopPropagation());
        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            accountMenu.classList.remove('is-open');
            menuToggle.setAttribute('aria-expanded', 'false');
            menuToggle.focus();
        });
    }

    const globalSearch = one('[data-global-search]');
    if (globalSearch) {
        document.addEventListener('keydown', (event) => {
            const target = event.target;
            const isTyping = target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement || target instanceof HTMLSelectElement || target?.isContentEditable;
            const shortcut = (event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k';
            const slash = event.key === '/' && !isTyping && !event.ctrlKey && !event.metaKey && !event.altKey;
            if (!shortcut && !slash) return;
            event.preventDefault();
            globalSearch.focus({ preventScroll: true });
            globalSearch.select();
        });
        globalSearch.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            globalSearch.value = '';
            globalSearch.blur();
        });
    }

    all('[data-password-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = button.parentElement?.querySelector('input');
            if (!input) return;
            const reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            button.textContent = reveal ? '●' : '○';
            button.setAttribute('aria-label', reveal ? 'Ascunde parola' : 'Arată parola');
        });
    });

    all('[data-composer-open]').forEach((button) => {
        button.addEventListener('click', () => {
            const composer = button.closest('.composer');
            composer?.classList.add('is-open');
            composer?.querySelector('textarea')?.focus();
        });
    });

    all('[data-composer-form]').forEach((form) => {
        const textarea = one('textarea[name="body"]', form);
        const counter = one('[data-character-count]', form);
        if (!textarea || !counter) return;
        const updateCounter = () => {
            counter.textContent = `${textarea.value.length} din ${textarea.maxLength || 3000} de caractere`;
        };
        textarea.addEventListener('input', updateCounter);
        updateCounter();
    });

    all('[data-content-idea]').forEach((button) => {
        button.addEventListener('click', () => {
            const form = button.closest('[data-composer-form]');
            const textarea = form?.querySelector('textarea[name="body"]');
            if (!textarea) return;
            const idea = button.dataset.contentIdea || '';
            const separator = textarea.value.trim() === '' ? '' : '\n\n';
            textarea.value = `${textarea.value}${separator}${idea}`.slice(0, textarea.maxLength || 3000);
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
            textarea.focus();
            textarea.setSelectionRange(textarea.value.length, textarea.value.length);
        });
    });

    all('[data-image-input], [data-media-input]').forEach((input) => {
        input.addEventListener('change', () => {
            const preview = input.closest('form')?.querySelector('[data-media-preview], [data-image-preview]');
            const file = input.files?.[0];
            if (!preview || !file) return;
            const url = URL.createObjectURL(file);
            preview.innerHTML = '';
            if (file.type.startsWith('video/')) {
                const video = document.createElement('video');
                video.controls = true;
                video.preload = 'metadata';
                video.onloadedmetadata = () => URL.revokeObjectURL(url);
                video.src = url;
                preview.appendChild(video);
            } else {
                const image = new Image();
                image.alt = 'Previzualizarea fotografiei';
                image.onload = () => URL.revokeObjectURL(url);
                image.src = url;
                preview.appendChild(image);
            }
            preview.hidden = false;
            input.closest('.composer')?.classList.add('is-open');
        });
    });

    all('[data-delete-account]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm('Ștergi definitiv contul și toate datele lui? Această acțiune nu poate fi anulată.')) {
                event.preventDefault();
            }
        });
    });

    all('[data-emoji-toggle]').forEach((toggle) => {
        toggle.addEventListener('click', (event) => {
            event.stopPropagation();
            const picker = toggle.parentElement?.querySelector('[data-emoji-picker]');
            if (!picker) return;
            picker.hidden = !picker.hidden;
        });
    });
    all('[data-emoji]').forEach((button) => {
        button.addEventListener('click', () => {
            const form = button.closest('form');
            const input = form?.querySelector('[data-message-input]');
            if (!input) return;
            const emoji = button.dataset.emoji || '';
            const start = input.selectionStart ?? input.value.length;
            const end = input.selectionEnd ?? start;
            input.value = `${input.value.slice(0, start)}${emoji}${input.value.slice(end)}`;
            input.focus();
            input.selectionStart = input.selectionEnd = start + emoji.length;
        });
    });
    document.addEventListener('click', () => all('[data-emoji-picker]').forEach((picker) => { picker.hidden = true; }));

    all('[data-reaction-form]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const button = one('button', form);
            if (!button || button.disabled) return;
            button.disabled = true;
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { Accept: 'application/json' },
                });
                const result = await response.json();
                if (!response.ok || !result.ok) throw new Error('Nu am putut salva reacția.');
                button.classList.toggle('is-reacted', result.active);
                const count = form.closest('.post-card')?.querySelector('[data-reaction-count]');
                if (count) count.textContent = String(result.count);
                const icon = one('span', button);
                if (icon) icon.textContent = result.active ? '♥' : '♡';
            } catch (error) {
                form.submit();
            } finally {
                button.disabled = false;
            }
        });
    });

    all('[data-comment-focus]').forEach((button) => {
        button.addEventListener('click', () => button.closest('.post-card')?.querySelector('.comment-form input')?.focus());
    });

    all('[data-copy-link]').forEach((button) => {
        button.addEventListener('click', async () => {
            const fullUrl = new URL(button.dataset.url || '/', window.location.origin).toString();
            try {
                await navigator.clipboard.writeText(fullUrl);
                const previous = button.innerHTML;
                button.textContent = '✓ Link copiat';
                window.setTimeout(() => { button.innerHTML = previous; }, 1700);
            } catch (_) {
                window.prompt('Copiază linkul:', fullUrl);
            }
        });
    });

    all('[data-popover-toggle]').forEach((button) => {
        button.addEventListener('click', (event) => {
            event.stopPropagation();
            const popover = button.parentElement?.querySelector('[data-popover]');
            all('[data-popover].is-open').forEach((item) => { if (item !== popover) item.classList.remove('is-open'); });
            popover?.classList.toggle('is-open');
        });
    });
    document.addEventListener('click', () => all('[data-popover].is-open').forEach((item) => item.classList.remove('is-open')));

    all('[data-report-open]').forEach((button) => {
        button.addEventListener('click', () => {
            const dialog = button.closest('.post-card')?.querySelector('[data-report-dialog]');
            dialog?.showModal();
        });
    });
    all('[data-avatar-dialog-open]').forEach((button) => {
        button.addEventListener('click', () => one('[data-avatar-dialog]')?.showModal());
    });
    all('[data-avatar-dialog]').forEach((dialog) => {
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });
    });
    all('[data-dialog-close]').forEach((button) => button.addEventListener('click', () => button.closest('dialog')?.close()));

    const verification = one('[data-phone-verification]');
    if (verification && !verification.classList.contains('is-verified')) {
        const phoneInput = one('[data-phone-input]', verification);
        const codeInput = one('[data-otp-input]', verification);
        const requestButton = one('[data-otp-request]', verification);
        const verifyButton = one('[data-otp-verify]', verification);
        const codeRow = one('[data-otp-row]', verification);
        const message = one('[data-otp-message]', verification);
        const csrf = one('input[name="_token"]')?.value || '';
        const fullPhone = () => `+373${String(phoneInput?.value || '').replace(/\D/g, '').replace(/^373/, '')}`;

        requestButton?.addEventListener('click', async () => {
            requestButton.disabled = true;
            if (message) message.textContent = 'Trimitem codul…';
            const body = new FormData();
            body.append('_token', csrf);
            body.append('phone', fullPhone());
            try {
                const response = await fetch('/otp/request', { method: 'POST', body, headers: { Accept: 'application/json' } });
                const result = await response.json();
                if (!response.ok) throw new Error(result.message || 'Codul nu a putut fi trimis.');
                if (message) message.textContent = `${result.message}${result.debug_code ? ` Cod: ${result.debug_code}` : ''}`;
                if (codeRow) codeRow.hidden = false;
                codeInput?.focus();
            } catch (error) {
                if (message) message.textContent = error.message;
            } finally {
                requestButton.disabled = false;
            }
        });

        verifyButton?.addEventListener('click', async () => {
            verifyButton.disabled = true;
            const body = new FormData();
            body.append('_token', csrf);
            body.append('phone', fullPhone());
            body.append('code', codeInput?.value || '');
            try {
                const response = await fetch('/otp/verify', { method: 'POST', body, headers: { Accept: 'application/json' } });
                const result = await response.json();
                if (!response.ok) throw new Error(result.message || 'Codul nu este valid.');
                verification.classList.add('is-verified');
                if (message) message.textContent = `✓ ${result.message}`;
                if (phoneInput) phoneInput.disabled = true;
                if (codeInput) codeInput.disabled = true;
                verifyButton.disabled = true;
                if (requestButton) requestButton.disabled = true;
            } catch (error) {
                if (message) message.textContent = error.message;
                verifyButton.disabled = false;
            }
        });
    }
})();
