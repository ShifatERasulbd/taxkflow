import React from 'react';
import ReactDOM from 'react-dom/client';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

import App from './App.jsx';

// Laravel/ Sanctum CSRF protection: every same-origin mutating fetch gets the page's CSRF token.
// This is needed for fetch-based auth/API calls because fetch does not copy Axios's XSRF header behavior.
const nativeFetch = window.fetch.bind(window);
window.fetch = (input, init = {}) => {
    const method = String(init.method ?? 'GET').toUpperCase();
    if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
        const url = typeof input === 'string' ? input : input.url;
        if (typeof url === 'string' && (url.startsWith('/') || url.startsWith(window.location.origin))) {
            const headers = new Headers(init.headers ?? {});
            if (!headers.has('X-CSRF-TOKEN') && !headers.has('X-XSRF-TOKEN')) {
                const cookieToken = document.cookie
                    .split('; ')
                    .find((row) => row.startsWith('XSRF-TOKEN='))
                    ?.slice('XSRF-TOKEN='.length);
                const metaToken = document.querySelector('meta[name="csrf-token"]')?.content;
                // The cookie is encrypted, and Laravel only decrypts it from X-XSRF-TOKEN. X-CSRF-TOKEN is
                // for the plain token and is read first, so the cookie value there always ends in a 419.
                if (cookieToken) headers.set('X-XSRF-TOKEN', decodeURIComponent(cookieToken));
                else if (metaToken) headers.set('X-CSRF-TOKEN', metaToken);
            }
            if (!headers.has('X-Requested-With')) headers.set('X-Requested-With', 'XMLHttpRequest');
            init = { ...init, headers };
        }
    }
    return nativeFetch(input, init);
};

window.Pusher = Pusher;

const reverbKey = String(import.meta.env.VITE_REVERB_APP_KEY ?? '').trim();
const configuredReverbHost = String(import.meta.env.VITE_REVERB_HOST ?? '').trim();
const localReverbHosts = new Set(['localhost', '127.0.0.1', '0.0.0.0']);
const reverbHost = !configuredReverbHost || localReverbHosts.has(configuredReverbHost)
    ? window.location.hostname
    : configuredReverbHost;
// A public domain with only a local Reverb host configured (shared hosting) has no websocket server; chat polls there.
const pageHost = window.location.hostname;
const onPublicDomain = pageHost.includes('.')
    && !/^[\d.]+$/.test(pageHost)
    && !/\.(local|localhost|test|lan)$/.test(pageHost);
const reverbAvailable = !onPublicDomain
    || (configuredReverbHost !== '' && !localReverbHosts.has(configuredReverbHost));
const reverbScheme = String(import.meta.env.VITE_REVERB_SCHEME ?? window.location.protocol.replace(':', ''))
    .toLowerCase() === 'https'
    ? 'https'
    : 'http';
const reverbPort = Number(import.meta.env.VITE_REVERB_PORT ?? (reverbScheme === 'https' ? 443 : 80));

window.Echo = reverbKey && reverbAvailable
    ? new Echo({
        broadcaster: 'reverb',
        key: reverbKey,
        wsHost: reverbHost,
        wsPort: reverbPort,
        wssPort: reverbPort,
        forceTLS: reverbScheme === 'https',
        enabledTransports: reverbScheme === 'https' ? ['wss'] : ['ws'],
        auth: {
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                'X-Requested-With': 'XMLHttpRequest',
            },
        },
    })
    : null;

const rootElement = document.getElementById('app');

if (rootElement) {
    ReactDOM.createRoot(rootElement).render(
        React.createElement(
            React.StrictMode,
            null,
            React.createElement(App)
        )
    );
}
