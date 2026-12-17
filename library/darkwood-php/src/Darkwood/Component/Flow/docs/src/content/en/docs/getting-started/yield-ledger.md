---
title: Yield Ledger
description: Keep the cost of rejected batches when comparing two ticket desks.
---

Run **php examples/yield-ledger.php** from the component root. Each row supplies a desk, a cost in cents and a count of accepted tickets in a teaching example.

Desk A spends 300 cents twice. Only the second batch yields five valid tickets. Desk B spends 800 cents for ten. Desk C never produces a usable ticket.

    A 120.00 cents
    B 80.00 cents
    C undefined

The first stage sums both columns per desk, even for empty batches. The second divides once per desk. Try dropping the first row. The apparent cost at A halves because the failed attempt disappeared.
