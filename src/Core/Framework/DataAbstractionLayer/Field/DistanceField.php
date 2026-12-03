<?php declare(strict_types=1);

namespace MoorlFoundation\Core\Framework\DataAbstractionLayer\Field;

use MoorlFoundation\Core\Content\Location\LocationEntity;
use MoorlFoundation\Core\Framework\DataAbstractionLayer\Dbal\DistanceFieldAccessorBuilder;
use MoorlFoundation\Core\Framework\DataAbstractionLayer\Dbal\DistanceFieldResolver;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Field;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Computed;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Runtime;
use Shopware\Core\Framework\DataAbstractionLayer\FieldSerializer\FloatFieldSerializer;
use Shopware\Core\Framework\Struct\Struct;

/**
 * Spherical distance in meters from the location supplied in the DAL context.
 */
class DistanceField extends Field
{
    final public const ORIGIN_EXTENSION = 'moorlDistanceOrigin';
    final public const PROPERTY_NAME = 'distanceMeters';
    final public const EARTH_RADIUS_METERS = 6371000;

    public function __construct(
        string $propertyName = self::PROPERTY_NAME,
        private readonly string $latitudeColumn = 'location_lat',
        private readonly string $longitudeColumn = 'location_lon',
    ) {
        parent::__construct($propertyName);
        $this->addFlags(new Runtime(), new Computed());
    }

    public function getLatitudeColumn(): string
    {
        return $this->latitudeColumn;
    }

    public function getLongitudeColumn(): string
    {
        return $this->longitudeColumn;
    }

    public static function getOrigin(Context $context): ?LocationEntity
    {
        $origin = $context->getExtension(self::ORIGIN_EXTENSION);
        if ($origin instanceof LocationEntity
            && abs($origin->getLocationLat()) <= 90
            && abs($origin->getLocationLon()) <= 180
        ) {
            return $origin;
        }

        return null;
    }

    /**
     * @template T
     * @param \Closure(): T $callback
     * @return T
     */
    public static function withOrigin(Context $context, ?Struct $origin, \Closure $callback): mixed
    {
        if (!$origin instanceof LocationEntity) {
            return $callback();
        }

        $previousOrigin = $context->getExtension(self::ORIGIN_EXTENSION);
        $context->addExtension(self::ORIGIN_EXTENSION, $origin);

        try {
            return $callback();
        } finally {
            if ($previousOrigin === null) {
                $context->removeExtension(self::ORIGIN_EXTENSION);
            } else {
                $context->addExtension(self::ORIGIN_EXTENSION, $previousOrigin);
            }
        }
    }

    protected function getSerializerClass(): string
    {
        return FloatFieldSerializer::class;
    }

    protected function getAccessorBuilderClass(): string
    {
        return DistanceFieldAccessorBuilder::class;
    }

    protected function getResolverClass(): string
    {
        return DistanceFieldResolver::class;
    }
}
