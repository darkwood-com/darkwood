---
title: Seek in Blocks
weight: 72
description: Read positions in variable-length blocks with a cumulative index.
---

# Seek in Blocks

Three short synthetic blocks occupy logical offsets 0 through 9. The first stage records exclusive end offsets. Binary search in the second stage locates the first end greater than each requested zero-based offset. The previous end gives the start of the selected block.

Run from the Flow package root:

```shell
php examples/seek-in-blocks.php
```

```text
0: block 0, local offset 0 → A
3: block 1, local offset 0 → D
7: block 1, local offset 4 → H
8: block 2, local offset 0 → I
9: block 2, local offset 1 → J
```

The example uses ASCII marks and a byte-based index. With Unicode, choose an offset unit and use it consistently when indexing and reading.

[Open the PHP source](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/seek-in-blocks.php). Original example for Darkwood Code Calendar 2026 edition 08.
