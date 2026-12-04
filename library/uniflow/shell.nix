{ pkgs ?
    let
      lock = builtins.fromJSON (builtins.readFile ./flake.lock);
      input = lock.nodes.${lock.nodes.${lock.root}.inputs.nixpkgs}.locked;
      source = builtins.fetchTree { inherit (input) type owner repo rev narHash; };
    in import source.outPath {}
}:
let
  php = pkgs.php86;
in pkgs.mkShellNoCC {
  packages = [
    php
    php.packages.composer
    pkgs.nodejs_22
  ];
}
