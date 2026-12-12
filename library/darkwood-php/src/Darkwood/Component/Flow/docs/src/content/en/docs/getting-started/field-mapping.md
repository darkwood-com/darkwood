---
title: "Field mapping"
description: "Read a known source field and distinguish a null value from an absent key."
---

Run `php examples/field-mapping.php` from the Flow package after installing dependencies.

The flow reads `raw_label` and emits `label` when the key is present. A present null value retains its meaning. Input that uses a different key is marked as missing. Defining each direction explicitly allows input and output contracts to evolve independently.

```json
{"state":"mapped","label":"Rose"}
{"state":"null","label":null}
{"state":"missing"}
```
