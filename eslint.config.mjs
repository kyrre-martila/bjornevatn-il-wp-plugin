export default [{
  files: ['tools/*.mjs'],
  languageOptions: { ecmaVersion: 2024, sourceType: 'module', globals: { console: 'readonly', URL: 'readonly' } },
  rules: { 'no-undef': 'error', 'no-unused-vars': 'error', 'eqeqeq': 'error', 'curly': 'error' },
}];
