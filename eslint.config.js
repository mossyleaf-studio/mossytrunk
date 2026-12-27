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
    'assets/vue/infrastructure/api/categories.ts': 'types are shared by every page for colours and pickers, never the data a page is about: a failed load toasts',
    'assets/vue/infrastructure/api/services.ts': 'connected services only decorate pages (badges, import buttons), and the items of one service are listed inside their settings: a failed load toasts',
};

const membersGuard = {
    selector: ":matches(FunctionDeclaration[id.name=/^use[A-Z]/] > BlockStatement > ReturnStatement, VariableDeclarator[id.name=/^use[A-Z]/] > ArrowFunctionExpression) > ObjectExpression[properties.length>10]",
    message: 'A use* composable returns at most 10 members: split it by concern (one composable per list, per set of writes, per modal) instead of growing the object.',
};

const wideComposables = {
    'assets/vue/presentation/composables/useDesignFilters.ts': 'filters, sort and URL state of the designs list, split with the page that reads them',
    'assets/vue/presentation/composables/useProductFilters.ts': 'every filter, sort and URL state of the products list, split with the list',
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
    'assets/vue/presentation/components/settings/AppearanceSettings.vue': 'saves the theme in one call with no list to reload; the swatches stay clickable while it saves',
};

const formReset = {
    'assets/vue/presentation/components/products/ProductForm.vue': 'follows the kind chosen by the page only while creating, before anything is typed',
};

const moneyRounding = 'Round money through domain/cents.ts (roundHalfAwayFromZero, toCents, prorate, equally), as PHP does.';
const moneyRoundingGuard = [
    ...['round', 'floor', 'ceil'].map((property) => ({ object: 'Math', property, message: moneyRounding })),
    { property: 'toFixed', message: moneyRounding },
];

const nonMoneyRounding = {
    'assets/vue/domain/cents.ts': 'the one place money is rounded',
    'assets/vue/domain/days.ts': 'whole days between two dates',
    'assets/vue/presentation/composables/usePagination.ts': 'page count',
    'assets/vue/presentation/components/reports/EventHeat.vue': 'heat level of a rate',
    'assets/vue/domain/exportPeriods.ts': 'first month of a quarter',
};

const rawNetwork = {
    'assets/vue/infrastructure/http.ts': 'the one place requests are sent, with error wrapping and a timeout',
};

const inputLike = '^(input|select|textarea|Base(Select|NumberField|MoneyField|Combobox|DatePicker|DateRangePicker|Checkbox|Switch|TagsInput)|ConditionEditor|TargetRow|ProductPicker|VariantChoice)$';
const indexKeyedRow = "VElement:has(> VStartTag:has(VAttribute[key.name.name='for']):has(VAttribute[key.argument.name='key'][value.expression.name=/^(index|i|idx)$/]))";
const indexKeyedRowGuard = [{
    selector: `${indexKeyedRow}:matches([rawName=/${inputLike}/], :has(VElement[rawName=/${inputLike}/]))`,
    message: 'A row that holds inputs needs a stable :key (presentation/composables/useRowKey.ts rowKey), never its v-for index: removing a middle row would leave the local state on the wrong row.',
}];

const queryStateGuard = { group: ['**/useQueryState.ts'], message: 'URL state belongs to pages (or a composable they own): pass the value to the component with v-model.' };

const queryStateInComponents = {
    'assets/vue/presentation/components/ui/DataTable.vue': 'remembers its own page size and page in the URL for any table it renders',
};

const directions = {
    presentation: { regex: '/infrastructure(/|$)', message: 'Presentation imports application/, domain/ and i18n/, never infrastructure/.' },
    application: { regex: '/presentation(/|$)', message: 'Application imports infrastructure/, domain/ and i18n/, never presentation/.' },
    infrastructure: { regex: '^\\.\\./(?!domain/)', message: 'Infrastructure imports domain/, its own folder and packages only.' },
    infrastructureApi: { regex: '^\\.\\./\\.\\./(?!domain/)', message: 'Infrastructure imports domain/, infrastructure/ and packages only.' },
    domain: { regex: '^(?!\\./)', message: 'Domain imports domain/ only.' },
    i18n: { regex: '^\\.\\./(?!domain/)', message: 'i18n/ imports domain/, its own folder and packages only.' },
    domainTest: { regex: '^(?!\\./|vitest$|\\.\\./\\.\\./\\.\\./tests/Fixtures/)', message: 'Domain imports domain/ only, and its tests vitest and tests/Fixtures/.' },
};

const directionOf = (path) => {
    const folder = path.split('/')[2];
    if (path.startsWith('assets/vue/infrastructure/api/')) return directions.infrastructureApi;
    if (folder === 'domain' && path.includes('.test.')) return directions.domainTest;
    return directions[folder];
};

