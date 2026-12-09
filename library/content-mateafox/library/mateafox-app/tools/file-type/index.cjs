// Gatsby's file sources call the former CommonJS API.
exports.fromBuffer = async function (buffer) {
    const { fileTypeFromBuffer } = await import('file-type-patched');
    return fileTypeFromBuffer(buffer);
};

exports.fromFile = async function (filename) {
    const { fileTypeFromFile } = await import('file-type-patched');
    return fileTypeFromFile(filename);
};
