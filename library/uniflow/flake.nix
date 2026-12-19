{
  description = "Uniflow reproducible build environment";

  inputs.nixpkgs.url = "github:NixOS/nixpkgs/5ecfc77cd7d42f1165253dc5aefb149f096a2584";

  outputs = { nixpkgs, ... }:
    let
      systems = [ "x86_64-linux" "aarch64-linux" "x86_64-darwin" "aarch64-darwin" ];
      forAllSystems = nixpkgs.lib.genAttrs systems;
    in {
      devShells = forAllSystems (system: {
        default = import ./shell.nix { pkgs = import nixpkgs { inherit system; }; };
      });

      formatter = forAllSystems (system:
        (import nixpkgs { inherit system; }).nixfmt-rfc-style);
    };
}
