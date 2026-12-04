{ pkgs ?
    let
      lock = builtins.fromJSON (builtins.readFile ./flake.lock);
      input = lock.nodes.${lock.nodes.${lock.root}.inputs.nixpkgs}.locked;
      source = builtins.fetchTree { inherit (input) type owner repo rev narHash; };
    in import source.outPath {}
}:
let
  php = pkgs.php86.buildEnv {
    extensions = { enabled, all }:
      pkgs.lib.unique (enabled ++ [
        all.apcu
        all.bcmath
        all.gd
        all.intl
        all.mbstring
        all.pcntl
        all.pdo_pgsql
        all.pgsql
        all.sockets
        all.sodium
        all.zip
      ]);
    extraConfig = ''
      apc.enable_cli = 1
      memory_limit = -1
    '';
  };
  nodejs = pkgs.nodejs_22;
in pkgs.mkShellNoCC {
  name = "darkwood-build";
  packages = [
    php
    php.packages.composer
    nodejs
  ];

  COMPOSER_MEMORY_LIMIT = "-1";
}
