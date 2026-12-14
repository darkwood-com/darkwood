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
  phpTool = name: url: sha256:
    let phar = packageSet.fetchurl { inherit url sha256; };
    in packageSet.writeShellScriptBin name ''
      exec ${runtime}/bin/php ${phar} "$@"
    '';
  qualityTools = with packageSet; [
    symfony-cli
    runtime.packages.castor
    (phpTool "phpstan" "https://github.com/phpstan/phpstan/releases/download/2.3.7/phpstan.phar"
      "87fa9aa451bb9b61d7c65d40ec7d14d5bab67e3ad74ce75a09b3140d6f22631a")
    (phpTool "psalm" "https://github.com/vimeo/psalm/releases/download/7.12.0/psalm.phar"
      "6d632443537a38d7089983d16b14d7e798434a578e501dd8342f35656136d17b")
    (phpTool "php-cs-fixer" "https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/releases/download/v3.95.33/php-cs-fixer.phar"
      "b5250585d52f38ab769a53af0be737ae8723aaf67e2f195ebdbae8a086e7a5f0")
    (phpTool "phpunit" "https://phar.phpunit.de/phpunit-13.5.2.phar"
      "1e7392ca29b4e0caec0a8a7891947e671dd3620204e2b3f38056fdea846c93a8")
  ];
  additions = if builtins.isFunction extraPackages then extraPackages packageSet else extraPackages;
in packageSet.mkShellNoCC {
  inherit name;
  packages = [ runtime runtime.packages.composer packageSet.bashInteractive packageSet.bashInteractive.man ]
    ++ packageSet.lib.optionals withQualityTools qualityTools
    ++ additions;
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
