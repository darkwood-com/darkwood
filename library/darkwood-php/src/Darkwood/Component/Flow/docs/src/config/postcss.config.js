const autoprefixer = require('autoprefixer');
const purgeCSSPlugin = require('@fullhuman/postcss-purgecss');

module.exports = {
  plugins: [
    autoprefixer(),
    purgeCSSPlugin({
      content: [
        './layouts/**/*.html',
        './content/**/*.md',
        // These styles contain selectors added at runtime.
        './assets/scss/components/_buttons.scss',
        './assets/scss/components/_code.scss',
        './assets/scss/components/_diagrams.scss',
        './assets/scss/components/_syntax.scss',
        './assets/scss/components/_search.scss',
        './assets/scss/common/_dark.scss',
        './../node_modules/bootstrap/scss/_dropdown.scss',
        './../node_modules/katex/dist/katex.css',
      ],
      safelist: [
        'lazyloaded',
        'table',
        'thead',
        'tbody',
        'tr',
        'th',
        'td',
        'h5',
        'alert-link',
      ],
    }),
  ],
}
