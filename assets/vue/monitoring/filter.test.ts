import type { Breadcrumb, ErrorEvent } from '@sentry/vue';
import { describe, expect, it, vi } from 'vitest';
import { ApiError } from '../infrastructure/http.ts';
import { beforeBreadcrumb, beforeSend } from './filter.ts';

vi.mock('../../progress-bar.js', () => ({ begin: vi.fn(), end: vi.fn() }));
vi.mock('../application/useNavigation.ts', () => ({ visit: vi.fn() }));
vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

const event = (extra: Partial<ErrorEvent> = {}): ErrorEvent => ({ type: undefined, ...extra });

describe('beforeSend', () => {
    it('drops what the app already answers', () => {
        expect(beforeSend(event(), { originalException: new ApiError('Invalid', 422) })).toBeNull();
        expect(beforeSend(event(), { originalException: new ApiError('Offline') })).toBeNull();
    });

    it('drops aborted fetches', () => {
        expect(beforeSend(event(), { originalException: new DOMException('aborted', 'AbortError') })).toBeNull();
    });

    it.each(['chrome-extension://abc/content.js', 'moz-extension://abc/content.js'])('drops an error thrown from %s', (filename) => {
        const thrown = event({ exception: { values: [{ stacktrace: { frames: [{ filename }] } }] } });

        expect(beforeSend(thrown, { originalException: new Error('boom') })).toBeNull();
    });

    it('keeps an error of the app', () => {
        const thrown = event({ exception: { values: [{ stacktrace: { frames: [{ filename: '/build/app.js' }] } }] } });

        expect(beforeSend(thrown, { originalException: new Error('boom') })).toBe(thrown);
    });

    it('keeps no query string, cookie, header, form value or user', () => {
        const sent = beforeSend(event({
            user: { id: '1', email: 'a@b.c', ip_address: '1.2.3.4' },
            request: {
                url: 'https://app.test/oauth/callback?code=secret#frag',
                query_string: 'code=secret',
                cookies: { session: 'x' },
                headers: { Authorization: 'Bearer x' },
                data: { name: 'typed' },
            },
            breadcrumbs: [
                { category: 'fetch', data: { url: '/api/orders?token=secret' } },
                { category: 'ui.input', message: 'input#name' },
                { category: 'console', message: 'secret' },
                { category: 'navigation', data: { from: '/a?code=1', to: '/b?code=2' } },
            ],
        }), {});

        expect(sent?.user).toBeUndefined();
        expect(sent?.request).toEqual({ url: 'https://app.test/oauth/callback' });
        expect(sent?.breadcrumbs).toEqual([{ category: 'navigation', data: { from: '/a', to: '/b' } }]);
    });

    it('sends an empty request when the event had no url', () => {
        expect(beforeSend(event({ request: { headers: { A: 'b' } } }), {})?.request).toEqual({});
    });
});

describe('beforeBreadcrumb', () => {
    it.each(['fetch', 'xhr', 'ui.input', 'console'])('drops %s', (category) => {
        expect(beforeBreadcrumb({ category })).toBeNull();
    });

    it('keeps a click', () => {
        const click: Breadcrumb = { category: 'ui.click', message: 'button.save' };

        expect(beforeBreadcrumb(click)).toBe(click);
    });
});
