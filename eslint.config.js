import js from '@eslint/js';
import eslintReact from '@eslint-react/eslint-plugin';
import { defineConfig } from 'eslint/config';
import globals from 'globals';
import reactHooks from 'eslint-plugin-react-hooks';
import { reactRefresh } from 'eslint-plugin-react-refresh';

export default defineConfig(
  { ignores: ['dist/'] },
  {
    files: ['**/*.{js,jsx}'],
    extends: [js.configs.recommended, eslintReact.configs.recommended, reactRefresh.configs.vite()],
    languageOptions: {
      ecmaVersion: 'latest',
      sourceType: 'module',
      parserOptions: { ecmaFeatures: { jsx: true } },
      globals: globals.browser,
    },
    plugins: { 'react-hooks': reactHooks },
    rules: {
      // Treat the new preset's advisories as errors so the per-file migration
      // baseline can only shrink. Run eslint --prune-suppressions after fixes.
      '@eslint-react/dom-no-dangerously-set-innerhtml': 'error',
      '@eslint-react/exhaustive-deps': 'error',
      '@eslint-react/naming-convention-ref-name': 'error',
      '@eslint-react/no-array-index-key': 'error',
      '@eslint-react/no-clone-element': 'error',
      '@eslint-react/purity': 'error',
      '@eslint-react/set-state-in-effect': 'error',
      '@eslint-react/use-state': 'error',
      '@eslint-react/web-api-no-leaked-event-listener': 'error',
      '@eslint-react/web-api-no-leaked-timeout': 'error',
      'react-hooks/rules-of-hooks': 'error',
      'react-hooks/exhaustive-deps': 'warn',
      'react-refresh/only-export-components': [
        'warn',
        { allowConstantExport: true },
      ],
    },
  },
);
