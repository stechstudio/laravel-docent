/* ---------------------------------------------------------------------------
 * Contact support form, in the reader's slide-over panel and the widget.
 *
 * A draft lives in sessionStorage, so a reload or a full page change keeps
 * what was typed until it is sent. The captcha script loads only when the
 * form first opens: Docent makes no third-party requests until then.
 * ------------------------------------------------------------------------- */

const DRAFT_VERSION = 1;
const str = (key, fallback) => window.docentUiStrings?.[key] ?? fallback;

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function focusableElements(root) {
    return Array.from(root?.querySelectorAll(
        'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]):not([tabindex="-1"]), select:not([disabled]), iframe, [tabindex]:not([tabindex="-1"])',
    ) || []).filter((element) => !element.hidden && element.getClientRects().length > 0);
}

/* One script load per page, shared by every form instance. The providers
 * call `onload` once their explicit-render API is ready, which for
 * reCAPTCHA is later than the script's own load event. */
const captchaLoads = {};

function loadCaptcha({ script, global }) {
    if (window[global]?.render) return Promise.resolve(window[global]);
    if (captchaLoads[script]) return captchaLoads[script];

    captchaLoads[script] = new Promise((resolve, reject) => {
        const callback = `docentCaptchaReady${Object.keys(captchaLoads).length}`;
        const timer = setTimeout(() => reject(new Error('Captcha timed out')), 15000);

        window[callback] = () => {
            clearTimeout(timer);
            delete window[callback];
            resolve(window[global]);
        };

        const element = document.createElement('script');
        element.src = `${script}${script.includes('?') ? '&' : '?'}onload=${callback}`;
        element.async = true;
        element.defer = true;
        element.onerror = () => {
            clearTimeout(timer);
            delete captchaLoads[script];
            reject(new Error('Captcha failed to load'));
        };
        document.head.appendChild(element);
    });

    return captchaLoads[script];
}

function hostUrl() {
    try {
        return window.parent !== window ? window.parent.location.href : null;
    } catch (error) {
        return null;
    }
}