const importGuard = (path) => {
    const patterns = [directionOf(path)];
    if (path.startsWith('assets/vue/presentation/pages/')) patterns.push({ group: ['**/useImport.ts'], message: 'Pages go through useServiceImporters.' });
    if (path.startsWith('assets/vue/presentation/components/') && !(path in queryStateInComponents)) patterns.push(queryStateGuard);
    return { 'no-restricted-imports': ['error', { patterns }] };
};

const networkGlobals = ['fetch', 'XMLHttpRequest'].map((name) => ({ name, message: 'Send requests through useApi (infrastructure/http.ts adds error wrapping and a timeout).' }));
const storageGlobals = ['localStorage', 'sessionStorage'].map((name) => ({ name, message: 'Read and write browser storage through infrastructure/storage.ts, which keys every entry by workspace.' }));

const currentTimeGuard = {
    selector: "NewExpression[callee.name='Date'][arguments.length=0]",
    message: 'Take now and today from domain/days.ts, which reads them in the business time zone.',
};

const currentTime = {
    'assets/vue/domain/days.ts': 'the one place now and today are read, in the business time zone',
};

const applicationCode = {
    files: ['assets/**/*.{ts,vue}'],
    ignores: ['assets/**/*.test.ts', 'assets/**/*Harness.ts', 'assets/vitest.setup.ts'],
};

const strictTypedRules = Object.assign({}, ...tseslint.configs.strictTypeChecked.map(({ name, rules }) => (name === 'typescript-eslint/eslint-recommended'
    ? Object.fromEntries(Object.entries(rules).filter(([, level]) => level !== 'off'))
    : rules)));

const legacyBrowser = {
    'assets/vue/application/leaveGuard.ts': 'returnValue is deprecated, but browsers older than Chrome 119 only ask before leaving when it is set',
};

const doubleAssertion = {
    create: (context) => ({
        ':matches(TSAsExpression, TSTypeAssertion) > :matches(TSAsExpression, TSTypeAssertion)[typeAnnotation.type="TSUnknownKeyword"]': (node) => context.report({
            node,
            message: 'Never go through unknown to force a type: check the value with a guard (infrastructure/payloadGuards.ts) or fix the type.',
        }),
    }),
};

const rawStorage = {
    'assets/vue/infrastructure/storage.ts': 'the one place browser storage is read and written, keyed by workspace',
    'assets/vitest.setup.ts': 'empties the storage of the fake browser the dom test files share',
};

const thenable = (type) => (type.isUnion() ? type.types.some(thenable) : type.getProperty('then') !== undefined);

const awaitedExpect = {
    meta: {
        type: 'problem',
        schema: [],
        messages: { unawaited: 'Await this before expect: a promise is truthy and equals nothing, so the assertion checks nothing.' },
    },
    create(context) {
        const services = context.sourceCode.parserServices;
        return {
            "CallExpression:matches([callee.name='expect'], [callee.object.name='expect'][callee.property.name='soft'])"(node) {
                const [actual] = node.arguments;
                const chained = node.parent.type === 'MemberExpression' ? node.parent.property.name : undefined;
                if (actual && chained !== 'resolves' && chained !== 'rejects' && thenable(services.getTypeAtLocation(actual))) {
                    context.report({ node: actual, messageId: 'unawaited' });
                }
            },
        };
    },
};

const typedTests = [
    { files: ['assets/**/*.test.ts', 'assets/**/*Harness.ts', 'assets/vitest.setup.ts'], project: './eslint.tsconfig.json' },
    { files: ['e2e/**/*.ts'], project: './e2e/tsconfig.json' },
];

const strictTyped = typedTests.flatMap(({ files, project }) => [
    ...tseslint.configs.strictTypeChecked.map((config) => ({ ...config, files })),
    {
        files,
        languageOptions: { parserOptions: { project, tsconfigRootDir: import.meta.dirname } },
        plugins: { app: { rules: { 'no-double-assertion': doubleAssertion } } },
        rules: {
            'app/no-double-assertion': 'error',
            '@typescript-eslint/no-confusing-void-expression': ['error', { ignoreArrowShorthand: true }],
            '@typescript-eslint/restrict-template-expressions': ['error', { allowNumber: true }],
        },
    },
]);

