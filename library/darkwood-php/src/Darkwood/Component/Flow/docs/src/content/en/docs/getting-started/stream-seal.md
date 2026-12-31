---
title: Stream Seal
description: Detect missing packets and unclosed streams before publishing.
---

Run `php examples/stream-seal.php` in the Flow component. The first stage checks an ordered batch. The second prints its status.

| Events | Status | Decision |
| --- | --- | --- |
| 1 2 3 | pending | Keep a draft |
| 1 2 3 end | complete | Release |
| 1 3 end | invalid | Investigate the missing second packet |
| 1 end 2 | invalid | Investigate data after closure |

This example uses one-based sequence numbers and an explicit end event. A complete sequence says nothing about the factual accuracy of its contents. A real receiver also needs a timeout and a stable stream identifier.
