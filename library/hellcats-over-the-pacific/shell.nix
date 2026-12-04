# Python for tools/: Pillow for resedit.py's PNG pixel comparisons (without it `verify`
# reports metadata drift), Capstone for the optional m68k checks of tools/qa/test_regression.py.
{ pkgs ?
    let navi = ../darkwood-php/src/Darkwood/Component/Navi/tools/env;
    in import (import (navi + "/nixpkgs-source.nix") (navi + "/flake.lock")).outPath {}
}:
pkgs.mkShell {
  packages = [ (pkgs.python3.withPackages (p: [ p.pillow p.capstone ])) ];
}
