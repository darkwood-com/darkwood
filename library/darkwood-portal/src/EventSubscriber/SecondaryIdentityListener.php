<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\ORM\Tools\Event\GenerateSchemaTableEventArgs;
use Doctrine\ORM\Tools\ToolEvents;

use function in_array;

// The UUID is the ORM identifier. PostgreSQL also generates the legacy integer id.
#[AsDoctrineListener(event: ToolEvents::postGenerateSchemaTable)]
final class SecondaryIdentityListener
{
    public function postGenerateSchemaTable(GenerateSchemaTableEventArgs $event): void
    {
        if (!in_array($event->getClassMetadata()->getTableName(), ['darkwood_portal_user', 'darkwood_bundle_customer'], true)) {
            return;
        }

        $event->setClassTable($event->getClassTable()->edit()
            ->modifyColumnByUnquotedName('id', static function (ColumnEditor $column): void {
                $column->setAutoincrement(true);
            })
            ->create());
    }
}
