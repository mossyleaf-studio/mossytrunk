import js from '@eslint/js';
import pluginVue from 'eslint-plugin-vue';
import globals from 'globals';
import tseslint from 'typescript-eslint';

const staleAnswerGuard = {
    selector: "AssignmentExpression[left.property.name='value'][right.type='AwaitExpression']",
    message: 'Load through useApi().load, which drops stale answers; never assign an awaited result to .value.',
};

const loadFailureGuard = {
    selector: "CallExpression[callee.object.name='api'][callee.property.name='load'][arguments.length<3]",
    message: 'Pass the load a failure ref as its third argument and show it with LoadFailure: without one, a failed load leaves an empty page behind a toast with no retry.',
};

const unreportedLoad = {
    'assets/vue/composables/useCategories.ts': 'types are shared by every page for colours and pickers, never the data a page is about: a failed load toasts',
    'assets/vue/composables/useServices.ts': 'connected services only decorate pages (badges, import buttons): a failed load toasts',
    'assets/vue/composables/useImport.ts': 'the items of one service are listed inside the connected services settings: a failed load toasts',
};

const membersGuard = {
    selector: ":matches(FunctionDeclaration[id.name=/^use[A-Z]/] > BlockStatement > ReturnStatement, VariableDeclarator[id.name=/^use[A-Z]/] > ArrowFunctionExpression) > ObjectExpression[properties.length>10]",
    message: 'A use* composable returns at most 10 members: split it by concern (one composable per list, per set of writes, per modal) instead of growing the object.',
};

const wideComposables = {
    'assets/vue/composables/useDesignFilters.ts': 'filters, sort and URL state of the designs list, split with the page that reads them',
    'assets/vue/composables/useDesigns.ts': 'one design: reads, edits and the renditions it carries, split with its page',
    'assets/vue/composables/useEvents.ts': 'one event: reads, expenses and stock checks, split with its page',
    'assets/vue/composables/useOrderDraft.ts': 'the order being typed: lines, charges, customer and totals, split with the order form',
    'assets/vue/composables/useOrders.ts': 'one order: reads and every write on it, split with the order page',
    'assets/vue/composables/usePlanning.ts': 'planning reads and its releases and restocks writes, split with the planning page',
    'assets/vue/composables/useProductFilters.ts': 'every filter, sort and URL state of the products list, split with the list',
    'assets/vue/composables/useCategories.ts': 'categories, formats and collections together, split with the settings pages',
    'assets/vue/composables/useSalesChannels.ts': 'channels, their costs and their writes, split with the channel pages',
    'assets/vue/composables/useServices.ts': 'connected services CRUD and the catalogue calls of each connector, split with the connectors',
};

const formResetGuard = {
    selector: "CallExpression[callee.name='watch'][arguments.0.body.object.name='props']:has(CallExpression[callee.object.name='Object'][callee.property.name='assign'][arguments.0.name='form'], AssignmentExpression[left.object.name='form'])",
    message: 'A form reset from a prop wipes what the user is typing on every refresh: fill the form with useFormFrom(source, read), which skips the reset while it is dirty.',
};

const attemptGuard = {
    selector: "CallExpression[callee.object.name='toast'][callee.property.name='attempt']",
    message: 'Run a write through useMutation().run or useFormSubmit: a bare toast.attempt has no busy lock, so a double click posts twice.',
};

const bareAttempt = {
    'assets/vue/components/settings/AppearanceSettings.vue': 'saves the theme in one call with no list to reload; the swatches stay clickable while it saves',
};

const formReset = {
    'assets/vue/components/products/ProductForm.vue': 'follows the kind chosen by the page only while creating, before anything is typed',
};

const formChild = '^(form|[A-Za-z]*Form|[A-Za-z]*Manager)$';
const formModalGuard = [{
    selector: `VElement[rawName='BaseModal']:has(VElement[rawName=/${formChild}/])`,
    message: 'A modal around a form is a FormModal: it asks before closing on unsaved input and tells the leave guard, which a bare BaseModal does not.',
}];

const moneyRounding = 'Round money through composables/cents.ts (roundHalfAwayFromZero, toCents, prorate, equally), as PHP does.';
const moneyRoundingGuard = [
    ...['round', 'floor', 'ceil'].map((property) => ({ object: 'Math', property, message: moneyRounding })),
    { property: 'toFixed', message: moneyRounding },
];

