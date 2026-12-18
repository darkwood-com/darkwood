<?php

declare(strict_types=1);

namespace UniflowMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218110000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->abortIf('public' !== $this->connection->fetchOne('SELECT current_schema()'), 'Expected PostgreSQL public schema.');
        $legacy = $schema->hasTable('sylius_shop_user');
        $this->abortIf(!$legacy && $schema->hasTable('uniflow_program'), 'Incomplete or already converted database.');
        if (!$legacy) {
            $this->addSql('CREATE SEQUENCE uniflow_tag_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
            $this->addSql('CREATE SEQUENCE uniflow_user_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
            $this->addSql('CREATE SEQUENCE uniflow_user_oauth_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
            $this->addSql('CREATE SEQUENCE uniflow_config_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
            $this->addSql('CREATE SEQUENCE uniflow_contact_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
            $this->addSql('CREATE SEQUENCE uniflow_folder_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
            $this->addSql('CREATE SEQUENCE uniflow_program_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
            $this->addSql('CREATE SEQUENCE uniflow_client_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
            $this->addSql('CREATE TABLE uniflow_tag (id INT NOT NULL, name VARCHAR(255) NOT NULL, created TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, uid VARCHAR(36) NOT NULL, PRIMARY KEY (id))');
            $this->addSql('CREATE UNIQUE INDEX UNIQ_5C7833F9539B0606 ON uniflow_tag (uid)');
            $this->addSql('CREATE INDEX index_search_tags ON uniflow_tag (name)');
            $this->addSql('CREATE TABLE uniflow_user (id INT NOT NULL, roles JSONB NOT NULL, username VARCHAR(255) DEFAULT NULL, username_canonical VARCHAR(255) DEFAULT NULL, enabled BOOLEAN NOT NULL, password VARCHAR(255) DEFAULT NULL, last_login TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, password_reset_token VARCHAR(255) DEFAULT NULL, password_requested_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, email_verification_token VARCHAR(255) DEFAULT NULL, verified_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, email VARCHAR(255) DEFAULT NULL, email_canonical VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, first_name VARCHAR(255) DEFAULT NULL, last_name VARCHAR(255) DEFAULT NULL, apiKey VARCHAR(255) DEFAULT NULL, darkwood_uid VARCHAR(36) DEFAULT NULL, uid VARCHAR(36) NOT NULL, PRIMARY KEY (id))');
            $this->addSql('CREATE UNIQUE INDEX UNIQ_3D1CBFEF92FC23A8 ON uniflow_user (username_canonical)');
            $this->addSql('CREATE UNIQUE INDEX UNIQ_3D1CBFEFA0D96FBF ON uniflow_user (email_canonical)');
            $this->addSql('CREATE UNIQUE INDEX UNIQ_3D1CBFEF539B0606 ON uniflow_user (uid)');
            $this->addSql('CREATE UNIQUE INDEX uniq_shop_user_darkwood_uid ON uniflow_user (darkwood_uid)');
            $this->addSql('CREATE TABLE uniflow_user_oauth (id INT NOT NULL, provider VARCHAR(255) NOT NULL, identifier VARCHAR(255) NOT NULL, user_id INT DEFAULT NULL, PRIMARY KEY (id))');
            $this->addSql('CREATE INDEX IDX_CD1B3C2EA76ED395 ON uniflow_user_oauth (user_id)');
            $this->addSql('CREATE UNIQUE INDEX oauth_provider_identifier ON uniflow_user_oauth (provider, identifier)');
            $this->addSql('CREATE TABLE uniflow_config (id INT NOT NULL, created TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, uid VARCHAR(36) NOT NULL, PRIMARY KEY (id))');
            $this->addSql('CREATE UNIQUE INDEX UNIQ_18B95D60539B0606 ON uniflow_config (uid)');
            $this->addSql('CREATE TABLE uniflow_contact (id INT NOT NULL, email VARCHAR(255) NOT NULL, message TEXT NOT NULL, created TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, uid VARCHAR(36) NOT NULL, PRIMARY KEY (id))');
            $this->addSql('CREATE UNIQUE INDEX UNIQ_58AF8905539B0606 ON uniflow_contact (uid)');
            $this->addSql('CREATE TABLE uniflow_folder (id INT NOT NULL, name VARCHAR(255) NOT NULL, slug VARCHAR(255) NOT NULL, created TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, uid VARCHAR(36) NOT NULL, user_id INT DEFAULT NULL, parent_id INT DEFAULT NULL, PRIMARY KEY (id))');
            $this->addSql('CREATE UNIQUE INDEX UNIQ_20917BD1989D9B62 ON uniflow_folder (slug)');
            $this->addSql('CREATE UNIQUE INDEX UNIQ_20917BD1539B0606 ON uniflow_folder (uid)');
            $this->addSql('CREATE INDEX IDX_20917BD1A76ED395 ON uniflow_folder (user_id)');
            $this->addSql('CREATE INDEX IDX_20917BD1727ACA70 ON uniflow_folder (parent_id)');
            $this->addSql('CREATE INDEX idx_uniflow_folder_search ON uniflow_folder (slug, name)');
            $this->addSql('CREATE TABLE uniflow_program (id INT NOT NULL, name VARCHAR(255) NOT NULL, slug VARCHAR(255) NOT NULL, description TEXT DEFAULT NULL, is_public BOOLEAN NOT NULL, data JSON DEFAULT NULL, created TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, uid VARCHAR(36) NOT NULL, user_id INT DEFAULT NULL, folder_id INT DEFAULT NULL, PRIMARY KEY (id))');
            $this->addSql('CREATE UNIQUE INDEX UNIQ_862018B9989D9B62 ON uniflow_program (slug)');
            $this->addSql('CREATE UNIQUE INDEX UNIQ_862018B9539B0606 ON uniflow_program (uid)');
            $this->addSql('CREATE INDEX IDX_862018B9A76ED395 ON uniflow_program (user_id)');
            $this->addSql('CREATE INDEX IDX_862018B9162CB942 ON uniflow_program (folder_id)');
            $this->addSql('CREATE INDEX idx_uniflow_program_search ON uniflow_program (slug, name)');
            $this->addSql('CREATE UNIQUE INDEX unique_slug ON uniflow_program (user_id, slug)');
            $this->addSql('CREATE TABLE uniflow_program_client (program_id INT NOT NULL, client_id INT NOT NULL, PRIMARY KEY (program_id, client_id))');
            $this->addSql('CREATE INDEX IDX_6DECAFB03EB8070A ON uniflow_program_client (program_id)');
            $this->addSql('CREATE INDEX IDX_6DECAFB019EB6921 ON uniflow_program_client (client_id)');
            $this->addSql('CREATE TABLE uniflow_program_tag (program_id INT NOT NULL, tag_id INT NOT NULL, PRIMARY KEY (program_id, tag_id))');
            $this->addSql('CREATE INDEX IDX_ADF25F163EB8070A ON uniflow_program_tag (program_id)');
            $this->addSql('CREATE INDEX IDX_ADF25F16BAD26311 ON uniflow_program_tag (tag_id)');
            $this->addSql('CREATE TABLE uniflow_client (id INT NOT NULL, name VARCHAR(255) NOT NULL, created TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, uid VARCHAR(36) NOT NULL, PRIMARY KEY (id))');
            $this->addSql('CREATE UNIQUE INDEX UNIQ_B777649539B0606 ON uniflow_client (uid)');
            $this->addSql('CREATE INDEX index_search_clients ON uniflow_client (name)');
            $this->addSql('ALTER TABLE uniflow_user_oauth ADD CONSTRAINT FK_CD1B3C2EA76ED395 FOREIGN KEY (user_id) REFERENCES uniflow_user (id)');
            $this->addSql('ALTER TABLE uniflow_folder ADD CONSTRAINT FK_20917BD1A76ED395 FOREIGN KEY (user_id) REFERENCES uniflow_user (id) ON DELETE CASCADE NOT DEFERRABLE');
            $this->addSql('ALTER TABLE uniflow_folder ADD CONSTRAINT FK_20917BD1727ACA70 FOREIGN KEY (parent_id) REFERENCES uniflow_folder (id) ON DELETE CASCADE NOT DEFERRABLE');
            $this->addSql('ALTER TABLE uniflow_program ADD CONSTRAINT FK_862018B9A76ED395 FOREIGN KEY (user_id) REFERENCES uniflow_user (id) ON DELETE CASCADE NOT DEFERRABLE');
            $this->addSql('ALTER TABLE uniflow_program ADD CONSTRAINT FK_862018B9162CB942 FOREIGN KEY (folder_id) REFERENCES uniflow_folder (id) ON DELETE CASCADE NOT DEFERRABLE');
            $this->addSql('ALTER TABLE uniflow_program_client ADD CONSTRAINT FK_6DECAFB03EB8070A FOREIGN KEY (program_id) REFERENCES uniflow_program (id) ON DELETE CASCADE');
            $this->addSql('ALTER TABLE uniflow_program_client ADD CONSTRAINT FK_6DECAFB019EB6921 FOREIGN KEY (client_id) REFERENCES uniflow_client (id) ON DELETE CASCADE');
            $this->addSql('ALTER TABLE uniflow_program_tag ADD CONSTRAINT FK_ADF25F163EB8070A FOREIGN KEY (program_id) REFERENCES uniflow_program (id) ON DELETE CASCADE');
            $this->addSql('ALTER TABLE uniflow_program_tag ADD CONSTRAINT FK_ADF25F16BAD26311 FOREIGN KEY (tag_id) REFERENCES uniflow_tag (id) ON DELETE CASCADE');

            return;
        }

        $this->addSql("SET LOCAL lock_timeout = '5s'");
        $this->addSql('LOCK TABLE sylius_customer, sylius_shop_user, sylius_user_oauth, uniflow_program, uniflow_folder IN ACCESS EXCLUSIVE MODE');
        $this->addSql('CREATE SCHEMA commerce_archive');
        $this->addSql('REVOKE ALL ON SCHEMA commerce_archive FROM PUBLIC');
        $this->addSql('ALTER SEQUENCE IF EXISTS public.sylius_paypal_plugin_shipment_tracking_id_seq SET SCHEMA commerce_archive');
        foreach ([
            'sylius_address',
            'sylius_address_log_entries',
            'sylius_adjustment',
            'sylius_admin_user',
            'sylius_avatar_image',
            'sylius_catalog_promotion',
            'sylius_catalog_promotion_action',
            'sylius_catalog_promotion_channels',
            'sylius_catalog_promotion_scope',
            'sylius_catalog_promotion_translation',
            'sylius_channel',
            'sylius_channel_countries',
            'sylius_channel_currencies',
            'sylius_channel_locales',
            'sylius_channel_price_history_config',
            'sylius_channel_price_history_config_excluded_taxons',
            'sylius_channel_pricing',
            'sylius_channel_pricing_catalog_promotions',
            'sylius_channel_pricing_log_entry',
            'sylius_country',
            'sylius_currency',
            'sylius_customer',
            'sylius_customer_group',
            'sylius_exchange_rate',
            'sylius_gateway_config',
            'sylius_locale',
            'sylius_migrations',
            'sylius_order',
            'sylius_order_item',
            'sylius_order_item_unit',
            'sylius_order_sequence',
            'sylius_payment',
            'sylius_payment_method',
            'sylius_payment_method_channels',
            'sylius_payment_method_translation',
            'sylius_payment_request',
            'sylius_payment_security_token',
            'sylius_paypal_plugin_pay_pal_credentials',
            'sylius_paypal_plugin_shipment_tracking',
            'sylius_product',
            'sylius_product_association',
            'sylius_product_association_product',
            'sylius_product_association_type',
            'sylius_product_association_type_translation',
            'sylius_product_attribute',
            'sylius_product_attribute_translation',
            'sylius_product_attribute_value',
            'sylius_product_channels',
            'sylius_product_image',
            'sylius_product_image_product_variants',
            'sylius_product_option',
            'sylius_product_option_translation',
            'sylius_product_option_value',
            'sylius_product_option_value_translation',
            'sylius_product_options',
            'sylius_product_review',
            'sylius_product_taxon',
            'sylius_product_translation',
            'sylius_product_variant',
            'sylius_product_variant_option_value',
            'sylius_product_variant_translation',
            'sylius_promotion',
            'sylius_promotion_action',
            'sylius_promotion_channels',
            'sylius_promotion_coupon',
            'sylius_promotion_order',
            'sylius_promotion_rule',
            'sylius_promotion_translation',
            'sylius_province',
            'sylius_shipment',
            'sylius_shipping_category',
            'sylius_shipping_method',
            'sylius_shipping_method_channels',
            'sylius_shipping_method_rule',
            'sylius_shipping_method_translation',
            'sylius_shop_billing_data',
            'sylius_shop_user',
            'sylius_tax_category',
            'sylius_tax_rate',
            'sylius_taxon',
            'sylius_taxon_image',
            'sylius_taxon_translation',
            'sylius_user_oauth',
            'sylius_zone',
            'sylius_zone_member',
        ] as $table) {
            $this->addSql('ALTER TABLE public.'.$table.' SET SCHEMA commerce_archive');
        }
        $this->addSql('CREATE SEQUENCE uniflow_user_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
        $this->addSql('CREATE SEQUENCE uniflow_user_oauth_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
        $this->addSql('CREATE TABLE uniflow_user (id INT NOT NULL, roles JSONB NOT NULL, username VARCHAR(255) DEFAULT NULL, username_canonical VARCHAR(255) DEFAULT NULL, enabled BOOLEAN NOT NULL, password VARCHAR(255) DEFAULT NULL, last_login TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, password_reset_token VARCHAR(255) DEFAULT NULL, password_requested_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, email_verification_token VARCHAR(255) DEFAULT NULL, verified_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, email VARCHAR(255) DEFAULT NULL, email_canonical VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, first_name VARCHAR(255) DEFAULT NULL, last_name VARCHAR(255) DEFAULT NULL, apiKey VARCHAR(255) DEFAULT NULL, darkwood_uid VARCHAR(36) DEFAULT NULL, uid VARCHAR(36) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_3D1CBFEF92FC23A8 ON uniflow_user (username_canonical)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_3D1CBFEFA0D96FBF ON uniflow_user (email_canonical)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_3D1CBFEF539B0606 ON uniflow_user (uid)');
        $this->addSql('CREATE UNIQUE INDEX uniq_shop_user_darkwood_uid ON uniflow_user (darkwood_uid)');
        $this->addSql('CREATE TABLE uniflow_user_oauth (id INT NOT NULL, provider VARCHAR(255) NOT NULL, identifier VARCHAR(255) NOT NULL, user_id INT DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_CD1B3C2EA76ED395 ON uniflow_user_oauth (user_id)');
        $this->addSql('CREATE UNIQUE INDEX oauth_provider_identifier ON uniflow_user_oauth (provider, identifier)');
        $this->addSql('ALTER TABLE uniflow_user_oauth ADD CONSTRAINT FK_CD1B3C2EA76ED395 FOREIGN KEY (user_id) REFERENCES uniflow_user (id)');

        $this->addSql(<<<'SQL'
            INSERT INTO uniflow_user (id, roles, username, username_canonical, enabled, password, last_login, password_reset_token,
              password_requested_at, email_verification_token, verified_at, email, email_canonical, created_at, updated_at,
              first_name, last_name, apikey, darkwood_uid, uid)
            SELECT u.id, u.roles, u.username, u.username_canonical, u.enabled, u.password, u.last_login, u.password_reset_token,
              u.password_requested_at, u.email_verification_token, u.verified_at, c.email, c.email_canonical, u.created_at, u.updated_at,
              c.first_name, c.last_name, u.apikey, u.darkwood_uid, u.uid
            FROM commerce_archive.sylius_shop_user u JOIN commerce_archive.sylius_customer c ON c.id = u.customer_id
            SQL);
        $this->addSql(<<<'SQL'
            DO $$ BEGIN
              IF (SELECT count(*) FROM uniflow_user) <> (SELECT count(*) FROM commerce_archive.sylius_shop_user)
                OR EXISTS (SELECT FROM commerce_archive.sylius_shop_user u JOIN uniflow_user n USING(id)
                  WHERE u.email IS NOT NULL AND lower(u.email) <> lower(n.email))
              THEN RAISE EXCEPTION 'User reconciliation required'; END IF;
            END $$
            SQL);
        $this->addSql('INSERT INTO uniflow_user_oauth (id, provider, identifier, user_id) SELECT id, provider, identifier, user_id FROM commerce_archive.sylius_user_oauth');
        foreach (['uniflow_user', 'uniflow_user_oauth'] as $table) {
            $this->addSql("SELECT setval('{$table}_id_seq', COALESCE(max(id), 0) + 1, false) FROM $table");
        }
        $this->addSql('ALTER TABLE uniflow_folder DROP CONSTRAINT fk_20917bd1a76ed395');
        $this->addSql('ALTER TABLE uniflow_folder ADD CONSTRAINT fk_20917bd1a76ed395 FOREIGN KEY (user_id) REFERENCES uniflow_user(id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE uniflow_program DROP CONSTRAINT fk_862018b9a76ed395');
        $this->addSql('ALTER TABLE uniflow_program ADD CONSTRAINT fk_862018b9a76ed395 FOREIGN KEY (user_id) REFERENCES uniflow_user(id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Restore the pre-cutover snapshot under a write freeze.');
    }
}
