# Program API

The customer firewall handles /api/v2/programs and its item URLs so that Sylius checks the JWT audience and principal type. No admin token or query key is required or accepted as a customer credential. A Doctrine query extension selects public programs and the current customer's own programs before pagination. Unknown and inaccessible private program IDs both return 404. V1 user listings apply the same restriction to results and totals.

POST assigns ownership from the authenticated shop principal and generates the UID before API Platform validation. PUT and DELETE require ownership. An authenticated user cannot transfer ownership by providing a nested user. Allowed writes are name, slug, description, public and data. Avoid sending relationships, audit fields or client-supplied identifiers. Existing external consumers depending on those fields need review before rollout. Public programs expose their workflow data as in the public flows endpoint.

With a test JWT key pair and synthetic environment variables configured, run
~~~sh
APP_ENV=test DATABASE_URL='sqlite:///:memory:' php -d memory_limit=1G tools/check-programs.php
~~~
The command requires the isolated test container and creates its own in-memory fixtures. For the OpenAPI export, initialize the disposable test database schema first. Sylius reads its locale table when generating documentation. The Sylius documentation modifier clears three invalid plugin path labels while retaining the operations.
