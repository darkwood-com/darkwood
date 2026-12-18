const path = require('path');
const fs = require('fs');

const Encore = require('@symfony/webpack-encore').default;

// Babel 8 otherwise defaults to development JSX even when Encore bundles production React.
if (Encore.isProduction()) {
    process.env.BABEL_ENV = 'production';
}

// Build the Sylius entries with the same Encore instance as the application.
async function syliusConfig(name) {
    const dir = path.dirname(require.resolve(`@sylius/${name}-bundle/package.json`));
    Encore
        .setOutputPath(`public/build/${name}/`)
        .setPublicPath(`/build/${name}`)
        .addEntry(`${name}-entry`, path.join(dir, 'entrypoint.js'))
        .disableSingleRuntimeChunk()
        .cleanupOutputBeforeBuild()
        .enableSourceMaps(!Encore.isProduction())
        .enableVersioning(Encore.isProduction())
        .enableSassLoader(options => {
            options.additionalData = `$rootDir: '${__dirname}';`;
            options.sassOptions = { ...options.sassOptions, charset: false };
        });
    if (name === 'admin') {
        Encore.addEntry('admin-product-entry', path.join(dir, 'product-entrypoint.js'));
    }
    const pending = Encore.getWebpackConfig();
    Encore.reset();
    const config = await pending;
    config.name = name;
    config.externals = { ...config.externals, window: 'window', document: 'document' };
    Encore.reset();
    return config;
}

const adminConfig = syliusConfig('admin');
const shopConfig = syliusConfig('shop');

// Shared controllers
const common_controllers = path.resolve(__dirname, './assets/controllers.json');

// App shop config
Encore
    .setOutputPath('public/build/app/shop')
    .setPublicPath('/build/app/shop')
    .addEntry('app-shop-entry', './assets/shop/entrypoint.js')
    .addAliases({
        '@vendor': path.resolve(__dirname, 'vendor'),
    })
    .disableSingleRuntimeChunk()
    .cleanupOutputBeforeBuild()
    .enableSourceMaps(!Encore.isProduction())
    .enableVersioning(Encore.isProduction())
    .enableSassLoader()
    // .enableStimulusBridge(path.resolve(__dirname, './assets/shop/controllers.json'))
    // remove the following line if you don't want to add automatically controllers provided by plugins
    // You then have to copy them to assets/shop/controllers.json
    .enableStimulusBridge(mergeControllers(
      'shop',
      [common_controllers, path.resolve(__dirname, './assets/shop/controllers.json')]
    ))
;

async function appConfig(name) {
    const config = await Encore.getWebpackConfig();
    config.name = name;
    config.externals = Object.assign({}, config.externals, {
        window: 'window',
        document: 'document'
    });
    return config;
}

const appShopConfig = appConfig('app.shop');
Encore.reset();

// App admin config
Encore
    .setOutputPath('public/build/app/admin')
    .setPublicPath('/build/app/admin')
    .addEntry('app-admin-entry', './assets/admin/entrypoint.js')
    .addAliases({
        '@vendor': path.resolve(__dirname, 'vendor'),
    })
    .disableSingleRuntimeChunk()
    .cleanupOutputBeforeBuild()
    .enableSourceMaps(!Encore.isProduction())
    .enableVersioning(Encore.isProduction())
    .enableSassLoader()
    //.enableStimulusBridge(path.resolve(__dirname, './assets/admin/controllers.json'))
    // remove the following line if you don't want to add automatically controllers provided by plugins
    // You then have to copy them to assets/shop/controllers.json
    .enableStimulusBridge(mergeControllers(
      'admin',
      [common_controllers, path.resolve(__dirname, './assets/admin/controllers.json')]
    ))
;

const appAdminConfig = appConfig('app.admin');

module.exports = Promise.all([shopConfig, adminConfig, appShopConfig, appAdminConfig]);

/**
 * Merge controllers.json from multiple files into one and store in cache
 * Used to merge both controllers.json fed by packages and the one from the app
 */
function mergeControllers(name, filePaths, cacheDir = 'var/cache/webpack') {
  const merged = filePaths.reduce(
    (acc, filePath) => {
      const json = JSON.parse(fs.readFileSync(filePath, 'utf-8'));
      acc.controllers  = { ...acc.controllers,  ...json.controllers  };
      acc.entrypoints  = { ...acc.entrypoints,  ...json.entrypoints  };
      return acc;
    },
    { controllers: {}, entrypoints: {} }
  );

  const tmpDir    = path.resolve(__dirname, cacheDir);
  if (!fs.existsSync(tmpDir)) fs.mkdirSync(tmpDir, { recursive: true });

  const outFile = path.join(tmpDir, `controllers.merged.${name}.json`);
  fs.writeFileSync(outFile, JSON.stringify(merged, null, 2), 'utf-8');

  return outFile;
}
