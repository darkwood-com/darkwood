{ pkgs ? import (import ../../../darkwood-php/src/Darkwood/Component/Navi/tools/env/nixpkgs-source.nix ./flake.lock).outPath {}
, withQualityTools ? false
}:
import ../../../darkwood-php/src/Darkwood/Component/Navi/tools/env/shell.nix {
  inherit pkgs withQualityTools;
  php = pkgs.php85;
  name = "darkwood-portal-app";
  extraExtensions = { all, ... }: with all; [
    pdo_sqlite sqlite3 mbstring intl openssl simplexml iconv
  ];
  extraPackages = with pkgs; [ sqlite curl unzip ];
}
