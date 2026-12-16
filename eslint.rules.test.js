import { ESLint } from 'eslint';
import { describe, expect, it } from 'vitest';

const lint = async (code, filePath) => {
    const [result] = await new ESLint().lintText(code, { filePath });
    return result.messages.filter((message) => message.ruleId === 'no-restricted-syntax');
};

describe('stale answer guard', { timeout: 60000 }, () => {
    it('refuses an awaited result assigned to .value in a page', async () => {
        const messages = await lint('const items = {};\nasync function go(fetchAll) { items.value = await fetchAll(); }\n', 'assets/vue/pages/Some.js');

        expect(messages).toHaveLength(1);
    });

    it('accepts a load through useApi', async () => {
        const messages = await lint('const items = {};\nasync function go(api) { await api.load("/a", items); }\n', 'assets/vue/pages/Some.js');

        expect(messages).toHaveLength(0);
    });

    it('lets responseCache assign its own awaited answers', async () => {
        const messages = await lint('const target = {};\nasync function go(fresh) { target.value = await fresh(); }\n', 'assets/vue/composables/responseCache.js');

        expect(messages).toHaveLength(0);
    });
});
