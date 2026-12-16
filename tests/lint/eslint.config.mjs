// Mistakes, not style. Run with: scripts/ci analyse
import js from '@eslint/js';
import globals from 'globals';

// The admin and public scripts are joined into one file each, so they share these.
const shared = ['RSGP_MODEL', 'RSGP_TOAST', 'rsgp_esc', 'rsgp_get_error', 'rsgp_popup_open', 'rsgp_init', 'rsgp_steps', 'rsgp_badge_kit'];

const rules = {
    ...js.configs.recommended.rules,
    'no-empty': ['error', { allowEmptyCatch: true }],
    'no-unused-vars': ['error', { vars: 'local', caughtErrors: 'none', args: 'none' }],
    'no-eval': 'error',
    'no-implied-eval': 'error',
    'no-var': 'off',
};

export default [
    {
        files: ['assets/src/js/*.js'],
        ignores: ['assets/src/js/admin-apexcharts.js'],
        languageOptions: { ecmaVersion: 2020, sourceType: 'script', globals: { ...globals.browser, ...globals.jquery, wp: 'readonly', ajaxurl: 'readonly', rpi: 'writable', ApexCharts: 'readonly', ...Object.fromEntries(shared.map(name => [name, 'readonly'])) } },
        rules: { ...rules, 'no-redeclare': ['error', { builtinGlobals: false }] },
    },
    {
        files: ['scripts/*.mjs', 'tests/e2e/*.mjs', 'tests/lint/*.mjs'],
        languageOptions: { ecmaVersion: 2024, sourceType: 'module', globals: { ...globals.node, ...globals.browser, rpi: 'readonly' } },
        rules,
    },
];
