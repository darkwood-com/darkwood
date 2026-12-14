<?php

declare(strict_types=1);

namespace Doctrine\Common;

// Sylius Taxon and ProductVariant implement this contract for Gedmo Sortable.
interface Comparable
{
    public function compareTo($other);
}