const nonMoneyRounding = {
    'assets/vue/composables/cents.ts': 'the one place money is rounded',
    'assets/vue/composables/useRelativeDay.ts': 'whole days between two dates',
    'assets/vue/composables/useDate.ts': 'whole days between two dates',
    'assets/vue/composables/usePagination.ts': 'page count',
    'assets/vue/components/reports/EventHeat.vue': 'heat level of a rate',
    'assets/vue/composables/exportPeriods.ts': 'first month of a quarter',
    'assets/vue/pages/OrderCheckPage.vue': 'progress percentage',
};

const rawNetwork = {
    'assets/vue/composables/http.ts': 'the one place requests are sent, with error wrapping and a timeout',
};

const inputLike = '^(input|select|textarea|Base(Select|NumberField|MoneyField|Combobox|DatePicker|DateRangePicker|Checkbox|Switch|TagsInput)|ConditionEditor|TargetRow|ProductPicker|VariantChoice)$';
const indexKeyedRow = "VElement:has(> VStartTag:has(VAttribute[key.name.name='for']):has(VAttribute[key.argument.name='key'][value.expression.name=/^(index|i|idx)$/]))";
const indexKeyedRowGuard = [{
    selector: `${indexKeyedRow}:matches([rawName=/${inputLike}/], :has(VElement[rawName=/${inputLike}/]))`,
    message: 'A row that holds inputs needs a stable :key (composables/useRowKey.js rowKey), never its v-for index: removing a middle row would leave the local state on the wrong row.',
}];

const queryStateGuard = { patterns: [{ group: ['**/useQueryState.ts'], message: 'URL state belongs to pages (or a composable they own): pass the value to the component with v-model.' }] };

const queryStateInComponents = {
    'assets/vue/components/ui/DataTable.vue': 'remembers its own page size and page in the URL for any table it renders',
};

const networkGlobals = ['fetch', 'XMLHttpRequest'].map((name) => ({ name, message: 'Send requests through useApi (composables/http.ts adds error wrapping and a timeout).' }));
const storageGlobals = ['localStorage', 'sessionStorage'].map((name) => ({ name, message: 'Read and write browser storage through composables/storage.ts, which keys every entry by workspace.' }));

const currentTimeGuard = {
    selector: "NewExpression[callee.name='Date'][arguments.length=0]",
    message: 'Take now and today from composables/useDate.ts, which reads them in the business time zone.',
};

const currentTime = {
    'assets/vue/composables/useDate.ts': 'the one place now and today are read, in the business time zone',
};

const rawStorage = {
    'assets/vue/composables/storage.ts': 'the one place browser storage is read and written, keyed by workspace',
};

