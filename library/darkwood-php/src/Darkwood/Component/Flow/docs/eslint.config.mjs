import js from '@eslint/js';
import globals from 'globals';

export default [
  { ignores: ['src/assets/js/index.js', 'src/assets/js/katex.js', 'src/assets/js/vendor/**'] },
  {
    files: ['src/{assets/js,config,functions}/**/*.js'],
    languageOptions: {
      ecmaVersion: 2020,
      globals: {
        ...globals.browser,
        ...globals.node,
        Atomics: 'readonly',
        SharedArrayBuffer: 'readonly',
      },
    },
    rules: {
      ...js.configs.recommended.rules,
      quotes: ['error', 'single'],
      'comma-dangle': ['error', {
        arrays: 'always-multiline',
        objects: 'always-multiline',
        imports: 'always-multiline',
        exports: 'always-multiline',
        functions: 'ignore',
      }],
    },
  },
];
