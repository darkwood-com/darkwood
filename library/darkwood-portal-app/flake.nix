{
  description = "Darkwood Portal App development";

  inputs = {
    nixpkgs.url = "github:NixOS/nixpkgs/5845f98838c97f955775009bea141c8e442b692c";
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