export default [
    {
        ignores: ['node_modules/**', 'vendor/**', 'public/**', 'var/**'],
    },
    js.configs.recommended,
    ...pluginVue.configs['flat/recommended'],
    {
        files: ['assets/**/*.{js,ts,vue}', 'webpack.config.js'],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            globals: {
                ...globals.browser,
                ...globals.node,
            },
        },
        rules: {
            'no-undef': 'error',
            'no-unused-vars': ['error', { argsIgnorePattern: '^_', caughtErrorsIgnorePattern: '^_' }],
            'no-empty': 'error',
            'no-prototype-builtins': 'error',
            'no-constant-binary-expression': 'error',
            'vue/multi-word-component-names': 'off',
            'vue/no-v-html': 'error',
            'vue/no-mutating-props': 'error',
            'vue/html-indent': 'off',
            'vue/html-self-closing': 'off',
            'vue/max-attributes-per-line': 'off',
            'vue/singleline-html-element-content-newline': 'off',
            'vue/multiline-html-element-content-newline': 'off',
            'vue/first-attribute-linebreak': 'off',
            'vue/html-closing-bracket-newline': 'off',
            'vue/html-closing-bracket-spacing': 'off',
            'vue/attributes-order': 'off',
            'no-restricted-syntax': ['error', staleAnswerGuard, currentTimeGuard],
            'no-restricted-globals': ['error', ...networkGlobals, ...storageGlobals],
        },
    },
    {
        files: ['assets/**/*.ts'],
        languageOptions: { parser: tseslint.parser },
        rules: {
            'no-undef': 'off',
            'no-unused-vars': 'off',
            'no-redeclare': 'off',
            '@typescript-eslint/no-unused-vars': ['error', { argsIgnorePattern: '^_', caughtErrorsIgnorePattern: '^_' }],
        },
    },
    {
        files: ['assets/**/*.vue'],
        languageOptions: { parserOptions: { parser: { js: 'espree', ts: tseslint.parser, '<template>': 'espree' } } },
        plugins: { '@typescript-eslint': tseslint.plugin },
        rules: {
            'no-unused-vars': 'off',
            '@typescript-eslint/no-unused-vars': ['error', { argsIgnorePattern: '^_', caughtErrorsIgnorePattern: '^_' }],
        },
    },
    {
        files: ['assets/**/*.{ts,vue}'],
        plugins: { '@typescript-eslint': tseslint.plugin },
        rules: {
            '@typescript-eslint/no-explicit-any': 'error',
            'vue/define-props-declaration': ['error', 'type-based'],
            'vue/require-typed-ref': 'error',
        },
    },
    {
        files: ['assets/**/*.dom.test.{js,ts}'],
        rules: { 'vue/one-component-per-file': 'off' },
    },
    {
        files: ['assets/vue/**/*.{js,ts,vue}'],
        rules: { 'no-restricted-properties': ['error', ...moneyRoundingGuard] },
    },
    {
        files: ['assets/vue/pages/**/*.{js,ts,vue}'],
        rules: { 'no-restricted-imports': ['error', { patterns: [{ group: ['**/useImport.ts'], message: 'Pages go through useServiceImporters.' }] }] },
    },
    {
        files: ['assets/vue/pages/**/*.vue'],
        rules: { 'vue/no-restricted-syntax': ['error', ...formModalGuard] },
    },
    {
        files: ['assets/vue/components/**/*.vue'],
        rules: { 'vue/no-restricted-syntax': ['error', ...indexKeyedRowGuard] },
    },
    {
        files: ['assets/vue/components/**/*.vue'],
        rules: { 'no-restricted-syntax': ['error', staleAnswerGuard, currentTimeGuard, formResetGuard, attemptGuard] },
    },
    {
        files: ['assets/vue/components/**/*.{js,ts,vue}'],
        rules: { 'no-restricted-imports': ['error', queryStateGuard] },
    },
    {
        files: ['assets/vue/composables/**/*.{js,ts}'],
        rules: { 'no-restricted-syntax': ['error', staleAnswerGuard, currentTimeGuard, loadFailureGuard, membersGuard] },
    },
    ...Object.keys({ ...unreportedLoad, ...wideComposables }).map((file) => ({
        files: [file],
        rules: { 'no-restricted-syntax': ['error', staleAnswerGuard, currentTimeGuard, ...(file in unreportedLoad ? [] : [loadFailureGuard]), ...(file in wideComposables ? [] : [membersGuard])] },
    })),
    ...Object.keys(queryStateInComponents).map((file) => ({ files: [file], rules: { 'no-restricted-imports': 'off' } })),
    ...Object.keys(nonMoneyRounding).map((file) => ({ files: [file], rules: { 'no-restricted-properties': 'off' } })),
    ...Object.keys(rawNetwork).map((file) => ({ files: [file], rules: { 'no-restricted-globals': ['error', ...storageGlobals] } })),
    ...Object.keys(rawStorage).map((file) => ({ files: [file], rules: { 'no-restricted-globals': ['error', ...networkGlobals] } })),
    ...Object.keys(formReset).map((file) => ({ files: [file], rules: { 'no-restricted-syntax': ['error', staleAnswerGuard, currentTimeGuard, attemptGuard] } })),
    ...Object.keys(bareAttempt).map((file) => ({ files: [file], rules: { 'no-restricted-syntax': ['error', staleAnswerGuard, currentTimeGuard, formResetGuard] } })),
    ...Object.keys(currentTime).map((file) => ({ files: [file], rules: { 'no-restricted-syntax': ['error', staleAnswerGuard] } })),
    {
        files: ['assets/vue/composables/responseCache.ts'],
        rules: { 'no-restricted-syntax': 'off' },
    },
];
