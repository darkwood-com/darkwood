# Changelog

## Unreleased

- Require Symfony 8.2 or later in the 8.x series and drop support for Symfony 7.4 and 8.1

## 8.2.0

- Ship the shared Bootstrap/Sass theme, its compiled CSS, and the Uniflow stylesheet. Consumers load the CSS through AssetMapper without a Node.js build.
- Bundle Jost fonts, SVG theme controls, product logos and the X logo. Apply the shared navbar colors, focus styles and font smoothing.
- Update the Darkwood Identity navigation and footer, including the Job and Slide names, logos and canonical links.
- Declare AssetMapper as a direct dependency. Symfony 8.2 is supported alongside the existing Symfony 7.4 and 8.1 lines. PHP 8.4 remains the minimum.

Existing applications can keep their product styles. Load the shared CSS before local overrides and rebuild the AssetMapper output. Update product keys and logo paths to `job` and `slide` where the old plural identifiers are still referenced.
