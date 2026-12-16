# Portal API contracts

Use explicit operations on the configured API host. Keep JSON and JSON-LD clients working. Keep browser session actions, OAuth callbacks and MCP handlers separate. Check collection visibility before pagination and restrict writable properties independently of the response.

- GET /api/hello_skills is anonymous. The optional category filter operates on the provider result.
- GET /api/articles requires a user. Page size is 30. The optional type filter matches the article type exactly. Previously ignored type values may now return 422.
- POST /api/article_reactions accepts an article IRI or decimal string and an emoji key, e.g. {"article":"1","emoji":"heart"}. Identity comes from authentication. Repeating the same add keeps it active. The response includes counts, userReactions and active. The browser toggle has different semantics.
- GET /api/newsletter-subscribers is an administrative export. Never cache or publish its contents.

## Local verification

Use a disposable test environment with the locked dependencies, synthetic hosts, test JWT keys and in-memory SQLite. Run the following in the card root.

~~~sh
APP_ENV=test vendor/bin/phpunit tests/ApiContractTest.php
APP_ENV=test php bin/console api:openapi:export --output=contract.json
~~~

Compare operations, input schemas, errors and security with the previous approved export. Check permissions with actual HTTP requests. Review the audience before sharing any export. Repeat concurrency and database-specific checks against an isolated PostgreSQL instance before rollout.
