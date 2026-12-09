// Gatsby's binary installers expect a CommonJS function returning a promise.
module.exports = async function decompress(input, output, options) {
  const { default: extract } = await import('@xhmikosr/decompress');
  return extract(input, output, options);
};
