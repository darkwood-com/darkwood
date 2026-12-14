const {stripTypeScriptTypes} = require('node:module')

module.exports = function compile(source) {
    return stripTypeScriptTypes(source, {mode: 'transform'})
}
