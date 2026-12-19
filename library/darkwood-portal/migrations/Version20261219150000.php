<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219150000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform);
        $this->addSql("SET LOCAL lock_timeout = '4s'");
        // The PostgreSQL bootstrap already uses the new names.
        foreach ([
            'idx_535f49b4a76ed395' => 'idx_1cfab133b88d678d',
            'idx_535f49b415fcf4df' => 'idx_1cfab13315fcf4df',
            'idx_535f49b469f0ee19' => 'idx_1cfab13369f0ee19',
            'idx_2eea2f087294869c' => 'idx_b0491e907294869c',
            'uniq_23a0e66553a6ec4' => 'uniq_82533eef553a6ec4',
            'idx_919694f97294869c' => 'idx_7c2bdb167294869c',
            'idx_919694f9bad26311' => 'idx_7c2bdb16bad26311',
            'uniq_c912ed9d57bfb971' => 'uniq_497bdd1457bfb971',
            'idx_a8a03f8fbad26311' => 'idx_d2aaea2cbad26311',
            'idx_140ab620f6bd1646' => 'idx_433f656bf6bd1646',
            'idx_9474526ca76ed395' => 'idx_141d62e5b88d678d',
            'idx_9474526cc4663e4' => 'idx_141d62e5c4663e4',
            'idx_9474526c7294869c' => 'idx_141d62e57294869c',
            'idx_a3d51b1dc4663e4' => 'idx_ec70e39ac4663e4',
            'uniq_694309e4146f3ea3' => 'uniq_3e76daaf146f3ea3',
            'uniq_darkwood_user_id' => 'uniq_daa60502bf396750',
            'uniq_8d93d649f85e0677' => 'uniq_daa60502f85e0677',
            'uniq_user_customer_uid' => 'uniq_daa605021c6858f0',
            'idx_user_pending_customer_uid' => 'idx_daa60502803afad6',
            'idx_7c7714f699e6f5df' => 'idx_fe4a78d99e6f5df',
            'uniq_e52cd7ada76ed395' => 'uniq_8919842b88d678d',
            'idx_e52cd7ad39c6d5e9' => 'idx_891984239c6d5e9',
            'idx_e52cd7adf5aa3663' => 'idx_8919842f5aa3663',
            'idx_e52cd7ad7126b348' => 'idx_89198427126b348',
            'idx_e52cd7add407127a' => 'idx_8919842d407127a',
            'idx_e52cd7addd432137' => 'idx_8919842dd432137',
            'idx_e52cd7add74e205' => 'idx_8919842d74e205',
            'idx_e52cd7ad8f5ea509' => 'idx_89198428f5ea509',
            'idx_e52cd7ad8c388d61' => 'idx_89198428c388d61',
            'idx_e52cd7ad9e8d228f' => 'idx_89198429e8d228f',
            'idx_e52cd7ad263145ea' => 'idx_8919842263145ea',
            'idx_e52cd7ada4beafc3' => 'idx_8919842a4beafc3',
            'idx_e52cd7adaa0002e4' => 'idx_8919842aa0002e4',
            'idx_e52cd7ad68d24c49' => 'idx_891984268d24c49',
            'idx_1398b0e47987212d' => 'idx_fe25ff0b7987212d',
            'idx_f13ff39c7294869c' => 'idx_be9a0b1b7294869c',
            'idx_f13ff39ca76ed395' => 'idx_be9a0b1bb88d678d',
            'idx_4c62e638a76ed395' => 'idx_cc0bd6b1b88d678d',
            'idx_fa448021a76ed395' => 'idx_17f9cfceb88d678d',
            'uniq_47b9dc3f77153098' => 'uniq_3d3bc00977153098',
            'idx_8e1b63c8a76ed395' => 'idx_fd88d0b3b88d678d',
            'idx_4f0186c48be312b3' => 'idx_7084d85b8be312b3',
            'uniq_darkwood_customer_id' => 'uniq_58988084bf396750',
            'uniq_darkwood_customer_email' => 'uniq_58988084e7927c74',
            'idx_509fef5fc7440455' => 'idx_95b8c956c7440455',
            'idx_4dd90732b6a2dd68' => 'idx_b393bf75b6a2dd68',
            'idx_454d9673c7440455' => 'idx_dbeea7ebc7440455',
            'idx_b8dd7972c7440455' => 'idx_d1d87477c7440455',
        ] as $old => $new) {
            $this->addSql("ALTER INDEX IF EXISTS public.{$old} RENAME TO {$new}");
        }

        // Retain the keys used by historical installations. Supply them on fresh databases.
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS uniq_8d93d649d17f50a6 ON darkwood_portal_user (uuid)');
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS uniq_darkwood_customer_uid ON darkwood_bundle_customer (uid)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_contact_customer ON darkwood_portal_contact (customer_uid)');
        $this->addSql(<<<'SQL'
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid = 'darkwood_portal_contact'::regclass AND conname = 'fk_contact_customer_uid') THEN
        ALTER TABLE darkwood_portal_contact ADD CONSTRAINT fk_contact_customer_uid FOREIGN KEY (customer_uid) REFERENCES darkwood_bundle_customer (uid);
    END IF;
END $$;
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Restore the original names and constraints from the verified pre-migration snapshot.');
    }
}
