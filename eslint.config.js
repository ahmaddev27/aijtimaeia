import js from '@eslint/js';
import eslintReact from '@eslint-react/eslint-plugin';
import stylistic from '@stylistic/eslint-plugin';
import prettier from 'eslint-config-prettier/flat';
import { createTypeScriptImportResolver } from 'eslint-import-resolver-typescript';
import { createNodeResolver, importX } from 'eslint-plugin-import-x';
import reactHooks from 'eslint-plugin-react-hooks';
import globals from 'globals';
import typescript from 'typescript-eslint';

const controlStatements = [
    'if',
    'return',
    'for',
    'while',
    'do',
    'switch',
    'try',
    'throw',
];
const paddingAroundControl = [
    ...controlStatements.flatMap((stmt) => [
        { blankLine: 'always', prev: '*', next: stmt },
        { blankLine: 'always', prev: stmt, next: '*' },
    ]),
];

/** @type {import('eslint').Linter.Config[]} */
export default [
    js.configs.recommended,
    reactHooks.configs.flat['recommended-latest'],
    ...typescript.configs.recommended,
    {
        // Same guards the old eslint-plugin-react recommended set gave; React 19 removed the rest.
        plugins: { '@eslint-react': eslintReact },
        languageOptions: {
            globals: {
                ...globals.browser,
            },
        },
        rules: {
            '@eslint-react/no-missing-key': 'error',
            '@eslint-react/no-missing-component-display-name': 'error',
            '@eslint-react/no-direct-mutation-state': 'error',
            '@eslint-react/no-unsafe-component-will-mount': 'error',
            '@eslint-react/no-unsafe-component-will-receive-props': 'error',
            '@eslint-react/no-unsafe-component-will-update': 'error',
            '@eslint-react/jsx-no-comment-textnodes': 'error',
            '@eslint-react/jsx-no-children-prop': 'error',
            '@eslint-react/dom-no-dangerously-set-innerhtml-with-children':
                'error',
            '@eslint-react/dom-no-find-dom-node': 'error',
            '@eslint-react/dom-no-render-return-value': 'error',
            '@eslint-react/dom-no-unknown-property': 'error',
            '@eslint-react/dom-no-unsafe-target-blank': 'error',
        },
    },
    {
        plugins: {
            'import-x': importX,
        },
        settings: {
            'import-x/resolver-next': [
                createTypeScriptImportResolver({
                    alwaysTryTypes: true,
                    project: './tsconfig.json',
                }),
                createNodeResolver(),
            ],
        },
        rules: {
            // Native dialogs go through useConfirm(); scope analysis keeps the hook's own `confirm` allowed.
            'no-alert': 'error',
            '@typescript-eslint/no-explicit-any': 'off',
            '@typescript-eslint/consistent-type-imports': [
                'error',
                {
                    prefer: 'type-imports',
                    fixStyle: 'separate-type-imports',
                },
            ],
            'import-x/order': [
                'error',
                {
                    groups: [
                        'builtin',
                        'external',
                        'internal',
                        'parent',
                        'sibling',
                        'index',
                    ],
                    alphabetize: {
                        order: 'asc',
                        caseInsensitive: true,
                    },
                },
            ],
            'import-x/consistent-type-specifier-style': [
                'error',
                'prefer-top-level',
            ],
        },
    },
    {
        plugins: {
            '@stylistic': stylistic,
        },
        rules: {
            '@stylistic/padding-line-between-statements': [
                'error',
                ...paddingAroundControl,
            ],
        },
    },
    {
        ignores: [
            'vendor',
            'node_modules',
            'public',
            'bootstrap/ssr',
            'tailwind.config.js',
            'vite.config.ts',
            'tests/k6',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
            'tests/mobile/**',
        ],
    },
    {
        files: ['scripts/**/*.mjs', 'vitest.config.ts', 'tests/e2e/**/*.ts'],
        languageOptions: { globals: { ...globals.node } },
    },
    {
        // The old plugin never looked at createElement props; tests pass `children` that way on purpose.
        files: ['**/*.test.ts', '**/*.test.tsx'],
        rules: { '@eslint-react/jsx-no-children-prop': 'off' },
    },
    prettier, // Turn off all rules that might conflict with Prettier
    {
        plugins: {
            '@stylistic': stylistic,
        },
        rules: {
            curly: ['error', 'all'],
            '@stylistic/brace-style': ['error', '1tbs', { allowSingleLine: false }],
        },
    },
];
