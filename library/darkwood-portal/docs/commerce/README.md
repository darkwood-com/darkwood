# Internal catalog staging

Only the product, order, promotion and payment components are installed. No store routes, listeners, gateway, invoice or balance are activated. The model stores channel-specific offers in minor units. A disabled product, order and unbound payment are assembled in memory only. Do not treat this quote as an invoice.

After the Uniflow migration use catalog.sql against a read-only isolated restore. Pass associative rows to App\Commerce\ImportCatalog::import in a trusted offline process. A replay is a no-op. Resolve changed prices and missing values manually before retrying. Never infer availability or recurring mandates. Check counts per channel and reconcile translations, discounts, media and legal retention separately before any cutover.
