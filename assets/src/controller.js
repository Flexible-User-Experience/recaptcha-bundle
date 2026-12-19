import { Controller } from '@hotwired/stimulus';

/*
 * Stimulus controller of FlexibleUx\RecaptchaBundle\Form\Type\Recaptcha3Type, bound to the hidden
 * input of the field.
 *
 * It loads reCAPTCHA as soon as the field is on the page and asks for a token when the form is
 * submitted, not before: a token lives two minutes and is good for one verification, so one
 * obtained on page load is often stale by the time a visitor has filled the form in.
 *
 * The submission is held while the token is on its way, then issued again with the same submit
 * button. It is never held for good: if reCAPTCHA cannot be loaded or does not answer in time,
 * the form goes without a token and the server answers with a message saying so.
 */

/**
 * The api.js this module added to the page, shared by every field on it:
 * `{ script, ready, loaded, body }`. Null until the first field connects, and whenever the
 * application loads reCAPTCHA by itself.
 */
let injected = null;

function inject(src, nonce) {
    const script = document.createElement('script');
    script.src = src;
    script.async = true;
    if (nonce) {
        script.nonce = nonce;
    }

    const entry = { script, ready: null, loaded: false, body: null };
    entry.ready = new Promise((resolve, reject) => {
        script.addEventListener('load', () => {
            if ('function' !== typeof window.grecaptcha?.ready) {
                reject(new Error(`${src} did not define grecaptcha.`));

                return;
            }

            window.grecaptcha.ready(() => {
                entry.loaded = true;
                // The body reCAPTCHA has appended its badge to.
                entry.body = document.body;
                resolve(window.grecaptcha);
            });
        });
        script.addEventListener('error', () => reject(new Error(`reCAPTCHA could not be loaded from ${src}.`)));
    });
    // A failed load is forgotten, so that the next field or the next submission tries again.
    entry.ready.catch(() => {
        script.remove();
        if (injected === entry) {
            injected = null;
        }
    });

    injected = entry;
    document.head.appendChild(script);

    return entry.ready;
}

/**
 * Resolves to `grecaptcha` once it can issue tokens, loading api.js the first time.
 */
function loadApi(src, nonce) {
    if (null === injected) {
        // The application loads reCAPTCHA by itself: its copy is used as it is.
        if ('function' === typeof window.grecaptcha?.ready) {
            return new Promise((resolve) => {
                window.grecaptcha.ready(() => resolve(window.grecaptcha));
            });
        }

        return inject(src, nonce);
    }

    // reCAPTCHA appended its badge to the body, and with it the frame it talks to Google
    // through. A Turbo visit replaces that body: what is left in `window.grecaptcha` then has
    // nothing to talk through. Start over from a clean slate, as on a first load.
    if (injected.loaded && injected.body !== document.body && null === document.querySelector('.grecaptcha-badge')) {
        injected.script.remove();
        injected = null;
        delete window.grecaptcha;
        delete window.___grecaptcha_cfg;

        return inject(src, nonce);
    }

    return injected.ready;
}

export default class extends Controller {
    static values = {
        siteKey: String,
        action: String,
        src: String,
        nonce: String,
        // Milliseconds a submission waits for its token before going on without one.
        timeout: { type: Number, default: 5000 },
    };

    connect() {
        this.form = this.element.form;
        if (!this.form) {
            return;
        }

        this.pending = false;
        this.passing = false;
        this.onSubmit = this.onSubmit.bind(this);
        // Capturing, so that it runs ahead of every other listener of the submission (Turbo's,
        // the application's own): they only see the one issued again once the token is in.
        this.form.addEventListener('submit', this.onSubmit, true);

        // Ahead of the submission: the token is then a matter of milliseconds, and reCAPTCHA
        // scores a visitor better the longer it has seen them on the page.
        loadApi(this.srcValue, this.nonceValue).catch(() => {});
    }

    disconnect() {
        this.form?.removeEventListener('submit', this.onSubmit, true);
        this.form = null;
    }

    onSubmit(event) {
        if (this.passing) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        // A second click while the token of the first is on its way.
        if (this.pending) {
            return;
        }
        this.pending = true;

        const form = this.form;
        const submitter = event.submitter;

        this.fetchToken()
            .then(
                (token) => {
                    this.element.value = token;
                    this.dispatch('token', { prefix: 'recaptcha3', detail: { token, action: this.actionValue } });

                    return true;
                },
                (error) => {
                    this.element.value = '';

                    // Cancel the event to keep the form from being sent without a token.
                    return !this.dispatch('error', { prefix: 'recaptcha3', detail: { error }, cancelable: true }).defaultPrevented;
                },
            )
            .then((submit) => {
                // In a task of its own. When reCAPTCHA answers or fails at once, this still runs
                // while the browser dispatches the submit event being held, and a submission
                // requested from inside the event of another is silently dropped.
                setTimeout(() => {
                    this.pending = false;
                    if (submit) {
                        this.resubmit(form, submitter);
                    }
                }, 0);
            });
    }

    fetchToken() {
        let timer;
        const timeout = new Promise((resolve, reject) => {
            timer = setTimeout(() => reject(new Error('reCAPTCHA did not answer in time.')), this.timeoutValue);
        });
        const token = loadApi(this.srcValue, this.nonceValue)
            .then((grecaptcha) => grecaptcha.execute(this.siteKeyValue, { action: this.actionValue }))
            .then((value) => {
                if ('string' !== typeof value || '' === value) {
                    throw new Error('reCAPTCHA returned no token.');
                }

                return value;
            });

        return Promise.race([token, timeout]).finally(() => clearTimeout(timer));
    }

    resubmit(form, submitter) {
        // The page moved on while the token was on its way.
        if (!form.isConnected) {
            return;
        }

        this.passing = true;
        try {
            try {
                form.requestSubmit(submitter);
            } catch {
                // The button is gone, or no longer a submit button of this form.
                form.requestSubmit();
            }
        } finally {
            this.passing = false;
        }
    }
}
