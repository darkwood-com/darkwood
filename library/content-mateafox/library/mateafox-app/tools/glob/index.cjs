const { glob, globSync, hasMagic } = require('glob-patched');

// Gatsby's build tools still expect the callback API and the sync alias.
function legacyGlob(pattern, options, callback) {
    if (typeof options === 'function') {
        callback = options;
        options = undefined;
    }

    return glob(pattern, options).then(matches => callback(null, matches), callback);
}

legacyGlob.sync = globSync;
legacyGlob.hasMagic = hasMagic;

module.exports = legacyGlob;
