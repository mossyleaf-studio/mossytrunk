import js from '@eslint/js';
import pluginVue from 'eslint-plugin-vue';
import globals from 'globals';

const staleAnswerGuard = {
    selector: "AssignmentExpression[left.property.name='value'][right.type='AwaitExpression']",
    message: 'Load through useApi().load, which drops stale answers; never assign an awaited result to .value.',
};

const moneyRounding = 'Round money through composables/cents.js (roundHalfAwayFromZero, toCents, prorate, equally), as PHP does.';
const moneyRoundingGuard = [
    ...['round', 'floor', 'ceil'].map((property) => ({ object: 'Math', property, message: moneyRounding })),
    { property: 'toFixed', message: moneyRounding },
];

const nonMoneyRounding = {
    'assets/vue/composables/cents.js': 'the one place money is rounded',
    'assets/vue/composables/useRelativeDay.js': 'whole days between two dates',
    'assets/vue/composables/useDate.js': 'whole days between two dates',
    'assets/vue/composables/usePagination.js': 'page count',
    'assets/vue/components/reports/EventHeat.vue': 'heat level of a rate',
    'assets/vue/components/accounting/OrdersExport.vue': 'first month of a quarter',
    'assets/vue/pages/OrderCheckPage.vue': 'progress percentage',
};

export default [
    {
        ignores: ['node_modules/**', 'vendor/**', 'public/**', 'var/**'],
    },
    js.configs.recommended,
    ...pluginVue.configs['flat/recommended'],
    {
        files: ['assets/**/*.{js,vue}', 'webpack.config.js'],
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
            'no-restricted-syntax': ['error', staleAnswerGuard],
        },
    },
    {
        files: ['assets/vue/**/*.{js,vue}'],
        rules: { 'no-restricted-properties': ['error', ...moneyRoundingGuard] },
    },
    ...Object.keys(nonMoneyRounding).map((file) => ({ files: [file], rules: { 'no-restricted-properties': 'off' } })),
    {
        files: ['assets/vue/composables/responseCache.js', 'assets/vue/components/orders/MergeOrderForm.vue'],
        rules: { 'no-restricted-syntax': 'off' },
    },
];
