{
  description = "Darkwood static publication — Node.js 22";
  inputs.nixpkgs.url = "github:NixOS/nixpkgs/5ecfc77cd7d42f1165253dc5aefb149f096a2584";
  outputs = { nixpkgs, ... }:
    let
      systems = [ "aarch64-darwin" "aarch64-linux" "x86_64-darwin" "x86_64-linux" ];
    in {
      devShells = nixpkgs.lib.genAttrs systems (system:
        let pkgs = import nixpkgs { inherit system; }; in {
          default = pkgs.mkShellNoCC { packages = [ pkgs.nodejs_22 ]; };
        });
    };
}
