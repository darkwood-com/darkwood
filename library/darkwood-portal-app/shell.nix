{ pkgs ? import (let
  input = (builtins.fromJSON (builtins.readFile ./flake.lock)).nodes.nixpkgs.locked;
  source = builtins.fetchTree { inherit (input) type owner repo rev narHash; };
in source.outPath) {} }:
let
  php = pkgs.php85.buildEnv {
    extensions = { enabled, all }: pkgs.lib.unique (enabled ++ (with all; [
      pdo_sqlite sqlite3 mbstring intl openssl simplexml iconv
    ]));
  };
in pkgs.mkShell {
  packages = [ php php.packages.composer pkgs.sqlite pkgs.curl pkgs.unzip ];
}
