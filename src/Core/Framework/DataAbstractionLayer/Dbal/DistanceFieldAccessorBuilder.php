<?php declare(strict_types=1);

namespace MoorlFoundation\Core\Framework\DataAbstractionLayer\Dbal;

use MoorlFoundation\Core\Framework\DataAbstractionLayer\Field\DistanceField;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Dbal\EntityDefinitionQueryHelper;
use Shopware\Core\Framework\DataAbstractionLayer\Dbal\FieldAccessorBuilder\FieldAccessorBuilderInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Field;

class DistanceFieldAccessorBuilder implements FieldAccessorBuilderInterface
{
    public function buildAccessor(string $root, Field $field, Context $context, string $accessor): ?string
    {
        if (!$field instanceof DistanceField) {
            return null;
        }

        if (DistanceField::getOrigin($context) === null) {
            return 'NULL';
        }

        $table = EntityDefinitionQueryHelper::escape($root);
        $latitude = $table . '.' . EntityDefinitionQueryHelper::escape($field->getLatitudeColumn());
        $longitude = $table . '.' . EntityDefinitionQueryHelper::escape($field->getLongitudeColumn());
        $originLatitude = ':' . DistanceFieldResolver::LATITUDE_PARAMETER;
        $originLongitude = ':' . DistanceFieldResolver::LONGITUDE_PARAMETER;
        $earthRadius = DistanceField::EARTH_RADIUS_METERS;

        // MySQL accepts 180 but excludes -180 for longitude.
        return <<<SQL
            CASE
                WHEN $latitude BETWEEN -90 AND 90 AND $longitude BETWEEN -180 AND 180 THEN
                    ST_Distance_Sphere(
                        POINT(IF($longitude = -180, 180, $longitude), $latitude),
                        POINT($originLongitude + 0e0, $originLatitude + 0e0),
                        $earthRadius
                    )
            END
            SQL;
    }
}
