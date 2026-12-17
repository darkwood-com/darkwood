# Public reading contract

The server resource PublicReading exposes four GET operations under /api/public. They return application/json. The locale query accepts en, fr or de, defaulting to en. No fallback translation is returned.

| Path | Parameters | Result |
|---|---|---|
| /articles | offset, limit (default 6, max 24), type, tag | Published readings ordered by creation time and id |
| /articles | ids (up to 24 positive decimal ids separated by commas) | Authoritative subset still public in this language, independent of pagination |
| /articles/{id} | Positive article id | One reading or 404 |
| /products | category | Public catalogue |
| /products/{id} | Public product name key | One product or 404 |

The provider selects only active translations of non-premium articles whose creation time is no later than UTC now. It does not expose entity graphs, premium fields, comments, accounts or generation metadata. Referenced blog articles are checked in a batch. Product definitions come from PublicProductCatalog. Text must be intended for publication by its author. A projection cannot detect all personal information typed into a public document.

## Dependencies

tools/nativella/resources imports a fixed selection of assets and PHP client classes from the current revision of DarkwoodBundle and the official Portal artwork. The bundle requires PHP 8.6 as a whole. Only its standalone ApiClient and PublicReadingClient are assembled for this PHP 8.5 target. Changes to these files must be tested on both runtimes. Rerun bin/setup after changing shared resources. The app owns the layout, local navigation and translated controls. It renders a limited Markdown subset, cached illustrations and links to public blog-article embeds. Unsupported embeds do not execute. There is no arbitrary embedded browser or native command bridge exposed to editorial content.

## Offline behaviour

A local POST refreshes the selected language. Only anonymous remote GETs are used. Open the home page to refresh an edition older than 15 minutes. A missing page or article triggers a fetch. No background job runs when the app is closed. A failed data request keeps the last snapshot. Every successful refresh revalidates the other downloaded ids for that locale. A missing id disappears from the edition. An offline device cannot know about remote withdrawals.

SQLite stores up to 24 articles and 6 MiB of serialized data per language. Images are served locally by hash. They are restricted to the Blog article media origin and raster formats. The cache keeps up to 24 MiB of image payloads. A missing image may be retried on a later refresh. Six stories load initially. A favorite stores the id, without pinning a full copy. Clearing the cache preserves ids and preferences. There is no cross-device synchronization.

## Targets

Development uses loopback. A staging build requires TARGET=staging and STAGING_ORIGIN set to an explicit HTTPS origin. TARGET=production selects the public API origin. Both switches are for controlled integration after server availability has been verified. No production service is installed by this repository. SQLite stores are isolated by target and origin. The original development file remains available to development builds. The current identifier is for development only.

The packager copies an explicit file set to an empty staging directory, installs the production lock, checks for unexpected files and compares the full extracted file manifest against the staged files. This is a reproducibility check, not a guarantee of confidentiality. Treat all packaged PHP as readable. Audit public text, dependencies, transport trust, permissions, target identifiers and signing separately before release.

Identity is intentionally deferred. A public OAuth client will require an external browser, a verified callback, PKCE and protected storage on every supported device. No account data belongs in the anonymous cache.

## TLS in native builds

The embedded PHP runtime can point to the template builder's certificate directory. Native requests explicitly use the public Mozilla roots distributed by composer/ca-bundle. Keep this dependency current and rebuild native clients for trust-store updates. The packaging audit accepts only the expected public CA file with the same digest as the locked installation. Hostname and peer verification remain enabled.
