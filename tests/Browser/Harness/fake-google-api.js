/*
 * Plays Google's api.js in the browser tests (see FakeGoogle.php, which serves it and verifies
 * the tokens it issues). It defines `grecaptcha` and appends the badge to the body, as the real
 * script does, and takes its behaviour from the query string of its own URL:
 *
 *   render      the site key, as in the real URL: a token is only issued for that key
 *   score       the score the tokens are worth (0.9)
 *   behaviour   `instant` (the token is there at once, with no task in between, where the real
 *               script always takes one), `slow` (a token takes 300 ms), `hang` (execute never
 *               answers) or `refuse` (execute rejects, at once)
 */
(() => {
    const params = new URL(document.currentScript.src).searchParams;

    // The log the tests read back; it outlives the navigation of a submission (see app.js).
    const log = (entry) => {
        const entries = JSON.parse(sessionStorage.getItem('harness.log') ?? '[]');
        entries.push(entry);
        sessionStorage.setItem('harness.log', JSON.stringify(entries));
    };

    window.__fakeGoogle = { loads: (window.__fakeGoogle?.loads ?? 0) + 1 };

    window.grecaptcha = {
        ready(callback) {
            setTimeout(callback, 0);
        },
        execute(siteKey, options) {
            log({ event: 'execute', siteKey, action: options.action });

            if (siteKey !== params.get('render')) {
                return Promise.reject(new Error(`Invalid site key or not loaded in api.js: ${siteKey}`));
            }
            if ('hang' === params.get('behaviour')) {
                return new Promise(() => {});
            }
            if ('refuse' === params.get('behaviour')) {
                return Promise.reject(new Error('reCAPTCHA refused to issue a token.'));
            }

            const token = JSON.stringify({
                id: `${Date.now()}-${Math.random().toString(36).slice(2)}`,
                action: options.action,
                score: Number(params.get('score') ?? 0.9),
            });

            if ('instant' === params.get('behaviour')) {
                return Promise.resolve(token);
            }

            return new Promise((resolve) => {
                setTimeout(() => resolve(token), 'slow' === params.get('behaviour') ? 300 : 0);
            });
        },
    };

    const badge = document.createElement('div');
    badge.className = 'grecaptcha-badge';
    document.body.appendChild(badge);
})();
