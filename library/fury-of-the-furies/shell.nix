# PHP GD for resource pixel comparisons, Unicorn for the Macintosh emulator, and unar for
# the StuffIt, zip and BinHex originals (tools/ingest.php).
# Real-ESRGAN (ncnn, Vulkan through MoltenVK; its models come with the package) upscales the
# game's graphics locally for the Enhanced edition (tools/enhanced/), never through a service.
# ImageMagick downsizes and maps those outputs back to the original level palette.
# Ghidra and Godot are the installed applications (/Applications/Ghidra, /Applications/Godot.app).
{ pkgs ? import <nixpkgs> { } }:
pkgs.mkShell {
  UNICORN_LIBRARY = "${pkgs.unicorn}/lib/libunicorn${pkgs.stdenv.hostPlatform.extensions.sharedLibrary}";
  packages = [ (pkgs.php.withExtensions ({ enabled, all }: pkgs.lib.unique (enabled ++ [ all.ffi all.gd ])))
    pkgs.unar
    pkgs.imagemagick pkgs.realesrgan-ncnn-vulkan ];
}
