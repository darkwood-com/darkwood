---
title: "Darkwood Daily Labs"
description: "Sixteen executable Flow examples accompanying the Darkwood Daily editorial series."
weight: 111
---

Each lab runs a small synthetic example and checks the result.
From the Flow component root, run all the labs or pass one lab name:

```sh
php examples/daily-editorial-labs.php
php examples/daily-editorial-labs.php repeated-hour
```

[Open the PHP source](https://github.com/darkwood-com/darkwood/blob/main/library/darkwood-php/src/Darkwood/Component/Flow/examples/daily-editorial-labs.php).

## Recovery step

`recovery-step` finds the first confirmation of recovery after two consecutive
measurements within two units of the reference. Confirmation lands at index 3
(zero-based). An isolated near-reference measurement would leave the decision open.

## Artist split

`artist-split` holds out both tracks by artist A for the test set. Only B's
track enters training. Grouping by artist avoids evaluating on a performer
whose other tracks already appeared in training.

## Checkpoint branches

`checkpoint-branches` forks a stock of six into independent dispatch and
receipt scenarios. Their stocks become four and nine. The shared input remains six.

## Sequence exchange

`sequence-exchange` sends the first value of each segment to destination 0
and the second to destination 1. The input segments `[1,2]` and `[3,4]`
become `[1,3]` and `[2,4]`. This models redistribution without computing attention.

## Close a route

`close-a-route` follows successor links from the depot. A route needs to close
at the depot and visit every declared stop. Two closed subroutes fail and
a single closed tour passes.

## Scoped notifications

`scoped-notifications` routes three events by stream identifier. The A inbox
receives `[3,5]` and B receives `[8]`. These are routing results from synthetic
events and carry no performance claim about HTTP-client implementations.

## Workspace isolation

`workspace-isolation` keeps two jobs' identically named outputs in separate
relative directories. A runner can dispose of the lint workspace while
retaining the unit test artifact.

## Frame window

`frame-window` forms two-sample frames only from the first four valid samples.
The complete frames peak at 0.4 and 0.9. The fifth sample lies beyond the
declared measurement window.

## Repeated hour

`repeated-hour` converts two Los Angeles wall-clock readings with explicit
offsets. The UTC instants are 08:38 and 09:38, 3,600 seconds apart.

## Alert deadline

`alert-deadline` compares the first reading at or above 10 with confirmation
after three consecutive readings. They occur at zero-based indices 1 and 5.

## Battery margin

`battery-margin` compares paired errors per cell. Both methods have a mean
error of five units. The paired differences `[-1,1,1,-1]` show that their
results differ in both directions despite identical averages.

## Canopy heat

`canopy-heat` steps through a synthetic exposure sequence with fixed increments
of +3 and −2. The sequence produces `[23,26,24,27,25]`. These values illustrate
accumulation and do not estimate temperatures in a forest.

## Short write

`short-write` sends `ABCDEF` through accepted byte counts of 2, 0, 3 and 1.
The unsent suffix is `CDEF`, `CDEF`, `F`, then empty. The output preserves
all six bytes in order.

## Reservoir offset

`reservoir-offset` calculates paired level differences. Three pairs differ
by 0.4 units and the final one by 1.2. The median baseline is 0.4, and the final
pair is flagged when its deviation exceeds 0.3.

## Roster check

`roster-check` detects duplicate class identifiers and mismatched enrollment
totals separately. The repeated A row balances but fails uniqueness.
The C row fails the total check.

## Snow water

`snow-water` converts depth in centimetres and density in kilograms per
cubic metre to millimetres of equivalent water. At 40 cm, inputs of 150 and
350 kg/m³ yield 60 and 140 mm. Missing density leaves the result unknown.
