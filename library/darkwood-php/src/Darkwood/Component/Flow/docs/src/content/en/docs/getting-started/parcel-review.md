---
title: Parcel Review
description: Route a changed delivery label back to the reviewer.
---

Run **php examples/parcel-review.php** in Flow. The first stage compares two flat records with strict value types. The second prints **Review venue** because the approved North label has become South.

Try removing copies from the outgoing record. Both venue and copies now require review. Reorder the original keys without editing their values to get **Unchanged**.

This exercise finds differences in trusted snapshots. It does not authenticate the reviewer or authorize a shipment.
