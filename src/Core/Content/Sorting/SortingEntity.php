<?php declare(strict_types=1);

namespace MoorlFoundation\Core\Content\Sorting;

use MoorlFoundation\Core\Framework\DataAbstractionLayer\Field\DistanceField;
use Shopware\Core\Content\Product\SalesChannel\Sorting\ProductSortingEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;

class SortingEntity extends ProductSortingEntity
{
    protected string $entity = "";

    public function createDalSorting(): array
    {
        return array_map(static function (FieldSorting $sorting): FieldSorting {
            $field = preg_replace('/(^|\.)locationCache\.distance$/', '$1' . DistanceField::PROPERTY_NAME, $sorting->getField());

            return $field === $sorting->getField()
                ? $sorting
                : new FieldSorting($field, $sorting->getDirection(), $sorting->getNaturalSorting());
        }, parent::createDalSorting(...func_get_args()));
    }

    public function getEntity(): string
    {
        return $this->entity;
    }

    public function setEntity(string $entity): void
    {
        $this->entity = $entity;
    }

    public function getApiAlias(): string
    {
        return 'moorl_sorting';
    }
}