export default [
    {
        ignores: ['node_modules/**', 'vendor/**', 'public/**', 'var/**', 'e2e/playwright-report/**', 'e2e/test-results/**'],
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
        languageOptions: { parserOptions: { parser: { js: tseslint.parser, ts: tseslint.parser, '<template>': 'espree' } } },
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
        ...applicationCode,
        languageOptions: { parserOptions: { project: './tsconfig.json', tsconfigRootDir: import.meta.dirname, extraFileExtensions: ['.vue'] } },
        plugins: { app: { rules: { 'no-double-assertion': doubleAssertion } } },
        rules: {
            ...strictTypedRules,
            'app/no-double-assertion': 'error',
            '@typescript-eslint/no-unused-vars': ['error', { argsIgnorePattern: '^_', caughtErrorsIgnorePattern: '^_' }],
            '@typescript-eslint/ban-ts-comment': ['error', { 'ts-expect-error': true, 'ts-ignore': true, 'ts-nocheck': true, 'ts-check': false }],
            '@typescript-eslint/restrict-template-expressions': ['error', { allowNumber: true }],
            '@typescript-eslint/no-confusing-void-expression': ['error', { ignoreArrowShorthand: true }],
            '@typescript-eslint/no-unnecessary-type-parameters': 'off',
        },
    },
    ...Object.keys(legacyBrowser).map((file) => ({ files: [file], rules: { '@typescript-eslint/no-deprecated': 'off' } })),
    {
        files: ['assets/**/*.dom.test.{js,ts}'],
        rules: { 'vue/one-component-per-file': 'off' },
    },
    {
        files: ['assets/vue/**/*.{js,ts,vue}'],
        rules: { 'no-restricted-properties': ['error', ...moneyRoundingGuard] },
    },
    {
        files: ['assets/vue/presentation/components/**/*.vue'],
        rules: { 'vue/no-restricted-syntax': ['error', ...indexKeyedRowGuard] },
    },
    {
        files: ['assets/vue/presentation/components/**/*.vue'],
        rules: { 'no-restricted-syntax': ['error', staleAnswerGuard, currentTimeGuard, formResetGuard, attemptGuard] },
    },
    {
        files: ['assets/vue/{application,presentation/composables,infrastructure}/**/*.{js,ts}'],
        rules: { 'no-restricted-syntax': ['error', staleAnswerGuard, currentTimeGuard, loadFailureGuard, membersGuard] },
    },
    ...Object.keys({ ...unreportedLoad, ...wideComposables }).map((file) => ({
        files: [file],
        rules: { 'no-restricted-syntax': ['error', staleAnswerGuard, currentTimeGuard, ...(file in unreportedLoad ? [] : [loadFailureGuard]), ...(file in wideComposables ? [] : [membersGuard])] },
    })),
    ...['presentation/', 'presentation/pages/', 'presentation/components/', 'application/', 'infrastructure/', 'infrastructure/api/', 'domain/', 'i18n/'].map((folder) => ({
        files: [`assets/vue/${folder}**/*.{js,ts,vue}`],
        rules: importGuard(`assets/vue/${folder}`),
    })),
    {
        files: ['assets/vue/domain/**/*.test.{js,ts}'],
        rules: importGuard('assets/vue/domain/x.test.ts'),
    },
    ...Object.keys(queryStateInComponents).map((file) => ({ files: [file], rules: importGuard(file) })),
    ...Object.keys(nonMoneyRounding).map((file) => ({ files: [file], rules: { 'no-restricted-properties': 'off' } })),
    ...Object.keys(rawNetwork).map((file) => ({ files: [file], rules: { 'no-restricted-globals': ['error', ...storageGlobals] } })),
    ...Object.keys(rawStorage).map((file) => ({ files: [file], rules: { 'no-restricted-globals': ['error', ...networkGlobals] } })),
    ...Object.keys(formReset).map((file) => ({ files: [file], rules: { 'no-restricted-syntax': ['error', staleAnswerGuard, currentTimeGuard, attemptGuard] } })),
    ...Object.keys(bareAttempt).map((file) => ({ files: [file], rules: { 'no-restricted-syntax': ['error', staleAnswerGuard, currentTimeGuard, formResetGuard] } })),
    ...Object.keys(currentTime).map((file) => ({ files: [file], rules: { 'no-restricted-syntax': ['error', staleAnswerGuard] } })),
    {
        files: ['assets/vue/infrastructure/responseCache.ts'],
        rules: { 'no-restricted-syntax': 'off' },
    },
    ...strictTyped,
    {
        files: typedTests[0].files,
        rules: { '@typescript-eslint/require-await': 'off' },
    },
    {
        files: ['e2e/**/*.js'],
        languageOptions: { globals: globals.node },
    },
    {
        files: ['e2e/**/*.ts'],
        plugins: { local: { rules: { 'no-unawaited-expect': awaitedExpect } } },
        rules: {
            '@typescript-eslint/no-unused-vars': ['error', { argsIgnorePattern: '^_', ignoreRestSiblings: true }],
            '@typescript-eslint/no-invalid-void-type': 'off',
            'no-empty-pattern': ['error', { allowObjectPatternsAsParameters: true }],
            'local/no-unawaited-expect': 'error',
        },
    },
    {
        files: ['e2e/tests/support/focus-watch.ts'],
        rules: { '@typescript-eslint/unbound-method': 'off' },
    },
];
