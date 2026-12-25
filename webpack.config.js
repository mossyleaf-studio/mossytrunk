import Encore from '@symfony/webpack-encore';

const assetsDir = process.env.ASSETS_DIR ?? 'build';

if (!Encore.isRuntimeEnvironmentConfigured()) {
    Encore.configureRuntimeEnvironment(process.env.NODE_ENV || 'dev');
}

Encore
    .setOutputPath(`public/${assetsDir}/`)
    .setPublicPath(`/${assetsDir}`)
    .setManifestKeyPrefix('build/')

    .addEntry('app', './assets/app.js')

    .splitEntryChunks()
    .configureSplitChunks((splitChunks) => {
        splitChunks.cacheGroups = {
            ...splitChunks.cacheGroups,
            ui: {
                test: /[\\/]assets[\\/]vue[\\/]presentation[\\/](components[\\/]ui|layouts)[\\/]/,
                name: 'ui',
                chunks: 'all',
                enforce: true,
                priority: 20,
            },
            sharedComponents: {
                test: /[\\/]assets[\\/]vue[\\/](presentation[\\/](components|composables)|application|composables|domain|i18n|infrastructure)[\\/]/,
                name: 'shared-components',
                chunks: 'async',
                minChunks: 2,
                enforce: true,
                priority: 10,
            },
        };
    })

    .enableVueLoader(() => {}, { runtimeCompilerBuild: false })
    .enableTypeScriptLoader((config) => {
        config.appendTsSuffixTo = [/\.vue$/];
        config.transpileOnly = true;
    })
    .configureDevServerOptions((options) => {
        options.allowedHosts = 'all';
        options.allowedOrigins = 'all';
        options.client = { webSocketURL: { hostname: 'localhost', port: Number(process.env.DEV_SERVER_PORT ?? 8081) } };
    })
    .configureMiniCssExtractPlugin(() => {}, (options) => {
        options.ignoreOrder = true;
    })
    .addLoader({
        test: /@hotwired[\\/]turbo[\\/]dist[\\/]turbo\.es2017-esm\.js$/,
        loader: 'string-replace-loader',
        options: { search: 'const PREFETCH_DELAY = 100;', replace: 'const PREFETCH_DELAY = 0;', strict: true },
    })
    .configureDefinePlugin((options) => {
        options.__VUE_I18N_FULL_INSTALL__ = JSON.stringify(true);
        options.__VUE_I18N_LEGACY_API__ = JSON.stringify(false);
        options.__INTLIFY_PROD_DEVTOOLS__ = JSON.stringify(false);
        options.__INTLIFY_DROP_MESSAGE_COMPILER__ = JSON.stringify(false);
    })

    .enableStimulusBridge('./assets/controllers.json')

    .enableSingleRuntimeChunk()

    .cleanupOutputBeforeBuild()

    .enableSourceMaps(true)
    .enableVersioning(Encore.isProduction())

    .configureBabel((config) => {
        config.plugins.push(['polyfill-corejs3', { method: 'usage-global', version: '3.52' }]);
    })

;

if (process.env.ASSETS_DIR) {
    Encore.enableBuildCache({ config: [import.meta.filename] });
}

export default await Encore.getWebpackConfig();
