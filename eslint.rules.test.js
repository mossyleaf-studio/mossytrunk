import { spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { ESLint } from 'eslint';
import { describe, expect, it } from 'vitest';

const standIns = {
    'assets/vue/presentation/pages/Some.vue': 'assets/vue/presentation/pages/DesignsPage.vue',
    'assets/vue/presentation/pages/Some.ts': 'assets/vue/presentation/pages/StockCheckPage.dom.test.ts',
    'assets/vue/presentation/components/Some.vue': 'assets/vue/presentation/components/ui/StatusBadge.vue',
    'assets/vue/presentation/components/some/Some.vue': 'assets/vue/presentation/components/ui/StatusBadge.vue',
    'assets/vue/presentation/components/ui/Some.vue': 'assets/vue/presentation/components/ui/StatusBadge.vue',
    'assets/vue/presentation/components/products/Some.vue': 'assets/vue/presentation/components/products/CategoryForm.vue',
    'assets/vue/presentation/components/reports/Some.vue': 'assets/vue/presentation/components/reports/EventHeat.vue',
    'assets/vue/presentation/components/designs/Some.vue': 'assets/vue/presentation/components/designs/DesignForm.vue',
    'assets/vue/presentation/layouts/Typed.vue': 'assets/vue/presentation/layouts/AppLayout.vue',
    'assets/vue/presentation/composables/some.ts': 'assets/vue/presentation/composables/useSort.ts',
    'assets/vue/presentation/composables/useThing.ts': 'assets/vue/presentation/composables/useSort.ts',
    'assets/vue/application/some.ts': 'assets/vue/application/useToast.ts',
    'assets/vue/application/useThing.ts': 'assets/vue/application/useToast.ts',
    'assets/vue/infrastructure/some.ts': 'assets/vue/infrastructure/theme.ts',
    'assets/vue/infrastructure/useThing.ts': 'assets/vue/infrastructure/theme.ts',
    'assets/vue/infrastructure/api/some.ts': 'assets/vue/infrastructure/api/orders.ts',
    'assets/vue/domain/some.ts': 'assets/vue/domain/cents.ts',
    'assets/vue/i18n/some.ts': 'assets/vue/i18n/locale.ts',
};

const lintResults = async (code, filePath) => {
    const results = await new ESLint().lintText(code, { filePath: standIns[filePath] ?? filePath });
    const fatal = results[0].messages.find((message) => message.fatal);
    if (fatal) throw new Error(`${filePath} was not parsed: ${fatal.message}`);
    return results;
};

const messagesOf = async (code, filePath) => (await lintResults(code, filePath))[0].messages;

const lint = async (code, filePath) => {
    const [result] = await lintResults(code, filePath);
    return result.messages.filter((message) => message.ruleId === 'no-restricted-syntax');
};

describe('stale answer guard', { timeout: 60000 }, () => {
    it('refuses an awaited result assigned to .value in a page', async () => {
        const messages = await lint('const items = {};\nasync function go(fetchAll) { items.value = await fetchAll(); }\n', 'assets/vue/presentation/pages/Some.js');

        expect(messages).toHaveLength(1);
    });

    it('accepts a load through useApi', async () => {
        const messages = await lint('const items = {};\nasync function go(api) { await api.load("/a", items); }\n', 'assets/vue/presentation/pages/Some.js');

        expect(messages).toHaveLength(0);
    });

    it('lets responseCache assign its own awaited answers', async () => {
        const messages = await lint('const target = {};\nasync function go(fresh) { target.value = await fresh(); }\n', 'assets/vue/infrastructure/responseCache.ts');

        expect(messages).toHaveLength(0);
    });
});

describe('load failure guard', { timeout: 60000 }, () => {
    it('refuses a load without a failure ref in a composable', async () => {
        const messages = await lint('export const useThing = (api, thing) => ({ load: () => api.load("/api/things", thing) });\n', 'assets/vue/application/useThing.js');

        expect(messages).toHaveLength(1);
    });

    it('accepts a load given a failure ref', async () => {
        const messages = await lint('export const useThing = (api, thing, loadError) => ({ load: () => api.load("/api/things", thing, loadError) });\n', 'assets/vue/application/useThing.js');

        expect(messages).toHaveLength(0);
    });

    it('accepts a typed load given a failure ref', async () => {
        const messages = await lint('export const useThing = (api: Api, thing: Ref, loadError: Ref) => api.load<Thing>("/api/things", thing, loadError);\n', 'assets/vue/application/useThing.ts');

        expect(messages).toHaveLength(0);
    });

    it('lets a listed composable load without one', async () => {
        const messages = await lint('export const loadCategories = (categories) => api.load("/api/categories", categories);\n', 'assets/vue/infrastructure/api/categories.ts');

        expect(messages).toHaveLength(0);
    });

    it('does not touch a composable calling the load of another composable', async () => {
        const messages = await lint('export const f = (services) => services.load();\n', 'assets/vue/application/useThing.js');

        expect(messages).toHaveLength(0);
    });
});

describe('money rounding guard', { timeout: 60000 }, () => {
    const lintRounding = async (code, filePath) => {
        const [result] = await lintResults(code, filePath);
        return result.messages.filter((message) => message.ruleId === 'no-restricted-properties');
    };

    it.each(['Math.round(x)', 'Math.floor(x)', 'Math.ceil(x)', 'x.toFixed(2)'])('refuses %s outside cents.ts', async (expression) => {
        const messages = await lintRounding(`export const f = (x) => ${expression};\n`, 'assets/vue/presentation/components/Some.js');

        expect(messages).toHaveLength(1);
    });

    it('accepts money rounded through cents.ts', async () => {
        const messages = await lintRounding('import { toCents } from "./cents.ts";\nexport const f = (x) => toCents(x);\n', 'assets/vue/presentation/components/Some.js');

        expect(messages).toHaveLength(0);
    });

    it.each(['assets/vue/i18n/useDate.ts', 'assets/vue/i18n/useRelativeDay.ts'])('refuses %s rounding', async (filePath) => {
        expect(await lintRounding('export const f = (x) => Math.round(x);\n', filePath)).toHaveLength(1);
    });

    it.each(['assets/vue/domain/cents.ts', 'assets/vue/domain/days.ts', 'assets/vue/presentation/composables/usePagination.ts'])('lets %s round for its own reason', async (filePath) => {
        const code = filePath.endsWith('.vue') ? '<script setup>\nexport const f = (x) => Math.round(x);\n</script>\n' : 'export const f = (x) => Math.round(x);\n';
        const messages = await lintRounding(code, filePath);

        expect(messages).toHaveLength(0);
    });
});

describe('raw network guard', { timeout: 60000 }, () => {
    const lintNetwork = async (code, filePath) => {
        const [result] = await lintResults(code, filePath);
        return result.messages.filter((message) => message.ruleId === 'no-restricted-globals');
    };

    it.each(['fetch("/a")', 'new XMLHttpRequest()'])('refuses %s in a page', async (expression) => {
        const messages = await lintNetwork(`export const f = () => ${expression};\n`, 'assets/vue/presentation/pages/Some.js');

        expect(messages).toHaveLength(1);
    });

    it('accepts a request through useApi', async () => {
        const messages = await lintNetwork('export const f = (api) => api.get("/a");\n', 'assets/vue/presentation/pages/Some.js');

        expect(messages).toHaveLength(0);
    });

    it('lets http.ts send requests', async () => {
        const messages = await lintNetwork('export const f = () => fetch("/a");\n', 'assets/vue/infrastructure/http.ts');

        expect(messages).toHaveLength(0);
    });
});

describe('storage guard', { timeout: 60000 }, () => {
    const lintStorage = async (code, filePath) => {
        const [result] = await lintResults(code, filePath);
        return result.messages.filter((message) => message.ruleId === 'no-restricted-globals');
    };

    it.each(['localStorage.getItem("a")', 'sessionStorage.setItem("a", "b")'])('refuses %s in a page', async (expression) => {
        const messages = await lintStorage(`export const f = () => ${expression};\n`, 'assets/vue/presentation/pages/Some.js');

        expect(messages).toHaveLength(1);
    });

    it('accepts storage through the keyed wrapper', async () => {
        const messages = await lintStorage('import { readStored } from "./storage.ts";\nexport const f = () => readStored("localStorage", "a", null);\n', 'assets/vue/presentation/pages/Some.js');

        expect(messages).toHaveLength(0);
    });

    it('lets storage.ts reach the browser storage but not the network', async () => {
        expect(await lintStorage('export const f = () => localStorage.getItem("a");\n', 'assets/vue/infrastructure/storage.ts')).toHaveLength(0);
        expect(await lintStorage('export const f = () => fetch("/a");\n', 'assets/vue/infrastructure/storage.ts')).toHaveLength(1);
    });

    it('keeps refusing storage in http.ts', async () => {
        expect(await lintStorage('export const f = () => localStorage.getItem("a");\n', 'assets/vue/infrastructure/http.ts')).toHaveLength(1);
    });
});

describe('current time guard', { timeout: 60000 }, () => {
    it('refuses new Date() without arguments in a component', async () => {
        const messages = await lint('export const f = () => new Date();\n', 'assets/vue/presentation/components/Some.js');

        expect(messages).toHaveLength(1);
    });

    it('accepts a date built from a value', async () => {
        const messages = await lint('export const f = (iso) => new Date(iso);\n', 'assets/vue/presentation/components/Some.js');

        expect(messages).toHaveLength(0);
    });

    it('lets domain/days.ts read the clock but still refuses a stale answer there', async () => {
        expect(await lint('export const f = () => new Date();\n', 'assets/vue/domain/days.ts')).toHaveLength(0);
        expect(await lint('const items = {};\nasync function go(load) { items.value = await load(); }\n', 'assets/vue/domain/days.ts')).toHaveLength(1);
    });

    it.each(['assets/vue/i18n/useDate.ts', 'assets/vue/i18n/useRelativeDay.ts'])('refuses %s reading the clock itself', async (filePath) => {
        expect((await lint('export const f = () => new Date();\n', filePath)).map(({ message }) => message)).toEqual([expect.stringContaining('domain/days.ts')]);
    });
});

describe('TypeScript components', { timeout: 60000 }, () => {
    const lintRule = async (rule, code, filePath) => {
        const [result] = await lintResults(code, filePath);
        return result.messages.filter((message) => message.ruleId === rule);
    };

    const runtimeProps = (lang) => `<script setup${lang}>\nconst props = defineProps({ name: String });\n</script>\n<template><p>{{ props.name }}</p></template>\n`;
    const typedProps = '<script setup lang="ts">\nconst props = defineProps<{ name: string }>();\n</script>\n<template><p>{{ props.name }}</p></template>\n';

    it('refuses runtime props in a component written in TypeScript', async () => {
        expect(await lintRule('vue/define-props-declaration', runtimeProps(' lang="ts"'), 'assets/vue/presentation/components/Some.vue')).toHaveLength(1);
    });

    it('accepts type-based props in a component written in TypeScript', async () => {
        expect(await lintRule('vue/define-props-declaration', typedProps, 'assets/vue/presentation/components/Some.vue')).toHaveLength(0);
    });

    it('leaves a component not converted yet with its runtime props', async () => {
        expect(await lintRule('vue/define-props-declaration', runtimeProps(''), 'assets/vue/presentation/components/Some.vue')).toHaveLength(0);
    });

    it('refuses an untyped ref in a TypeScript component', async () => {
        const code = '<script setup lang="ts">\nimport { ref } from "vue";\nconst name = ref();\n</script>\n<template><p>{{ name }}</p></template>\n';

        expect(await lintRule('vue/require-typed-ref', code, 'assets/vue/presentation/components/Some.vue')).toHaveLength(1);
    });

    it('accepts a typed ref in a TypeScript component', async () => {
        const code = '<script setup lang="ts">\nimport { ref } from "vue";\nconst name = ref<string>();\n</script>\n<template><p>{{ name }}</p></template>\n';

        expect(await lintRule('vue/require-typed-ref', code, 'assets/vue/presentation/components/Some.vue')).toHaveLength(0);
    });

    it('refuses any in a TypeScript module and accepts unknown', async () => {
        expect(await lintRule('@typescript-eslint/no-explicit-any', 'export const f = (x: any) => x;\n', 'assets/vue/application/some.ts')).toHaveLength(1);
        expect(await lintRule('@typescript-eslint/no-explicit-any', 'export const f = (x: unknown) => x;\n', 'assets/vue/application/some.ts')).toHaveLength(0);
    });
});

describe('service importer guard', { timeout: 60000 }, () => {
    const lintImports = async (code, filePath) => {
        const [result] = await lintResults(code, filePath);
        return result.messages.filter((message) => message.ruleId === 'no-restricted-imports');
    };

    it.each(['assets/vue/presentation/pages/Some.js', 'assets/vue/presentation/pages/Some.ts'])('refuses a page importing the importer in %s', async (filePath) => {
        const messages = await lintImports('import { createImporter } from "../../application/useImport.ts";\nexport const f = createImporter;\n', filePath);

        expect(messages).toHaveLength(1);
    });

    it('refuses a page written as a component importing the importer', async () => {
        const code = '<script setup>\nimport { createImporter } from "../../application/useImport.ts";\nconst importer = createImporter({});\n</script>\n<template><p>{{ importer }}</p></template>\n';

        expect(await lintImports(code, 'assets/vue/presentation/pages/Some.vue')).toHaveLength(1);
    });

    it('accepts a page going through useServiceImporters', async () => {
        const messages = await lintImports('import { useServiceImporters } from "../application/useServiceImporters.ts";\nexport const f = useServiceImporters;\n', 'assets/vue/presentation/pages/Some.js');

        expect(messages).toHaveLength(0);
    });

    it('lets a composable import the importer', async () => {
        const messages = await lintImports('import { createImporter } from "./useImport.ts";\nexport const f = createImporter;\n', 'assets/vue/application/useServiceImporters.ts');

        expect(messages).toHaveLength(0);
    });
});

describe('index key guard', { timeout: 60000 }, () => {
    const lintKeys = async (code, filePath = 'assets/vue/presentation/components/some/Some.vue') => {
        const [result] = await lintResults(code, filePath);
        return result.messages.filter((message) => message.ruleId === 'vue/no-restricted-syntax');
    };
    const rows = (key, child = '<input v-model="line.name">') => `<template><ul><li v-for="(line, index) in lines" :key="${key}">${child}</li></ul></template>\n`;

    it.each(['index', 'i', 'idx'])('refuses a row with inputs keyed by %s', async (name) => {
        const code = `<template><ul><li v-for="(line, ${name}) in lines" :key="${name}"><input v-model="line.name"></li></ul></template>\n`;

        expect(await lintKeys(code)).toHaveLength(1);
    });

    it('refuses a component row keyed by its index', async () => {
        const code = '<template><ConditionEditor v-for="(condition, index) in conditions" :key="index" v-model="conditions[index]" /></template>\n';

        expect(await lintKeys(code)).toHaveLength(1);
    });

    it('refuses an index key above a nested field component', async () => {
        expect(await lintKeys(rows('index', '<div><BaseNumberField v-model="line.quantity" /></div>'))).toHaveLength(1);
    });

    it('accepts a row keyed by a stable key', async () => {
        expect(await lintKeys(rows('rowKey(line)'))).toHaveLength(0);
    });

    it('accepts an index key on a row without inputs', async () => {
        expect(await lintKeys(rows('index', '<span>{{ line.name }}</span>'))).toHaveLength(0);
    });
});

describe('URL state guard', { timeout: 60000 }, () => {
    const lintQueryState = async (code, filePath) => {
        const [result] = await lintResults(code, filePath);
        return result.messages.filter((message) => message.ruleId === 'no-restricted-imports');
    };
    const code = '<script setup>\nimport { queryText } from "../../application/useQueryState.ts";\nconst q = queryText("q");\n</script>\n<template><p>{{ q }}</p></template>\n';

    it('refuses a component reading the query string through useQueryState', async () => {
        expect(await lintQueryState(code, 'assets/vue/presentation/components/reports/Some.vue')).toHaveLength(1);
    });

    it('lets a page and a composable use useQueryState', async () => {
        expect(await lintQueryState(code, 'assets/vue/presentation/pages/Some.vue')).toHaveLength(0);
        expect(await lintQueryState('import { queryText } from "./useQueryState.ts";\nexport const f = queryText;\n', 'assets/vue/application/useSome.js')).toHaveLength(0);
    });

    it('lets DataTable keep its page in the URL', async () => {
        expect(await lintQueryState(code, 'assets/vue/presentation/components/ui/DataTable.vue')).toHaveLength(0);
    });
});

describe('form reset guard', { timeout: 60000 }, () => {
    const script = (body) => `<script setup>\nimport { reactive, watch } from 'vue';\nconst props = defineProps({ item: Object });\nconst form = reactive({ name: '' });\n${body}\n</script>\n<template><p /></template>\n`;
    const path = 'assets/vue/presentation/components/designs/Some.vue';

    it('refuses a prop watcher that overwrites the form with Object.assign', async () => {
        const code = script('watch(() => props.item, (item) => { Object.assign(form, { name: item.name }); }, { immediate: true });');

        expect(await lint(code, path)).toHaveLength(1);
    });

    it('refuses a prop watcher that assigns a form field', async () => {
        const code = script('watch(() => props.item, (item) => { form.name = item.name; });');

        expect(await lint(code, path)).toHaveLength(1);
    });

    it('accepts a prop watcher that leaves the form alone', async () => {
        const code = script('const seen = []; watch(() => props.item, (item) => { seen.push(item); });');

        expect(await lint(code, path)).toHaveLength(0);
    });

    it('accepts a watcher on something else assigning the form', async () => {
        const code = script('watch(() => form.name, (name) => { form.name = name.trim(); });');

        expect(await lint(code, path)).toHaveLength(0);
    });

    it('still refuses a stale answer in a component', async () => {
        const code = script('async function go(fetchAll) { form.items.value = await fetchAll(); }');

        expect(await lint(code, path)).toHaveLength(1);
    });

    it('lets ProductForm follow its kind', async () => {
        const code = script('watch(() => props.item, (item) => { form.name = item; });');

        expect(await lint(code, 'assets/vue/presentation/components/products/ProductForm.vue')).toHaveLength(0);
    });
});

describe('bare toast.attempt guard', { timeout: 60000 }, () => {
    const component = (call) => `<script setup>\nasync function go(toast, mutation, save) { await ${call}; }\n</script>\n<template><div /></template>\n`;
    const attempt = component('toast.attempt(save, "Saved")');

    it('refuses toast.attempt in a component', async () => {
        const messages = await lint(attempt, 'assets/vue/presentation/components/products/Some.vue');

        expect(messages).toHaveLength(1);
    });

    it('accepts a write run through useMutation', async () => {
        const messages = await lint(component('mutation.run(save, "Saved")'), 'assets/vue/presentation/components/products/Some.vue');

        expect(messages).toHaveLength(0);
    });

    it('lets a listed component keep it', async () => {
        const messages = await lint(attempt, 'assets/vue/presentation/components/settings/AppearanceSettings.vue');

        expect(messages).toHaveLength(0);
    });
});

describe('composable members guard', { timeout: 60000 }, () => {
    const members = (count) => Array.from({ length: count }, (_, index) => `m${index}`).join(', ');

    it('refuses a composable returning more than 10 members', async () => {
        const messages = await lint(`export function useThing() { return { ${members(11)} }; }\n`, 'assets/vue/application/useThing.js');

        expect(messages).toHaveLength(1);
    });

    it('counts a spread as a member', async () => {
        const messages = await lint(`export function useThing(a) { return { ...a, ${members(10)} }; }\n`, 'assets/vue/application/useThing.ts');

        expect(messages).toHaveLength(1);
    });

    it('refuses an arrow composable returning more than 10 members', async () => {
        const messages = await lint(`export const useThing = () => ({ ${members(11)} });\n`, 'assets/vue/application/useThing.js');

        expect(messages).toHaveLength(1);
    });

    it('accepts 10 members', async () => {
        const messages = await lint(`export function useThing() { return { ${members(10)} }; }\n`, 'assets/vue/application/useThing.js');

        expect(messages).toHaveLength(0);
    });

    it('does not judge an object returned by a plain function', async () => {
        const messages = await lint(`export function describeThing() { return { ${members(11)} }; }\n`, 'assets/vue/application/useThing.js');

        expect(messages).toHaveLength(0);
    });

    it('lets a listed composable stay wide', async () => {
        const messages = await lint(`export function useProductFilters() { return { ${members(23)} }; }\n`, 'assets/vue/presentation/composables/useProductFilters.ts');

        expect(messages).toHaveLength(0);
    });

    it('still checks the failure ref of a listed composable', async () => {
        const messages = await lint('export function useProductFilters(api, items) { return api.load("/api/x", items); }\n', 'assets/vue/presentation/composables/useProductFilters.ts');

        expect(messages).toHaveLength(1);
    });
});

const restrictedImports = async (code, filePath) => {
    const [result] = await lintResults(code, filePath);
    return result.messages.filter((message) => message.ruleId === 'no-restricted-imports').map((message) => message.message);
};

const source = (path, statement) => {
    const code = `${statement}\n`;
    return path.endsWith('.vue') ? `<script setup${path.includes('Typed') ? ' lang="ts"' : ''}>\n${code}</script>\n<template><p /></template>\n` : code;
};

const forms = (module) => [`import { a } from '${module}';\nexport const f = a;`, `export { a } from '${module}';`, `export * from '${module}';`];

describe('import direction guard', { timeout: 60000 }, () => {
    it.each([
        ['assets/vue/presentation/pages/Some.vue', '../../infrastructure/useApi.ts', 'never infrastructure/'],
        ['assets/vue/presentation/pages/SettingsPage.vue', '../../infrastructure/useSession.ts', 'never infrastructure/'],
        ['assets/vue/presentation/components/layout/AccountMenu.vue', '../../../infrastructure/useSession.ts', 'never infrastructure/'],
        ['assets/vue/presentation/components/ui/Some.js', '../../../infrastructure/storage.ts', 'never infrastructure/'],
        ['assets/vue/presentation/layouts/Typed.vue', '../../infrastructure/useSession.ts', 'never infrastructure/'],
        ['assets/vue/presentation/components/ui/DataTable.vue', '../../../infrastructure/storage.ts', 'never infrastructure/'],
        ['assets/vue/application/some.ts', '../presentation/pages/Some.vue', 'never presentation/'],
        ['assets/vue/application/some.ts', '../presentation/components/ui/Some.vue', 'never presentation/'],
        ['assets/vue/presentation/composables/some.ts', '../../infrastructure/storage.ts', 'never infrastructure/'],
        ['assets/vue/i18n/some.ts', '../infrastructure/http.ts', 'i18n/ imports'],
        ['assets/vue/i18n/some.ts', '../application/useToast.ts', 'i18n/ imports'],
        ['assets/vue/i18n/some.ts', '../presentation/pages/Some.vue', 'i18n/ imports'],
        ['assets/vue/infrastructure/some.ts', '../application/some.ts', 'Infrastructure imports'],
        ['assets/vue/infrastructure/some.ts', '../i18n/useMoney.ts', 'Infrastructure imports'],
        ['assets/vue/infrastructure/some.ts', '../presentation/pages/Some.vue', 'Infrastructure imports'],
        ['assets/vue/infrastructure/some.js', '../i18n/index.ts', 'Infrastructure imports'],
        ['assets/vue/infrastructure/some.ts', '../../progress-bar.ts', 'Infrastructure imports'],
        ['assets/vue/infrastructure/api/some.ts', '../../application/some.ts', 'Infrastructure imports'],
        ['assets/vue/infrastructure/api/some.ts', '../../presentation/pages/Some.vue', 'Infrastructure imports'],
        ['assets/vue/infrastructure/api/some.ts', '../../i18n/useMoney.ts', 'Infrastructure imports'],
        ['assets/vue/infrastructure/api/some.ts', '../../../progress-bar.ts', 'Infrastructure imports'],
        ['assets/vue/domain/some.ts', 'vue', 'Domain imports'],
        ['assets/vue/domain/some.ts', '../i18n/index.ts', 'Domain imports'],
        ['assets/vue/domain/some.js', '../infrastructure/http.ts', 'Domain imports'],
        ['assets/vue/domain/some.ts', 'vitest', 'Domain imports'],
        ['assets/vue/domain/cents.test.ts', 'vue', 'Domain imports'],
    ])('refuses %s importing %s', async (path, module, message) => {
        for (const statement of forms(module)) {
            expect(await restrictedImports(source(path, statement), path)).toEqual([expect.stringContaining(message)]);
        }
    });

    it.each([
        ['assets/vue/presentation/pages/Some.ts', '../../infrastructure/useApi.ts'],
        ['assets/vue/presentation/composables/some.ts', '../../infrastructure/useApi.ts'],
        ['assets/vue/application/some.ts', '../presentation/composables/useSort.ts'],
        ['assets/vue/i18n/some.ts', '../application/useToast.ts'],
        ['assets/vue/infrastructure/some.ts', '../i18n/useMoney.ts'],
        ['assets/vue/domain/some.ts', '../i18n/useMoney.ts'],
    ])('refuses a type import in %s', async (path, module) => {

        expect(await restrictedImports(`import type { A } from '${module}';\nexport const f = (a: A) => a;\n`, path)).toHaveLength(1);
    });

    it.each([
        ['assets/vue/presentation/pages/Some.js', ['../../i18n/useMoney.ts', '../../domain/cents.ts', '../../i18n/index.ts']],
        ['assets/vue/application/some.ts', ['../infrastructure/useApi.ts', '../domain/cents.ts', '../i18n/index.ts']],
        ['assets/vue/infrastructure/some.ts', ['../domain/cents.ts', './http.ts', 'vue']],
        ['assets/vue/presentation/composables/some.ts', ['../../application/useToast.ts', '../../domain/cents.ts', '../../i18n/useMoney.ts']],
        ['assets/vue/infrastructure/api/some.ts', ['../useApi.ts', '../../domain/cents.ts', './other.ts', 'vue']],
        ['assets/vue/i18n/some.ts', ['../domain/days.ts', './locale.ts', 'vue-i18n']],
        ['assets/vue/domain/some.ts', ['./cents.ts']],
        ['assets/vue/domain/cents.test.ts', ['./cents.ts', 'vitest', '../../../tests/Fixtures/some.json']],
    ])('accepts the allowed imports of %s', async (path, modules) => {
        for (const module of modules) {
            expect(await restrictedImports(`export * from '${module}';\n`, path)).toEqual([]);
        }
    });

    it('keeps the page and component guards next to the direction', async () => {
        const both = (folder) => `export * from '${folder}application/useImport.ts';\nexport * from '${folder}application/useQueryState.ts';\nexport * from '${folder}infrastructure/http.ts';\n`;

        expect(await restrictedImports(both('../../'), 'assets/vue/presentation/pages/Some.js')).toHaveLength(2);
        expect(await restrictedImports(both('../../../'), 'assets/vue/presentation/components/ui/Some.js')).toHaveLength(2);
        expect(await restrictedImports(both('../../../'), 'assets/vue/presentation/components/ui/DataTable.vue.js')).toHaveLength(2);
        expect(await restrictedImports(source('Some.vue', both('../../')), 'assets/vue/presentation/pages/ProductsPage.vue')).toHaveLength(2);
    });
});

describe.each(['application', 'presentation/composables', 'infrastructure'])('composable guards in %s/', { timeout: 60000 }, (folder) => {
    const filePath = `assets/vue/${folder}/useThing.ts`;

    it('refuses a load without a failure ref', async () => {
        expect(await lint('export const useThing = (api, thing) => api.load("/api/things", thing);\n', filePath)).toHaveLength(1);
    });

    it('refuses a composable returning more than 10 members', async () => {
        const members = Array.from({ length: 11 }, (_, index) => `m${index}`).join(', ');

        expect(await lint(`export const useThing = () => ({ ${members} });\n`, filePath)).toHaveLength(1);
    });
});

describe('strict typed lint', { timeout: 60000 }, () => {
    const module = 'assets/vue/application/some.ts';
    const component = 'assets/vue/presentation/components/Some.vue';
    const script = (body, template = '<p />') => `<script setup lang="ts">\n${body}\n</script>\n<template>${template}</template>\n`;
    const bad = [
        ['any', 'export const f = (x: any) => x;', '@typescript-eslint/no-explicit-any'],
        ['unreachable code', 'export function f() {\n    return 1;\n    f();\n}', 'no-unreachable'],
        ['an unsafe any', 'export const f = (text: string): string => JSON.parse(text);', '@typescript-eslint/no-unsafe-return'],
        ['a floating promise', 'const save = async () => {};\nexport function go() { save(); }', '@typescript-eslint/no-floating-promises'],
        ['a non-null assertion', 'export const f = (x?: string) => x!;', '@typescript-eslint/no-non-null-assertion'],
        ['as unknown as', 'export const f = (x: string) => x as unknown as number;', 'app/no-double-assertion'],
        ['@ts-ignore', 'export const f = (x: number) => {\n    // @ts-ignore\n    return x.trim();\n};', '@typescript-eslint/ban-ts-comment'],
        ['a described @ts-expect-error', 'export const f = (x: number) => {\n    // @ts-expect-error: a long enough description\n    return x.trim();\n};', '@typescript-eslint/ban-ts-comment'],
    ];

    it.each(bad)('refuses %s in a module', async (_, code, rule) => {
        expect(await rulesOf(`${code}\n`, module)).toContain(rule);
    });

    it.each(bad.filter(([name]) => name !== 'an unsafe any'))('refuses %s in the script of a component', async (_, code, rule) => {
        expect(await rulesOf(script(code.replaceAll('export ', '')), component)).toContain(rule);
    });

    it.each(['assets/vue/domain/cents.test.ts', 'e2e/tests/orders.spec.ts'])('refuses as unknown as in %s', async (filePath) => {
        expect(await rulesOf('export const f = (x: string) => x as unknown as number;\n', filePath)).toContain('app/no-double-assertion');
    });

    it('refuses an unsafe any in the script of a component', async () => {
        expect(await rulesOf(script('const read = (text: string): string => JSON.parse(text);'), component)).toContain('@typescript-eslint/no-unsafe-return');
    });

    it.each(['{{ (name as any).length }}', '{{ name!.length }}'])('refuses %s in a template', async (expression) => {
        const [result] = await new ESLint().lintText(script('const name = "a";', `<p>${expression}</p>`), { filePath: standIns[component] });

        expect(result.messages.map(({ ruleId }) => ruleId)).toContain('vue/no-parsing-error');
    });
});

describe('paths of the configuration', () => {
    it('all exist', () => {
        const named = readFileSync('eslint.config.js', 'utf8').match(/(?<=')(?:assets|e2e)\/[\w./-]+\.(?:js|ts|vue)(?=')/g);

        expect([...named, ...Object.values(standIns)].filter((path) => !/\/x\.test\.ts$/.test(path) && !existsSync(path))).toEqual([]);
    });
});

const rulesOf = async (code, filePath) => (await lintResults(code, filePath))[0].messages.map((message) => message.ruleId);

const browserTest = (body) => `import { expect, test, type Page } from '@playwright/test';
export async function example(page: Page) {
    ${body}
    await test.info().attach('done');
    expect(page).toBeDefined();
}
`;

describe('strict typed lint of the browser tests', { timeout: 60000 }, () => {
    const spec = 'e2e/tests/orders.spec.ts';

    it.each([
        ["page.goto('/a');", '@typescript-eslint/no-floating-promises'],
        ["page.locator('a').click();", '@typescript-eslint/no-floating-promises'],
        ["expect(page.locator('a')).toBeVisible();", '@typescript-eslint/no-floating-promises'],
        ["expect.soft(page.locator('a')).toBeVisible();", '@typescript-eslint/no-floating-promises'],
        ["expect.poll(() => 1).toBe(1);", '@typescript-eslint/no-floating-promises'],
        ["test.step('a', () => page.goto('/a'));", '@typescript-eslint/no-floating-promises'],
        ["expect(page.locator('a').isVisible()).toBeTruthy();", 'local/no-unawaited-expect'],
        ["expect(page.locator('a').count()).not.toBe(0);", 'local/no-unawaited-expect'],
        ["expect.soft(page.locator('a').count()).not.toBe(0);", 'local/no-unawaited-expect'],
        ["const count = page.locator('a').count(); expect(count).not.toBe(0);", 'local/no-unawaited-expect'],
        ["if (page.locator('a').isVisible()) await page.goto('/a');", '@typescript-eslint/no-misused-promises'],
    ])('refuses %s', async (body, rule) => {
        expect(await rulesOf(browserTest(body), spec)).toContain(rule);
    });

    it.each([
        "await page.goto('/a');",
        "await page.locator('a').click();",
        "await expect(page.locator('a')).toBeVisible();",
        "await expect.soft(page.locator('a')).toBeVisible();",
        "await expect.poll(() => 1).toBe(1);",
        "await test.step('a', () => page.goto('/a'));",
        "expect(await page.locator('a').isVisible()).toBeTruthy();",
        "expect.soft(await page.locator('a').count()).not.toBe(0);",
        "const count = await page.locator('a').count(); expect(count).not.toBe(0);",
        "if (await page.locator('a').isVisible()) await page.goto('/a');",
        "await expect(page.locator('a').count()).resolves.toBe(1);",
        "await expect(page.goto('/a')).rejects.toThrow();",
        "void page.goto('/a');",
    ])('accepts %s', async (body) => {
        expect(await rulesOf(browserTest(body), spec)).toEqual([]);
    });

    it('does not read the reports and results of Playwright', async () => {
        const eslint = new ESLint();

        expect(await eslint.isPathIgnored('e2e/playwright-report/trace/a.js')).toBe(true);
        expect(await eslint.isPathIgnored('e2e/test-results/a.ts')).toBe(true);
    });

    it('fails on an example that is not parsed', async () => {
        await expect(rulesOf('', 'e2e/tests/missing.spec.ts')).rejects.toThrow('was not parsed');
    });
});

describe('components imported by a test', () => {
    it('pass the unsafe rules as they are', { timeout: 60000 }, async () => {
        const code = "import { createApp, h } from 'vue';\nimport StatusBadge from './StatusBadge.vue';\ncreateApp({ render: () => h(StatusBadge) }).mount('body');\n";

        expect(await rulesOf(code, 'assets/vue/presentation/components/ui/StatusBadge.dom.test.ts')).toEqual([]);
    });

    it('keep their real props for vue-tsc, which still refuses a missing one', { timeout: 180000 }, () => {
        const probe = 'var/vue-tsc-probe';
        const ui = '../../assets/vue/presentation/components/ui';
        const { include } = JSON.parse(readFileSync('tsconfig.json', 'utf8'));
        mkdirSync(probe, { recursive: true });
        writeFileSync(`${probe}/tsconfig.json`, JSON.stringify({ extends: '../../tsconfig.json', include: [...include.map((path) => `../../${path}`), 'probe.ts'] }));
        writeFileSync(`${probe}/probe.ts`, [
            `import StatusBadge from '${ui}/StatusBadge.vue';`,
            `export { default } from '${ui}/Missing.vue';`,
            "export const props: InstanceType<typeof StatusBadge>['$props'] = { tone: 'pink' };",
        ].join('\n'));

        const { stdout } = spawnSync('node_modules/.bin/vue-tsc', ['--noEmit', '-p', `${probe}/tsconfig.json`], { encoding: 'utf8' });

        expect(stdout.match(/^\S+\(\d+,\d+\): error TS\d+/gm)?.map((error) => error.replace(/,\d+\)/, ')'))).toEqual([
            `${probe}/probe.ts(2): error TS2307`,
            `${probe}/probe.ts(3): error TS2322`,
        ]);
    });

    it('refuses an unknown prop, a wrong type and an unknown event in a template, and takes the ordinary attributes', { timeout: 180000 }, () => {
        const probe = 'var/vue-tsc-template-probe';
        const badge = "import StatusBadge from '../../assets/vue/presentation/components/ui/StatusBadge.vue';";
        const { include } = JSON.parse(readFileSync('tsconfig.json', 'utf8'));
        mkdirSync(probe, { recursive: true });
        writeFileSync(`${probe}/tsconfig.json`, JSON.stringify({ extends: '../../tsconfig.json', include: [...include.map((path) => `../../${path}`), '*.vue'] }));
        writeFileSync(`${probe}/Refused.vue`, [
            '<script setup lang="ts">',
            "import { NumberFieldInput } from 'reka-ui';",
            badge,
            '</script>',
            '<template>',
            '    <StatusBadge tone="success" nickname="pink" />',
            '    <StatusBadge :tone="1" />',
            '    <StatusBadge tone="success" @closed="String" />',
            '    <NumberFieldInput aria-label="a" nickname="pink" />',
            '</template>',
        ].join('\n'));
        writeFileSync(`${probe}/Accepted.vue`, [
            '<script setup lang="ts">',
            "import { SwitchRoot } from 'reka-ui';",
            badge,
            '</script>',
            '<template>',
            '    <StatusBadge tone="success" class="a" data-test="b" aria-label="c" title="d" @click="String" />',
            '    <SwitchRoot id="a" class="b" data-test="c" aria-label="d" @keydown="String" />',
            '</template>',
        ].join('\n'));

        const { stdout } = spawnSync('node_modules/.bin/vue-tsc', ['--noEmit', '-p', `${probe}/tsconfig.json`], { encoding: 'utf8' });

        expect(stdout.match(/^\S+\(\d+,\d+\): error TS\d+/gm)?.map((error) => error.replace(/,\d+\)/, ')'))).toEqual([
            `${probe}/Refused.vue(6): error TS2353`,
            `${probe}/Refused.vue(7): error TS2322`,
            `${probe}/Refused.vue(8): error TS2353`,
            `${probe}/Refused.vue(9): error TS2353`,
        ]);
    });
});
