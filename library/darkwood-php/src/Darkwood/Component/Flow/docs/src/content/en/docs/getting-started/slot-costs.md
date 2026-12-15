---
title: Slot Costs
description: Compare the full cost of two possible schedules in PHP.
---

Two fictional jobs share one morning and one evening slot. A costs 1 credit in the morning or 3 in the evening. B costs 2 or 9. Both orders are allowed.

Run from the Flow component root.

```sh
php examples/slot-costs.php
```

```text
BA: 5 credits
AB: 10 credits
```

The first stage prices each complete schedule. The next sorts the totals. The last prints the ranking. Change the evening price of B to 4 to make both schedules cost 5. At 3, AB wins.

[Read the PHP example](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/slot-costs.php) or [try the full 24-edition challenge](https://github.com/darkwood-com/darkwood/tree/main/library/content-adventofcode/2026/darkwood/day15).
