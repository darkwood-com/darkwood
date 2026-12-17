# Shared PHP shell only: no application source, services or tool downloads.
{ pkgs ? null
, php ? null
, lockFile ? null
, system ? builtins.currentSystem
, extraExtensions ? (_: [])
, extraConfig ? ""
, extraPackages ? []
, withQualityTools ? false
, shellHook ? ""
, name ? "darkwood-php"
}:
let
  # The native --file entry point reads only the lock, never the application tree.
  lockedSource = import ./nixpkgs-source.nix (if lockFile == null then ./flake.lock else lockFile);
  packageSet = if pkgs != null then pkgs else
    import lockedSource.outPath { inherit system; config = {}; overlays = []; };
  basePhp = if php == null then packageSet.php86 else php;
  runtime = assert builtins.elem (packageSet.lib.versions.majorMinor basePhp.version) [ "8.5" "8.6" ]; basePhp.buildEnv {
    extensions = available: packageSet.lib.unique (available.enabled ++ extraExtensions available);
    inherit extraConfig;
  };
  quality = import ./quality.nix { inherit packageSet runtime; };
  qualityTools = [ packageSet.symfony-cli runtime.packages.castor ]
    ++ builtins.attrValues quality.binaries;
  additions = if builtins.isFunction extraPackages then extraPackages packageSet else extraPackages;
in packageSet.mkShellNoCC {
  inherit name;
  packages = [ runtime runtime.packages.composer packageSet.bashInteractive packageSet.bashInteractive.man ]
    ++ packageSet.lib.optionals withQualityTools qualityTools
    ++ additions;
  NAVI_PHPUNIT_PHAR = if withQualityTools then quality.phars.phpunit else null;
  COMPOSER_MEMORY_LIMIT = "-1";
  # Keep the pinned package definitions reachable from an offline shell profile.
  DARKWOOD_NIXPKGS_SOURCE = if pkgs == null then lockedSource.outPath else null;
  shellHook = ''
    # Do not inherit a scan directory from a different PHP installation.
    export PHP_INI_SCAN_DIR="${runtime}/lib''${DARKWOOD_PHP_INI_DIR:+:$DARKWOOD_PHP_INI_DIR}"
    export SYMFONY_CLI_PHP_BINARY_PATH="${runtime}/bin/php"
    ${shellHook}
  '';
}
