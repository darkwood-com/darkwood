-- Run read-only after conversion, on an authorized isolated copy.
SELECT p.code AS product, v.code AS variant, cp.channel_code AS channel,
       cur.code AS currency, cp.price
FROM commerce_archive.sylius_channel_pricing cp
LEFT JOIN commerce_archive.sylius_product_variant v ON v.id = cp.product_variant_id
LEFT JOIN commerce_archive.sylius_product p ON p.id = v.product_id
LEFT JOIN commerce_archive.sylius_channel ch ON ch.code = cp.channel_code
LEFT JOIN commerce_archive.sylius_currency cur ON cur.id = ch.base_currency_id
ORDER BY v.code, cp.channel_code;
