---
title: Gate Echoes
description: Separate replayed runs from repeated notices in a PHP pipeline.
---

One dispatcher sends five events to one board. Run the example from the Flow component root.

```sh
php examples/gate-echoes.php
```

```text
A at 0, C at 10, D at 20
```

The first stage keeps the first occurrence of every run ID. The second remembers when a normalized message last appeared. B was processed at minute 6 and kept off the board. When it returns at minute 20, its ID is already known. D can therefore use that slot. Try giving B a new ID at minute 20 and see which run wins.

[Read the PHP example](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/gate-echoes.php) or [try the two-channel version](https://github.com/darkwood-com/darkwood/tree/main/library/content-adventofcode/2026/darkwood/day16).
