---
title: Spill Path
description: Measure the distance from a changed layer to its dependants.
---

Run **php examples/spill-path.php** in the Flow component. Each input names a changed layer. The first stage follows arrows from ingredients to consumers and records the shortest distance in edges. The second prints each affected layer once.

| Change | One hop | Two hops |
| --- | --- | --- |
| pine | shore, reflection | card |
| sky | shore | card |

A sky edit leaves the water texture intact in this model because the reflection uses only the trees. Extend the example by adding reflection to the sky list and compare the two runs. A hop count helps explain impact. A build still has to wait for every required input.
