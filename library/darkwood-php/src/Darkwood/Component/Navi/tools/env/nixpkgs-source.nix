# Read Navi's top-level nixpkgs input without importing the project into the store.
lockFile:
let
  lock = builtins.fromJSON (builtins.readFile lockFile);
  input = lock.nodes.${lock.nodes.${lock.root}.inputs.nixpkgs}.locked;
in builtins.fetchTree { inherit (input) type owner repo rev narHash; }
