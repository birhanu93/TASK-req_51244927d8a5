// Lightweight fetch wrapper used by Livewire islands + offline tooling.
// Centralises the bearer header, JSON encoding, and the error contract so
// every call-site speaks the same protocol as the backend (401 -> expired,
// 403 -> blacklist/2FA, 422 -> validation, 423 -> locked).

export const API_PREFIX = '/api';

export class ApiError extends Error {
    constructor(message, { status, body } = {}) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.body = body;
    }
}

export function buildUrl(path, query = {}) {
    if (typeof path !== 'string' || !path.startsWith('/')) {
        throw new TypeError('path must start with "/"');
    }
    const base = path.startsWith(API_PREFIX) ? path : `${API_PREFIX}${path}`;
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(query)) {
        if (value === undefined || value === null || value === '') continue;
        params.set(key, String(value));
    }
    const qs = params.toString();
    return qs ? `${base}?${qs}` : base;
}

export function authHeader(token) {
    if (!token) return {};
    // We reject non-string tokens loudly rather than silently sending a
    // header that smuggles an object's .toString() through.
    if (typeof token !== 'string') {
        throw new TypeError('token must be a string');
    }
    return { Authorization: `Bearer ${token}` };
}

export function classifyStatus(status) {
    if (status === 401) return 'unauthenticated';
    if (status === 403) return 'forbidden';
    if (status === 422) return 'invalid';
    if (status === 423) return 'locked';
    if (status >= 500) return 'server_error';
    if (status >= 200 && status < 300) return 'ok';
    return 'other';
}

export async function request(path, {
    method = 'GET',
    token,
    body,
    query,
    fetchImpl = fetch,
} = {}) {
    const headers = {
        Accept: 'application/json',
        ...authHeader(token),
    };
    const init = { method, headers };
    if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
        init.body = JSON.stringify(body);
    }
    const response = await fetchImpl(buildUrl(path, query), init);
    const text = await response.text();
    const parsed = text ? safeJson(text) : null;
    if (!response.ok) {
        throw new ApiError(`HTTP ${response.status}`, {
            status: response.status,
            body: parsed,
        });
    }
    return parsed;
}

function safeJson(text) {
    try { return JSON.parse(text); } catch { return text; }
}
