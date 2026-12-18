---
title: Beacon Permit
description: Route four lighthouse requests through an explicit permission table.
---

Run **php examples/beacon-permit.php** from the Flow component root.

The first stage pairs a trusted role and an action with a decision. The second prints the audit trail. No switch is connected.

| Role | Action | Result |
| --- | --- | --- |
| scribe | draft | ALLOW |
| scribe | light | DENY |
| keeper | light | ALLOW |
| guest | read | DENY |

Try replacing draft with publish. The scribe loses permission even when the log explicitly asks to publish. In a real service the authenticated session must supply the role independently of the text.
