{
  description = "Darkwood Portal App development";

  inputs = {
    nixpkgs.url = "github:NixOS/nixpkgs/5ecfc77cd7d42f1165253dc5aefb149f096a2584";
  };

  outputs = { nixpkgs, ... }:
    let
      systems = [
        "aarch64-darwin"
        "aarch64-linux"
        "x86_64-darwin"
        "x86_64-linux"
      ];
      forAllSystems = nixpkgs.lib.genAttrs systems;
    in
    {
      devShells = forAllSystems (system: {
        default = import ./shell.nix { pkgs = import nixpkgs { inherit system; }; };
        quality = import ./shell.nix { pkgs = import nixpkgs { inherit system; }; withQualityTools = true; };
      });

      formatter = forAllSystems (system: nixpkgs.legacyPackages.${system}.nixfmt-rfc-style);
    };
}
