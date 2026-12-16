---
title: Frame Proof
description: Detect a stale photo export even when its filename stays the same.
---

A photographer removes a streetlight from a photograph. The thumbnail still has its original number. Can the old export be used?

Run **php examples/frame-proof.php** from the Flow component. The first stage fingerprints a revision and a width. The second compares that fingerprint with the one recorded after checking the last export.

    041 keep
    042 render separately
    043 inspect

Change the width of 041 to 400. It now needs a separate render even though the revision matches. A missing record on 043 calls for inspection. No files are overwritten.

In production, use an immutable revision of each input and include all rendering settings. Decode and check the actual output before accepting a matching record.
