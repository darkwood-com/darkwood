const path = require('path');

const config = {
    entry: './src/index.ts',
    output: {
        filename: 'node.js',
        publicPath: "/",
        path: path.resolve(__dirname, 'dist')
    },
    devServer: {
        headers: {
            "Access-Control-Allow-Origin": "*"
        },
        static: {
            directory: path.resolve(__dirname, 'dist/js')
        },
        historyApiFallback: true
    },
    module: {
        rules: [
            {
                test: /\.ts$/i,
                loader: path.resolve(__dirname, 'typescript-loader.cjs'),
                exclude: /node_modules/,
            },
        ],
    },
    resolve: {
        extensions: ['.ts'],
    },
    target: 'node'
};

module.exports = config;
