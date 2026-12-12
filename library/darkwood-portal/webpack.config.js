import Encore from '@symfony/webpack-encore';
import { createRequire } from 'node:module';
import path from 'node:path';

// Resolve the admin workspace so Bootstrap 3 never resolves to the public site's Bootstrap 5.
const adminRequire = createRequire(new URL('./assets/admin/package.json', import.meta.url));
const adminPackages = {
    'jquery': ['dist'],
    'jquery-ui-dist': ['.'],
    'bootstrap': ['dist'],
    'font-awesome': ['css', 'fonts'],
    'animate.css': ['.'],
    'bootstrap-datepicker': ['dist'],
    'bootstrap-select': ['dist'],
    'bootstrap-switch': ['dist'],
    'jquery-slimscroll': ['.'],
    'gritter': ['css', 'js', 'images'],
    'tag-it': ['css', 'js'],
    'konami': ['.'],
    'trumbowyg': ['dist'],
};

// Manually configure the runtime environment if not already configured yet by the "encore" command.
// It's useful when you use tools that rely on webpack.config.js file.
if (!Encore.isRuntimeEnvironmentConfigured()) {
    Encore.configureRuntimeEnvironment(process.env.NODE_ENV || 'dev');
}

Encore
    // directory where compiled assets will be stored
    .setOutputPath('public/build/')
    // public path used by the web server to access the output path
    .setPublicPath('/build')
    // only needed for CDN's or subdirectory deploy
    //.setManifestKeyPrefix('build/')

    /*
     * ENTRY CONFIG
     *
     * Each entry will result in one JavaScript file (e.g. app.js)
     * and one CSS file (e.g. app.css) if your JavaScript imports CSS.
     */
    .addEntry('app', './assets/js/app.js')
    .addStyleEntry('podcast', './assets/styles/theme-podcasts.css')
    .addStyleEntry('article-index', './assets/styles/article-index.css')
    .addStyleEntry('darkwood-home', [
        './vendor/darkwood/darkwood-bundle/assets/styles/catalog.css',
        './vendor/darkwood/darkwood-bundle/assets/styles/bootstrap-darkwood-home.css',
        './assets/styles/darkwood-home.css',
    ])
    .copyFiles({
        from: './assets/images',
        to: 'images/[path][name].[hash:8].[ext]',
        pattern: /(?:^|[/\\])(?:blog-header|darkwood-header)[/\\][^/\\]+\.webp$/,
    })

    // When enabled, Webpack "splits" your files into smaller pieces for greater optimization.
    .splitEntryChunks()
    .configureSplitChunks((options) => {
        // Keep each article index on a single render-blocking Encore stylesheet.
        options.chunks = (chunk) => !['article-index', 'darkwood-home'].includes(chunk.name);
    })

    // will require an extra script tag for runtime.js
    // but, you probably want this, unless you're building a single-page app
    .enableSingleRuntimeChunk()

    /*
     * FEATURE CONFIG
     *
     * Enable & configure other features below. For a full
     * list of features, see:
     * https://symfony.com/doc/current/frontend.html#adding-more-features
     */
    .cleanupOutputBeforeBuild()

    // Displays build status system notifications to the user
    // .enableBuildNotifications()

    .enableSourceMaps(!Encore.isProduction())
    // enables hashed filenames (e.g. app.abc123.css)
    .enableVersioning(Encore.isProduction())

    // Configure JS and CSS minimizers
    // .configureJsMinimizerPlugin((options, MinimizerPlugin) => {
    //     options.minify = MinimizerPlugin.esbuildMinify
    // })
    // .configureCssMinimizerPlugin((options, MinimizerPlugin) => {
    //     options.minify = MinimizerPlugin.lightningCssMinify;
    // })

    // configure Babel
    .configureBabel((config) => {
        config.plugins.push(['polyfill-corejs3', { method: 'usage-global', version: '3.49' }]);
    })

    // uncomment if you use TypeScript
    //.enableTypeScriptLoader()

    // uncomment if you use React
    //.enableReactPreset()

    // uncomment to get integrity="..." attributes on your script & link tags
    // requires WebpackEncoreBundle 1.4 or higher
    //.enableIntegrityHashes(Encore.isProduction())

    // uncomment if you're having problems with a jQuery plugin
    //.autoProvidejQuery()
;

for (const [name, directories] of Object.entries(adminPackages)) {
    const root = path.dirname(adminRequire.resolve(`${name}/package.json`));
    const output = name === 'bootstrap' ? 'bootstrap-debian/3.4.1-deb12u2' : name;
    Encore.copyFiles({
        from: root,
        to: `admin/vendor/${output}/[path][name].[ext]`,
        pattern: /(?:^|[/\\])(?:LICENSE|LICENCE|COPYING)(?:[^/\\]*)$/i,
    });
    for (const directory of directories) {
        Encore.copyFiles({
            from: path.join(root, directory),
            to: `admin/vendor/${output}/${directory === '.' ? '' : `${directory}/`}[path][name].[ext]`,
            pattern: /\.(?:js|css|woff2?|ttf|eot|svg|png|gif)$/,
        });
    }
}

export default await Encore.getWebpackConfig();
