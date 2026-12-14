<?php

namespace App\Domain\Supporting\Catalog\Enum;

enum CatalogEntryKind: string
{
    case Product = 'product';
    case Set = 'set';
}
