# PHP GD compares decoded ResEdit pixels with PNG exports. PHP FFI uses Capstone
# for disassembly and Unicorn for original M68020 fixture execution.
{ pkgs ?
    let navi = ../darkwood-php/src/Darkwood/Component/Navi/tools/env;
    in import (import (navi + "/nixpkgs-source.nix") (navi + "/flake.lock")).outPath {}
}:
pkgs.mkShell {
  CAPSTONE_LIBRARY = "${pkgs.capstone}/lib/libcapstone${pkgs.stdenv.hostPlatform.extensions.sharedLibrary}";
  UNICORN_LIBRARY = "${pkgs.unicorn}/lib/libunicorn${pkgs.stdenv.hostPlatform.extensions.sharedLibrary}";
  packages = [
    (pkgs.php.withExtensions ({ enabled, all }: pkgs.lib.unique (enabled ++ [ all.ffi all.gd ])))
  ];
}
