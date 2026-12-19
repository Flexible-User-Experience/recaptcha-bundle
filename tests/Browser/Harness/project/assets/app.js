import { startStimulusApp } from '@symfony/stimulus-bundle';

// What the browser tests read back. A submission leaves the page, so the log is kept in
// sessionStorage, which outlives the navigation; fake-google-api.js writes to it too.
const log = (entry) => {
    const entries = JSON.parse(sessionStorage.getItem('harness.log') ?? '[]');
    entries.push(entry);
    sessionStorage.setItem('harness.log', JSON.stringify(entries));
};

// A submission as the rest of the application sees it: a listener at the document, on the
// way up, which is where Turbo has its own.
document.addEventListener('submit', (event) => {
    log({ event: 'submit', button: event.submitter?.id ?? null, token: event.target.elements['contact[recaptcha]']?.value ?? null });
});
document.addEventListener('recaptcha3:token', (event) => {
    log({ event: 'token', token: event.detail.token, action: event.detail.action });
});
document.addEventListener('recaptcha3:error', (event) => {
    log({ event: 'error', message: event.detail.error.message });
    if (window.__harness.keepFormsWithoutToken) {
        event.preventDefault();
    }
});

window.__harness = { app: startStimulusApp(), keepFormsWithoutToken: false };
