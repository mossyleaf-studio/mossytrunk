import { beforeEach, describe, expect, it } from 'vitest';
import { coloursOf } from '../domain/themeHarness.ts';
import { deferred, env, reply, setup, sentHeaders } from './useApiHarness.ts';

beforeEach(setup);

const saveTheme = async () => (await import('./theme.ts')).saveTheme(coloursOf('fjord'));
const saveLanguage = async () => (await import('./api/language.ts')).saveLanguage('en');
const saved = async () => reply(null, { status: 204 });

describe('saving the theme', () => {
    it('asks for no refresh, sends nothing else and keeps the remembered data', async () => {
        const target = { value: null as unknown };
        await env.api.load('/a', target);
        env.fetchMock.mockClear();
        env.fetchMock.mockImplementationOnce(saved);

        await saveTheme();

        expect(env.fetchMock).toHaveBeenCalledOnce();
        expect(sentHeaders(0)).not.toHaveProperty('X-Refresh');
        expect(target.value).toEqual({ ok: true });
        env.fetchMock.mockImplementationOnce(() => deferred().promise);
        const again = { value: null as unknown };
        void env.api.load('/a', again);
        expect(again.value).toEqual({ ok: true });
    });

    it('lets a load in progress finish with its own answer', async () => {
        const answer = deferred();
        env.fetchMock.mockImplementationOnce(() => answer.promise);
        const target = { value: null as unknown };
        const loading = env.api.load('/a', target);
        env.fetchMock.mockImplementationOnce(saved);

        await saveTheme();
        answer.resolve(reply({ first: true }));
        await loading;

        expect(target.value).toEqual({ first: true });
        expect(env.fetchMock).toHaveBeenCalledTimes(2);
    });

    it('does not discard the refresh of an older save that answers after it', async () => {
        await env.api.load('/a', { value: null });
        const older = deferred();
        env.fetchMock.mockImplementationOnce(() => older.promise);
        const writing = env.api.post('/w');
        env.fetchMock.mockImplementationOnce(saved);

        await saveTheme();
        older.resolve(reply({ data: null, refreshed: { '/a': { fresh: true } } }, { headers: { 'X-Refreshed': '1' } }));
        await writing;
        env.fetchMock.mockClear();
        const target = { value: null as unknown };
        await env.api.load('/a', target);

        expect(target.value).toEqual({ fresh: true });
        expect(env.fetchMock).not.toHaveBeenCalled();
    });
});

describe('saving the language', () => {
    it('asks for no refresh and forgets the data of the old language', async () => {
        await env.api.load('/a', { value: null });
        env.fetchMock.mockClear();
        env.fetchMock.mockImplementationOnce(saved);

        await saveLanguage();

        expect(sentHeaders(0)).not.toHaveProperty('X-Refresh');
        env.fetchMock.mockImplementationOnce(() => deferred().promise);
        const target = { value: null };
        void env.api.load('/a', target);
        expect(target.value).toBeNull();
    });
});
