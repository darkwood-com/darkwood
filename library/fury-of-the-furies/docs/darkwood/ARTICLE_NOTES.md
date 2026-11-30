# Notes for the Darkwood article

Material gathered as the work goes, for an article in the continuity of Hellcats'.

## Story so far

- **The game.** Atreid Concept's 1993 puzzle-platformer, four Tinies with four powers, eight
  worlds; Amiga first, then CD32, DOS, Mac; later reskinned by Namco as Pac-In-Time
  (research/EDITIONS.md, research/PAC_IN_TIME.md).
- **Why the Mac edition.** A FAT application: its 68k half is the same kind of code as Hellcats',
  so the whole chain carries over; its PowerPC half is the same game compiled twice, a second
  witness for every function.
- **Reusing a pipeline instead of rewriting it.** Every Fury tool was first run on Hellcats'
  media and compared with what that project established: byte-identical resources, pixel-exact
  pictures, a Ghidra export that finds every function Hellcats had plus 68 it had to write by
  hand. A reconstruction pipeline is itself something to verify.
- **A by-product.** The pipeline unpacked Hellcats' 2014 StuffIt archive, which that project had
  left compressed: its application is a "Hellcats version 1.0.4", © 1999 Henrik Sætra.
- **Rights.** The game is not free; the repository holds the method, the tools and the evidence
  (hashes, documents), not the game.

## Captures to take

- The first original PICT on screen in each edition (M1).
- The first level's tile map drawn by the Original edition next to Basilisk II (M3).
- Side-by-side Original / Native / Enhanced of the same moment.
