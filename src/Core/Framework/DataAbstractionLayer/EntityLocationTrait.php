<?php declare(strict_types=1);

namespace MoorlFoundation\Core\Framework\DataAbstractionLayer;

use MoorlFoundation\Core\Content\Location\LocationCacheCollection;
use MoorlFoundation\Core\Content\Marker\MarkerEntity;
use MoorlFoundation\Core\Framework\DataAbstractionLayer\Field\DistanceField;
use MoorlFoundation\Core\Framework\GeoLocation\Earth;

trait EntityLocationTrait
{
    protected float $locationLat = 0.00;
    protected float $locationLon = 0.00;
    protected float $locationDistance = 0.00;
    protected ?float $distanceMeters = null;
    protected string $locationDistanceUnit = "km";
    protected array $locationData = [[0.00,0.00]];
    protected bool $autoLocation = false;
    protected ?string $markerId = null;
    protected ?MarkerEntity $marker = null;
    protected ?LocationCacheCollection $locationCache = null;

    public function getLeafletLocation(): array
    {
        return [
            'latlng' => [
                $this->locationLat,
                $this->locationLon,
            ],
            'icon' => $this->marker ? $this->marker->getLeafletMarker() : false,
        ];
    }

    public function getLeafletCircle(): array
    {
        return [
            'latlng' => [
                $this->locationLat,
                $this->locationLon,
            ],
            'radius' => $this->locationDistance * Earth::metersPerUnit($this->locationDistanceUnit),
            'unit' => $this->locationDistanceUnit,
        ];
    }

    public function setLocationDistance(float $locationLat, float $locationLon, string $unit = "km"): void
    {
        // The DAL runtime field is not hydrated with the listing entities.
        $latitudeDelta = deg2rad($this->locationLat - $locationLat);
        $longitudeDelta = deg2rad($this->locationLon - $locationLon);
        $a = sin($latitudeDelta / 2) ** 2
            + cos(deg2rad($this->locationLat)) * cos(deg2rad($locationLat)) * sin($longitudeDelta / 2) ** 2;
        $this->distanceMeters = 2 * DistanceField::EARTH_RADIUS_METERS * asin(sqrt(min(1.0, $a)));
        $this->locationDistance = $this->distanceMeters / Earth::metersPerUnit($unit);
        $this->locationDistanceUnit = $unit;
    }

    public function getDistanceMeters(): ?float
    {
        return $this->distanceMeters;
    }

    public function getLocationCache(): ?LocationCacheCollection
    {
        return $this->locationCache;
    }

    public function setLocationCache(?LocationCacheCollection $locationCache): void
    {
        $this->locationCache = $locationCache;
    }

    public function getLocationDistanceUnit(): string
    {
        return $this->locationDistanceUnit;
    }

    public function setLocationDistanceUnit(string $locationDistanceUnit): void
    {
        $this->locationDistanceUnit = $locationDistanceUnit;
    }

    public function getLocationDistance(): float
    {
        return $this->locationDistance;
    }

    public function getMarkerId(): ?string
    {
        return $this->markerId;
    }

    public function setMarkerId(?string $markerId): void
    {
        $this->markerId = $markerId;
    }

    public function getMarker(): ?MarkerEntity
    {
        return $this->marker;
    }

    public function setMarker(?MarkerEntity $marker): void
    {
        $this->marker = $marker;
    }

    public function getAutoLocation(): bool
    {
        return $this->autoLocation;
    }

    public function setAutoLocation(bool $autoLocation): void
    {
        $this->autoLocation = $autoLocation;
    }

    public function getLocationData(): array
    {
        return $this->locationData;
    }

    public function setLocationData(array $locationData): void
    {
        $this->locationData = $locationData;
    }

    public function getLocationLat(): float
    {
        return $this->locationLat;
    }

    public function setLocationLat(float $locationLat): void
    {
        $this->locationLat = $locationLat;
    }

    public function getLocationLon(): float
    {
        return $this->locationLon;
    }

    public function setLocationLon(float $locationLon): void
    {
        $this->locationLon = $locationLon;
    }
}
