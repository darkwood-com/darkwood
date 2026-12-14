module.exports = {
  testEnvironment: 'node',
  transform: { '^.+\\.tsx?$': ['@swc/jest', { jsc: { parser: { syntax: 'typescript' }, target: 'es2024' } }] },
  testRegex: '(/__tests__/.*|\\.(test|spec))\\.(ts|tsx|js)$',
};
