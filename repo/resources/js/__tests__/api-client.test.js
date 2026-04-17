import { describe, expect, it, vi } from 'vitest';
import {
    ApiError,
    API_PREFIX,
    authHeader,
    buildUrl,
    classifyStatus,
    request,
} from '../api-client.js';

describe('buildUrl', () => {
    it('prefixes the API root when path is relative to api', () => {
        expect(buildUrl('/projects')).toBe('/api/projects');
    });

    it('does not double-prefix when /api is already present', () => {
        expect(buildUrl('/api/intents')).toBe('/api/intents');
    });

    it('encodes provided query parameters', () => {
        expect(buildUrl('/projects', { q: 'grid edge', category: 'energy' }))
            .toBe('/api/projects?q=grid+edge&category=energy');
    });

    it('skips nullish and empty query values', () => {
        expect(buildUrl('/projects', { q: 'solar', category: '', status: null, limit: undefined }))
            .toBe('/api/projects?q=solar');
    });

    it('rejects paths that do not start with /', () => {
        expect(() => buildUrl('projects')).toThrow(TypeError);
    });
});

describe('authHeader', () => {
    it('produces a Bearer header when a string token is given', () => {
        expect(authHeader('abc123')).toEqual({ Authorization: 'Bearer abc123' });
    });

    it('returns an empty object when no token is given', () => {
        expect(authHeader()).toEqual({});
        expect(authHeader(null)).toEqual({});
        expect(authHeader('')).toEqual({});
    });

    it('refuses non-string tokens to prevent object toString leaks', () => {
        expect(() => authHeader({ secret: 'x' })).toThrow(TypeError);
    });
});

describe('classifyStatus', () => {
    it.each([
        [200, 'ok'],
        [201, 'ok'],
        [401, 'unauthenticated'],
        [403, 'forbidden'],
        [422, 'invalid'],
        [423, 'locked'],
        [500, 'server_error'],
        [503, 'server_error'],
        [301, 'other'],
    ])('classifies %s as %s', (status, expected) => {
        expect(classifyStatus(status)).toBe(expected);
    });
});

describe('request', () => {
    const ok = (body) => ({
        ok: true, status: 200, text: async () => JSON.stringify(body),
    });

    it('sends a bearer header when a token is provided', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(ok({ status: 'ok' }));
        await request('/auth/revoke', { method: 'POST', token: 'tkn', fetchImpl });
        const [url, init] = fetchImpl.mock.calls[0];
        expect(url).toBe('/api/auth/revoke');
        expect(init.method).toBe('POST');
        expect(init.headers.Authorization).toBe('Bearer tkn');
        expect(init.headers.Accept).toBe('application/json');
    });

    it('serialises JSON bodies and sets the Content-Type header', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(ok({ data: { id: 1 } }));
        await request('/intents', {
            method: 'POST',
            token: 'tkn',
            body: { project_id: 42 },
            fetchImpl,
        });
        const [, init] = fetchImpl.mock.calls[0];
        expect(init.headers['Content-Type']).toBe('application/json');
        expect(init.body).toBe('{"project_id":42}');
    });

    it('returns parsed JSON on 2xx responses', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(ok({ data: { id: 99 } }));
        const body = await request('/projects/99', { token: 't', fetchImpl });
        expect(body).toEqual({ data: { id: 99 } });
    });

    it('throws ApiError with status + parsed body on 4xx', async () => {
        const fetchImpl = vi.fn().mockResolvedValue({
            ok: false, status: 422,
            text: async () => JSON.stringify({ errors: { title: ['required'] } }),
        });
        await expect(request('/projects', {
            method: 'POST', token: 't', body: {}, fetchImpl,
        })).rejects.toMatchObject({
            name: 'ApiError',
            status: 422,
            body: { errors: { title: ['required'] } },
        });
    });

    it('preserves non-JSON error bodies verbatim', async () => {
        const fetchImpl = vi.fn().mockResolvedValue({
            ok: false, status: 500, text: async () => '<html>boom</html>',
        });
        let caught;
        try {
            await request('/health', { fetchImpl });
        } catch (e) {
            caught = e;
        }
        expect(caught).toBeInstanceOf(ApiError);
        expect(caught.status).toBe(500);
        expect(caught.body).toBe('<html>boom</html>');
    });
});

describe('module constants', () => {
    it('exposes /api as the documented prefix', () => {
        expect(API_PREFIX).toBe('/api');
    });
});
