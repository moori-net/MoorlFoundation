<?php declare(strict_types=1);

namespace MoorlFoundation\Core\Framework\DataAbstractionLayer\Dbal;

use MoorlFoundation\Core\Framework\DataAbstractionLayer\Field\DistanceField;
use Shopware\Core\Framework\DataAbstractionLayer\Dbal\FieldResolver\AbstractFieldResolver;
use Shopware\Core\Framework\DataAbstractionLayer\Dbal\FieldResolver\FieldResolverContext;

class DistanceFieldResolver extends AbstractFieldResolver
{
    final public const LATITUDE_PARAMETER = 'moorl_distance_origin_latitude';
    final public const LONGITUDE_PARAMETER = 'moorl_distance_origin_longitude';

    public function join(FieldResolverContext $context): string
    {
        $origin = DistanceField::getOrigin($context->getContext());
        if ($origin !== null) {
            $longitude = $origin->getLocationLon();
            $query = $context->getQuery();
            $query->setParameter(self::LATITUDE_PARAMETER, (string) $origin->getLocationLat());
            $query->setParameter(self::LONGITUDE_PARAMETER, (string) ($longitude === -180.0 ? 180.0 : $longitude));
        }

        return $context->getAlias();
    }
}
