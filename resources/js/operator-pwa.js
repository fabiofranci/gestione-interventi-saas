const root = document.documentElement;
const tenant = root.dataset.tenantSlug ?? '';
const version = root.dataset.pwaVersion ?? 'dev';
const operatorPath = tenant ? `/t/${tenant}/operatore` : '';
const isIosSafari = /iphone|ipad|ipod/i.test(navigator.userAgent)
    && /safari/i.test(navigator.userAgent)
    && !/crios|fxios|edgios/i.test(navigator.userAgent);
const isStandalone = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
const secureContext = window.isSecureContext || ['localhost', '127.0.0.1'].includes(location.hostname);
const supported = secureContext && 'serviceWorker' in navigator;
const updatedAtKey = `gi_pwa_updated_at:${tenant}`;
const installOutcomeKey = `gi_pwa_install_outcome:${tenant}`;
let installPrompt = null;
let reloading = false;

function setText(id, value) {
    const element = document.getElementById(id);
    if (element) element.textContent = value;
}

function formatDateTime(value) {
    if (!value) return 'non disponibile';
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? 'non disponibile' : new Intl.DateTimeFormat('it-IT', { dateStyle: 'short', timeStyle: 'short' }).format(date);
}

function renderInstallState() {
    const standalone = isStandalone();
    const installButton = document.getElementById('pwa-install-button');
    const iosGuide = document.getElementById('ios-install-guide');

    setText('pwa-browser-status', supported ? 'Compatibile' : 'Non compatibile');
    const installOutcome = localStorage.getItem(installOutcomeKey);
    setText('pwa-install-status', standalone ? 'Installata' : installOutcome === 'accepted' ? 'Installazione accettata' : 'Usata nel browser');
    setText('pwa-standalone-status', standalone ? 'Attiva' : 'Non attiva');
    setText('pwa-version-status', version);
    setText('pwa-updated-status', formatDateTime(localStorage.getItem(updatedAtKey)));

    if (installButton) installButton.hidden = standalone || !installPrompt;
    if (iosGuide) iosGuide.hidden = standalone || !isIosSafari;
}

async function renderStorageStatus() {
    if (!navigator.storage?.estimate) {
        setText('pwa-storage-status', 'Non disponibile');
        return;
    }

    try {
        const estimate = await navigator.storage.estimate();
        const used = (estimate.usage ?? 0) / 1024 / 1024;
        const quota = (estimate.quota ?? 0) / 1024 / 1024;
        setText('pwa-storage-status', `${used.toFixed(1)} MB di ${quota.toFixed(0)} MB`);
    } catch {
        setText('pwa-storage-status', 'Non disponibile');
    }
}

function showUpdate(registration) {
    const banner = document.getElementById('pwa-update-banner');
    const button = document.getElementById('pwa-update-button');
    if (!banner || !button || !registration.waiting) return;

    banner.hidden = false;
    button.onclick = () => {
        button.disabled = true;
        registration.waiting?.postMessage({ type: 'SKIP_WAITING' });
    };
}

async function registerServiceWorker() {
    if (!tenant || !supported || !operatorPath) {
        setText('pwa-worker-status', 'Non disponibile');
        return;
    }

    try {
        const registrations = await navigator.serviceWorker.getRegistrations();
        await Promise.all(registrations
            .filter(item => new URL(item.scope).pathname === '/')
            .map(item => item.unregister()));

        const worker = `/service-worker.js?tenant=${encodeURIComponent(tenant)}&version=${encodeURIComponent(version)}`;
        const registration = await navigator.serviceWorker.register(worker, { scope: operatorPath });
        setText('pwa-worker-status', registration.active ? 'Attivo' : 'Installazione in corso');
        if (!localStorage.getItem(updatedAtKey)) localStorage.setItem(updatedAtKey, new Date().toISOString());
        renderInstallState();
        showUpdate(registration);

        registration.addEventListener('updatefound', () => {
            const installing = registration.installing;
            installing?.addEventListener('statechange', () => {
                if (installing.state === 'installed' && navigator.serviceWorker.controller) showUpdate(registration);
            });
        });

        navigator.serviceWorker.addEventListener('controllerchange', () => {
            if (reloading) return;
            reloading = true;
            localStorage.setItem(updatedAtKey, new Date().toISOString());
            location.reload();
        });
    } catch {
        setText('pwa-worker-status', 'Non attivo');
    }
}

window.addEventListener('beforeinstallprompt', event => {
    event.preventDefault();
    installPrompt = event;
    renderInstallState();
});

window.addEventListener('appinstalled', () => {
    installPrompt = null;
    renderInstallState();
});

document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('pwa-install-button')?.addEventListener('click', async () => {
        if (!installPrompt) return;
        await installPrompt.prompt();
        const choice = await installPrompt.userChoice;
        localStorage.setItem(installOutcomeKey, choice.outcome);
        installPrompt = null;
        renderInstallState();
    });

    renderInstallState();
    renderStorageStatus();
    registerServiceWorker();
});
