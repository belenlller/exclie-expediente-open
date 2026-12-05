import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

// Enable credentials for all requests (required for cookies)
window.axios.defaults.withCredentials = true;

// CRITICAL: Enable automatic XSRF-TOKEN cookie handling
// This makes Axios read the XSRF-TOKEN cookie and send it as X-XSRF-TOKEN header
// This is MORE RELIABLE than the meta tag because Laravel updates the cookie
// automatically when the session regenerates (after login)
window.axios.defaults.withXSRFToken = true;

// Configure the cookie name that Axios should read for XSRF token
// Laravel by default encrypts the XSRF-TOKEN cookie, so Axios needs to read it correctly
window.axios.defaults.xsrfCookieName = 'XSRF-TOKEN';
window.axios.defaults.xsrfHeaderName = 'X-XSRF-TOKEN';

// NOTE: We intentionally DO NOT set X-CSRF-TOKEN from the meta tag anymore
// because that token becomes stale after login when the session regenerates.
// Axios will use the XSRF-TOKEN cookie (sent as X-XSRF-TOKEN header) instead.

// Axios interceptor to handle 419 errors gracefully
axios.interceptors.response.use(
    (response) => {
        return response;
    },
    (error) => {
        if (error.response && error.response.status === 419) {
            console.warn('CSRF token mismatch (419). Attempting to refresh...');
            // Clear any stale token and let user retry
            // The cookie XSRF-TOKEN should already be valid
        }
        return Promise.reject(error);
    }
);
