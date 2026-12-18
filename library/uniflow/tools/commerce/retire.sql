-- Run only after the external backup, Portal reconciliation and Uniflow smoke tests.
-- The operator must stop writers first. Missing objects or dependencies abort the transaction.
BEGIN;
SET LOCAL lock_timeout = '4s';
LOCK TABLE public.uniflow_user, public.uniflow_program, public.uniflow_folder IN SHARE MODE;
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM commerce_archive.sylius_order)
        OR EXISTS (SELECT 1 FROM commerce_archive.sylius_payment)
        OR EXISTS (
            SELECT 1 FROM commerce_archive.sylius_shop_user s
            FULL JOIN public.uniflow_user u USING (id)
            WHERE s.id IS NULL OR u.id IS NULL
                OR (s.darkwood_uid, s.roles::jsonb, s.enabled, s.username, s.password)
                    IS DISTINCT FROM (u.darkwood_uid, u.roles::jsonb, u.enabled, u.username, u.password)
        )
        OR EXISTS (SELECT 1 FROM public.uniflow_program p LEFT JOIN public.uniflow_user u ON u.id=p.user_id WHERE u.id IS NULL)
        OR EXISTS (SELECT 1 FROM public.uniflow_folder f LEFT JOIN public.uniflow_user u ON u.id=f.user_id WHERE f.user_id IS NOT NULL AND u.id IS NULL)
    THEN
        RAISE EXCEPTION 'Reconcile identities, owners and transactions before retirement';
    END IF;
END $$;
DROP TABLE
    commerce_archive.sylius_address,
    commerce_archive.sylius_address_log_entries,
    commerce_archive.sylius_adjustment,
    commerce_archive.sylius_admin_user,
    commerce_archive.sylius_avatar_image,
    commerce_archive.sylius_catalog_promotion,
    commerce_archive.sylius_catalog_promotion_action,
    commerce_archive.sylius_catalog_promotion_channels,
    commerce_archive.sylius_catalog_promotion_scope,
    commerce_archive.sylius_catalog_promotion_translation,
    commerce_archive.sylius_channel,
    commerce_archive.sylius_channel_countries,
    commerce_archive.sylius_channel_currencies,
    commerce_archive.sylius_channel_locales,
    commerce_archive.sylius_channel_price_history_config,
    commerce_archive.sylius_channel_price_history_config_excluded_taxons,
    commerce_archive.sylius_channel_pricing,
    commerce_archive.sylius_channel_pricing_catalog_promotions,
    commerce_archive.sylius_channel_pricing_log_entry,
    commerce_archive.sylius_country,
    commerce_archive.sylius_currency,
    commerce_archive.sylius_customer,
    commerce_archive.sylius_customer_group,
    commerce_archive.sylius_exchange_rate,
    commerce_archive.sylius_gateway_config,
    commerce_archive.sylius_locale,
    commerce_archive.sylius_migrations,
    commerce_archive.sylius_order,
    commerce_archive.sylius_order_item,
    commerce_archive.sylius_order_item_unit,
    commerce_archive.sylius_order_sequence,
    commerce_archive.sylius_payment,
    commerce_archive.sylius_payment_method,
    commerce_archive.sylius_payment_method_channels,
    commerce_archive.sylius_payment_method_translation,
    commerce_archive.sylius_payment_request,
    commerce_archive.sylius_payment_security_token,
    commerce_archive.sylius_paypal_plugin_pay_pal_credentials,
    commerce_archive.sylius_paypal_plugin_shipment_tracking,
    commerce_archive.sylius_product,
    commerce_archive.sylius_product_association,
    commerce_archive.sylius_product_association_product,
    commerce_archive.sylius_product_association_type,
    commerce_archive.sylius_product_association_type_translation,
    commerce_archive.sylius_product_attribute,
    commerce_archive.sylius_product_attribute_translation,
    commerce_archive.sylius_product_attribute_value,
    commerce_archive.sylius_product_channels,
    commerce_archive.sylius_product_image,
    commerce_archive.sylius_product_image_product_variants,
    commerce_archive.sylius_product_option,
    commerce_archive.sylius_product_option_translation,
    commerce_archive.sylius_product_option_value,
    commerce_archive.sylius_product_option_value_translation,
    commerce_archive.sylius_product_options,
    commerce_archive.sylius_product_review,
    commerce_archive.sylius_product_taxon,
    commerce_archive.sylius_product_translation,
    commerce_archive.sylius_product_variant,
    commerce_archive.sylius_product_variant_option_value,
    commerce_archive.sylius_product_variant_translation,
    commerce_archive.sylius_promotion,
    commerce_archive.sylius_promotion_action,
    commerce_archive.sylius_promotion_channels,
    commerce_archive.sylius_promotion_coupon,
    commerce_archive.sylius_promotion_order,
    commerce_archive.sylius_promotion_rule,
    commerce_archive.sylius_promotion_translation,
    commerce_archive.sylius_province,
    commerce_archive.sylius_shipment,
    commerce_archive.sylius_shipping_category,
    commerce_archive.sylius_shipping_method,
    commerce_archive.sylius_shipping_method_channels,
    commerce_archive.sylius_shipping_method_rule,
    commerce_archive.sylius_shipping_method_translation,
    commerce_archive.sylius_shop_billing_data,
    commerce_archive.sylius_shop_user,
    commerce_archive.sylius_tax_category,
    commerce_archive.sylius_tax_rate,
    commerce_archive.sylius_taxon,
    commerce_archive.sylius_taxon_image,
    commerce_archive.sylius_taxon_translation,
    commerce_archive.sylius_user_oauth,
    commerce_archive.sylius_zone,
    commerce_archive.sylius_zone_member RESTRICT;
DROP SEQUENCE commerce_archive.sylius_paypal_plugin_shipment_tracking_id_seq RESTRICT;
DROP SCHEMA commerce_archive RESTRICT;
COMMIT;