export function registerDocentContact(Alpine) {
    Alpine.data('docentContact', (config) => ({
        open: false,
        sending: false,
        sent: false,
        sentMessage: '',
        error: '',
        errors: {},
        values: { name: '', email: '', subject: '', message: '', docent_contact_ref: '', fields: { ...(config.fields || {}) } },
        captchaState: 'idle',
        captchaToken: '',
        _captchaId: null,
        _captcha: null,
        _invoker: null,
        _persistTimer: null,
        _loadedAt: Date.now(),

        init() {
            this.restoreDraft();
            this.$watch('values', () => {
                clearTimeout(this._persistTimer);
                this._persistTimer = setTimeout(() => this.persistDraft(), 250);
            });
        },

        draftKey() {
            return `docent:contact:${config.site}:draft:v${DRAFT_VERSION}`;
        },

        restoreDraft() {
            try {
                const draft = JSON.parse(sessionStorage.getItem(this.draftKey()) || 'null');
                if (!draft || typeof draft !== 'object') return;

                for (const key of ['name', 'email', 'subject', 'message']) {
                    if (typeof draft[key] === 'string') this.values[key] = draft[key];
                }
                for (const key of Object.keys(this.values.fields)) {
                    if (draft.fields && key in draft.fields) this.values.fields[key] = draft.fields[key];
                }
            } catch (error) {}
        },

        persistDraft() {
            if (this.sent) return;
            const { docent_contact_ref: _trap, ...draft } = this.values;
            try {
                sessionStorage.setItem(this.draftKey(), JSON.stringify(draft));
            } catch (error) {}
        },

        clearDraft() {
            clearTimeout(this._persistTimer);
            try {
                sessionStorage.removeItem(this.draftKey());
            } catch (error) {}
        },

        /* Search and the Assistant open the form with what the reader was
         * asking, so they don't have to type it again. */
        openContact(detail = {}) {
            if (this.open) return;
            const subject = String(detail?.subject || '').trim().replace(/\s+/g, ' ').slice(0, 255);
            if (subject && this.values.subject === '' && !this.sent) this.values.subject = subject;
            this._invoker = detail?.invoker || document.activeElement;
            this.open = true;
            this.lockBody(true);
            this.renderCaptcha();
            this.$nextTick(() => {
                if (this.sent) this.$refs.sentHeading?.focus();
                else (this.firstEmptyField() || this.$refs.first)?.focus();
            });
        },

        close() {
            if (!this.open) return;
            this.open = false;
            this.lockBody(false);
            if (this.sent) this.reset(false);
            // Let the Assistant restore its own scroll lock beneath us.
            if (config.mode === 'reader') window.dispatchEvent(new CustomEvent('docent:surface-closed'));
            this.$nextTick(() => this._invoker?.focus?.());
        },

        reset(focus) {
            this.sent = false;
            this.sentMessage = '';
            this.error = '';
            this.errors = {};
            this.values.subject = '';
            this.values.message = '';
            this.values.docent_contact_ref = '';
            for (const [key, initial] of Object.entries(config.fields || {})) this.values.fields[key] = initial;
            this.resetCaptcha();
            if (focus) this.$nextTick(() => (this.firstEmptyField() || this.$refs.first)?.focus());
        },

        clearError(target) {
            const key = target?.dataset?.contactError;
            if (!key || !(key in this.errors)) return;
            delete this.errors[key];
            if (Object.keys(this.errors).length === 0) this.error = '';
        },

        firstEmptyField() {
            return Array.from(this.$root.querySelectorAll('form input:not([type="hidden"]):not([tabindex="-1"]), form textarea, form select'))
                .find((element) => element.getClientRects().length > 0 && element.type !== 'checkbox' && element.value === '');
        },

        /* The attribute tells the Assistant an Escape belongs to this form,
         * which sits above it. */
        lockBody(locked) {
            document.documentElement.toggleAttribute('data-docent-contact-open', locked);
            if (config.mode !== 'reader') return;
            document.body.style.overflow = locked ? 'hidden' : '';
        },

        trap(event) {
            const focusable = focusableElements(this.$refs.panel);
            if (focusable.length === 0) return;
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        },

        async renderCaptcha() {
            if (!config.captcha || !this.$refs.captcha || this.captchaState === 'loading' || this.captchaState === 'ready') return;

            this.captchaState = 'loading';
            try {
                this._captcha = await loadCaptcha(config.captcha);
                this._captchaId = this._captcha.render(this.$refs.captcha, {
                    sitekey: config.captcha.site_key,
                    theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                    callback: (token) => {
                        this.captchaToken = token;
                        delete this.errors.captcha;
                    },
                    'expired-callback': () => { this.captchaToken = ''; },
                    'error-callback': () => { this.captchaToken = ''; },
                });
                this.captchaState = 'ready';
            } catch (error) {
                this.captchaState = 'failed';
            }
        },

        resetCaptcha() {
            this.captchaToken = '';
            if (this._captcha && this._captchaId !== null) {
                try {
                    this._captcha.reset(this._captchaId);
                } catch (error) {}
            }
        },

        pageUrl() {
            return config.mode === 'widget' ? config.pageUrl : window.location.href;
        },

        pageSlug() {
            return config.mode === 'widget'
                ? String(document.body.dataset.widgetSlug || '')
                : String(document.body.dataset.docentSlug || '');
        },

        async submit() {
            if (this.sending) return;

            this.sending = true;
            this.error = '';
            this.errors = {};

            // The server takes a send sooner than `minSeconds` after the page
            // loaded for a bot and drops it. A person with a restored draft
            // can get there that fast, so hold their send until it is safe.
            const wait = (config.minSeconds || 0) * 1000 + 300 - (Date.now() - this._loadedAt);
            if (wait > 0) await new Promise((resolve) => setTimeout(resolve, wait));

            let response;
            let data = {};
            try {
                response = await fetch(config.url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                    },
                    body: JSON.stringify({
                        ...this.values,
                        started: config.started,
                        captcha_token: this.captchaToken,
                        mode: config.mode,
                        page_slug: this.pageSlug(),
                        page_url: this.pageUrl(),
                        host_url: config.mode === 'widget' ? hostUrl() : null,
                    }),
                });
                data = await response.json().catch(() => ({}));
            } catch (error) {
                this.sending = false;
                this.error = str('contact_failed', 'We couldn’t send your message. Please try again in a moment.');
                return;
            }

            this.sending = false;

            if (response.ok) {
                this.sent = true;
                this.sentMessage = data.message || '';
                this.clearDraft();
                // x-show settles the swap a frame later; focus after it so a
                // screen reader announces the confirmation.
                this.$nextTick(() => requestAnimationFrame(() => this.$refs.sentHeading?.focus()));
                return;
            }

            if (response.status === 422 && data.errors) {
                for (const [key, messages] of Object.entries(data.errors)) {
                    this.errors[key] = Array.isArray(messages) ? messages[0] : String(messages);
                }
                if (this.errors.captcha) this.resetCaptcha();
                this.error = Object.keys(this.errors).length > 1 ? str('contact_invalid', 'Please fix the highlighted fields.') : '';
                this.$nextTick(() => this.$root.querySelector('[aria-invalid="true"]')?.focus());
                return;
            }

            if (response.status === 419) {
                this.error = str('contact_expired', 'This page has been open a while. Reload it and try again; your message is saved.');
                return;
            }

            this.resetCaptcha();
            // Only the throttle and delivery failures carry wording meant for
            // a visitor; anything else (a crash, a debug page) gets ours.
            this.error = ([429, 503].includes(response.status) && data.message)
                || str('contact_failed', 'We couldn’t send your message. Please try again in a moment.');
        },
    }));
}
