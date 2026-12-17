{ packageSet, runtime }:
let
  pins = builtins.fromJSON (builtins.readFile ./quality.json);
  phars = builtins.mapAttrs (_: source: packageSet.fetchurl source) pins;
  phpTool = name: phar: packageSet.writeShellScriptBin name ''
    ${packageSet.lib.optionalString (name == "phpstan") "export NAVI_PHPUNIT_PHAR=${phars.phpunit}"}
    exec ${runtime}/bin/php ${phar} "$@"
  '';
in {
  inherit phars;
  binaries = builtins.mapAttrs phpTool phars;
}
