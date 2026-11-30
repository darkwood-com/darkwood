# Tools for tools/: Python with Pillow (pixel comparisons) and Capstone (m68k disassembly checks),
# as Hellcats' shell.nix, Unicorn (68040 emulation of original routines, tools/emu/), plus unar for the StuffIt / zip / BinHex originals (tools/ingest.py).
# Real-ESRGAN (ncnn, Vulkan through MoltenVK; its models come with the package) upscales the
# game's graphics locally for the Enhanced edition (tools/enhanced/), never through a service.
# Ghidra and Godot are the installed applications (/Applications/Ghidra, /Applications/Godot.app).
{ pkgs ? import <nixpkgs> { } }:
pkgs.mkShell {
  packages = [ (pkgs.python3.withPackages (p: [ p.pillow p.capstone p.unicorn ])) pkgs.unar
    pkgs.realesrgan-ncnn-vulkan ];
}
