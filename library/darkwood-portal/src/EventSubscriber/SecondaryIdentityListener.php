<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\ORM\Tools\Event\GenerateSchemaTableEventArgs;
use Doctrine\ORM\Tools\ToolEvents;

use function in_array;

// The UUID is the ORM identifier. PostgreSQL also generates the legacy integer id.
#[AsDoctrineListener(event: ToolEvents::postGenerateSchemaTable)]
final class SecondaryIdentityListener
{
    public function postGenerateSchemaTable(GenerateSchemaTableEventArgs $event): void
    {
        $table = $event->getClassMetadata()->getTableName();
        // Contacts use the scalar customer key exposed by the bundle's customer service.
        if ('darkwood_portal_contact' === $table) {
            $event->setClassTable($event->getClassTable()->edit()
                ->addIndex(Index::editor()->setUnquotedName('idx_contact_customer')->setUnquotedColumnNames('customer_uid')->create())
                ->addForeignKeyConstraint(ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_contact_customer_uid')
                    ->setUnquotedReferencingColumnNames('customer_uid')
                    ->setUnquotedReferencedTableName('darkwood_bundle_customer')
                    ->setUnquotedReferencedColumnNames('uid')
                    ->create())
                ->create());

            return;
        }

        if (!in_array($table, ['darkwood_portal_user', 'darkwood_bundle_customer'], true)) {
            return;
        }

        $event->setClassTable($event->getClassTable()->edit()
            // Preserve explicit unique indexes created before switching the primary keys.
            ->addIndex(Index::editor()
                ->setUnquotedName('darkwood_portal_user' === $table ? 'uniq_8d93d649d17f50a6' : 'uniq_darkwood_customer_uid')
                ->setType(IndexType::UNIQUE)
                ->setUnquotedColumnNames('darkwood_portal_user' === $table ? 'uuid' : 'uid')
                ->create())
            ->modifyColumnByUnquotedName('id', static function (ColumnEditor $column): void {
                $column->setAutoincrement(true);
            })
            ->create());
    }
}
