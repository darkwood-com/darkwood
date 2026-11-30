# Original media (ignored by the public repository)

The authorized archives are versioned in the private `fury-of-the-furies-core` card.
They are no longer duplicated here by default. Restore the complete private workspace
before running ingestion; launching Godot only needs `python3 tools/run.py`.

Put the original archives here exactly as downloaded, without renaming or unpacking them:

| File | Size | SHA-1 published by the source |
|---|---|---|
| `furyofthefurries.zip` | 16.24 MiB (as listed) | `d9ae29327832e133a499719ced9cbae24895e937` |
| `FuryoftheFurries_demo.sit` | 1.13 MiB (as listed) | `3b163f6878b3c8e3efeb69219d00ef56b2305962` |

Both come from <https://www.macintoshrepository.org/4057-fury-of-the-furies>
(docs/research/SOURCES.md). Then, from the project root:

```sh
nix-shell --run 'python3 tools/ingest.py'
```

These files are never modified, and never committed to the public repository (docs/research/RIGHTS.md).
