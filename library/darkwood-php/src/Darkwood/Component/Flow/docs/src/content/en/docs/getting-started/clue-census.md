---
title: Clue Census
description: Find the clue pairs that turn a seven-star puzzle into a unique challenge.
---

[Play the seven-star puzzle](https://flow.darkwood.com/seven-stars.html). Place one star per row, column and colored district. Stars cannot touch diagonally. Use Indice for a hint and Annuler to undo a move.

Run `php examples/clue-census.php` in the Flow component. The first stage extends legal placements one row at a time. Each plan keeps columns in insertion order, so its last key is the column just above the next row.

The second stage records the 21 unordered pairs in each complete layout. The third groups pairs by their number of completions. A pair that occurs just once gives a puzzle with a unique solution. Pairs with no solution never enter the histogram.

Of 586 feasible pairs, 51 work as unique clues. To check the accounting, multiply each frequency by its number of pairs and sum the products. You should get 155 × 21 = 3,255.

[Read the PHP pipeline](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/clue-census.php) · [Challenge](https://github.com/darkwood-com/darkwood/tree/main/library/content-adventofcode/2026/darkwood/day21)
