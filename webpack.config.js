/**
 * The wp-scripts defaults with two changes: entries live in assets/src and
 * the bundles land in assets/dist.
 */
const path = require('path');
const defaultConfig = require('@wordpress/scripts/config/webpack.config');

module.exports = {
    ...defaultConfig,
    entry: {
        'fluko-admin-ui': './assets/src/fluko-admin-ui.js',
        // Not "admin": WP-CLI takes admin.js for a minified a.js and saves its
        // translations under that name.
        manage: './assets/src/manage.js',
        storefront: './assets/src/storefront.js',
        block: './assets/src/block.js',
    },
    output: {
        ...defaultConfig.output,
        path: path.resolve(__dirname, 'assets/dist'),
    },
};
