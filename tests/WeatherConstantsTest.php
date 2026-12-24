<?php

namespace Tests;

use AJUR\Toolkit\WeatherConstants;
use PHPUnit\Framework\TestCase;

final class WeatherConstantsTest extends TestCase
{
    public function testOuterRegionsHaveConsistentSchema(): void
    {
        $requiredKeys = ['owm_id', 'geoname_en', 'geoname_ru', 'lon', 'lat', 'group_code'];

        foreach (WeatherConstants::outer_regions as $id => $region) {
            foreach ($requiredKeys as $key) {
                self::assertArrayHasKey($key, $region, "Region {$id} is missing key {$key}");
            }

            self::assertSame($id, $region['owm_id']);
            self::assertNotSame('', $region['geoname_en']);
            self::assertNotSame('', $region['geoname_ru']);
        }
    }

    public function testVyborgRegionHasEnglishGeoname(): void
    {
        self::assertSame('Vyborg', WeatherConstants::outer_regions[470546]['geoname_en']);
        self::assertArrayNotHasKey('geoname', WeatherConstants::outer_regions[470546]);
    }

    public function testVolosovoCoordinatesAreNotSwapped(): void
    {
        $region = WeatherConstants::outer_regions[472357];

        self::assertEqualsWithDelta(29.48, $region['lon'], 0.01);
        self::assertEqualsWithDelta(59.45, $region['lat'], 0.01);
    }

    public function testAdjacencyListsReferenceKnownDistricts(): void
    {
        $districts = WeatherConstants::map_intid_to_owmid[WeatherConstants::REGION_LO];

        foreach (WeatherConstants::lo_adjacency_lists as $districtId => $neighbors) {
            self::assertArrayHasKey($districtId, $districts);

            foreach ($neighbors as $neighborId) {
                self::assertArrayHasKey($neighborId, $districts);
            }
        }
    }
}
