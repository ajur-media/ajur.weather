<?php

namespace Tests;

use AJUR\OpenWeatherMap;
use AJUR\OpenWeatherMap\CurrentWeather;
use AJUR\OpenWeatherMap\Util\Unit;
use AJUR\Toolkit\Weather;
use AJUR\Toolkit\WeatherConstants;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\FakeFetcher;

final class WeatherTest extends TestCase
{
    /** @var string[] */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        $this->tempFiles = [];
    }

    public function testLoadLocalWeatherReturnsAllRegions(): void
    {
        $file = $this->makeWeatherFile($this->weatherData());

        $result = Weather::loadLocalWeather(0, $file);

        $actualIds = array_column($result, 'id');
        $expectedIds = array_values(WeatherConstants::map_intid_to_owmid[WeatherConstants::REGION_LO]);
        sort($actualIds);
        sort($expectedIds);

        self::assertSame($expectedIds, $actualIds);
    }

    public function testLoadLocalWeatherReturnsDistrictAndAdjacentRegions(): void
    {
        $districtId = 2;
        $file = $this->makeWeatherFile($this->weatherData());
        $map = WeatherConstants::map_intid_to_owmid[WeatherConstants::REGION_LO];

        $expectedIds = [$map[$districtId]];
        foreach (WeatherConstants::lo_adjacency_lists[$districtId] as $adjacentId) {
            $expectedIds[] = $map[$adjacentId];
        }

        $result = Weather::loadLocalWeather($districtId, $file);

        self::assertSame($expectedIds, array_column($result, 'id'));
    }

    public function testLoadLocalWeatherUnknownDistrictReturnsEmptyArray(): void
    {
        $file = $this->makeWeatherFile($this->weatherData());

        self::assertSame([], Weather::loadLocalWeather(999, $file));
    }

    public function testLoadLocalWeatherMissingSourceFileReturnsEmptyArray(): void
    {
        self::assertSame([], Weather::loadLocalWeather(0, null));
        self::assertSame([], Weather::loadLocalWeather(0, '/no/such/weather.json'));
    }

    public function testLoadLocalWeatherInvalidJsonReturnsEmptyArray(): void
    {
        $file = $this->makeWeatherFile('not a json');

        self::assertSame([], Weather::loadLocalWeather(0, $file));
    }

    public function testLoadLocalWeatherWithoutDataSectionReturnsEmptyArray(): void
    {
        $file = $this->makeWeatherFile(['update_ts' => time(), 'data_absent' => true]);

        self::assertSame([], Weather::loadLocalWeather(0, $file));
    }

    public function testLoadLocalWeatherWorksWithoutInit(): void
    {
        $file = $this->makeWeatherFile($this->weatherData());

        self::assertCount(count(WeatherConstants::map_intid_to_owmid[WeatherConstants::REGION_LO]), Weather::loadLocalWeather(0, $file));
        self::assertSame([], Weather::loadLocalWeather(0, '/no/such/weather.json'));
    }

    public function testInitRejectsEmptyApiKey(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('empty API key not allowed');

        Weather::init('');
    }

    public function testMakeWeatherInfoParsesFullWeatherData(): void
    {
        $weather = $this->makeCurrentWeather(['rain' => ['1h' => 0.5]]);
        $weather->clouds = new Unit(42.0, '%', 'облачно');

        $info = Weather::makeWeatherInfo(536203, $weather);

        self::assertSame(536203, $info['id']);
        self::assertSame('Санкт-Петербург', $info['name']);
        self::assertEquals(10.5, $info['temperature']);
        self::assertEquals(11, $info['t']);
        self::assertSame('80 %', $info['humidity']);
        self::assertEquals(1012, $info['pressure_hpa']);
        self::assertEquals(759, $info['pressure_mm']);
        self::assertEquals(2.5, $info['wind_speed']);
        self::assertEquals(120, $info['wind_dir_raw']);
        self::assertSame('ESE', $info['wind_dir']);
        self::assertEquals(42, $info['clouds_value']);
        self::assertSame('облачно', $info['clouds_text']);
        self::assertEquals(0.5, $info['precipitation']);
        self::assertSame('01d', $info['weather_icon']);
        self::assertSame('//openweathermap.org/img/w/01d.png', $info['weather_icon_url']);
        self::assertSame('31d', $info['s']);
    }

    public function testMakeWeatherInfoLeavesWindDirectionEmptyForCalm(): void
    {
        $weather = $this->makeCurrentWeather(['wind' => ['speed' => 0.0]]);

        $info = Weather::makeWeatherInfo(536203, $weather);

        self::assertEquals(0, $info['wind_speed']);
        self::assertEquals(0, $info['wind_dir_raw']);
        self::assertSame('', $info['wind_dir']);
    }

    /**
     * @return array<string, array{0: float, 1: string}>
     */
    public static function windDirectionProvider(): array
    {
        return [
            'north' => [0.0, 'N'],
            'north-east' => [45.0, 'NE'],
            'east' => [90.0, 'E'],
            'east-south-east' => [120.0, 'ESE'],
            'south' => [180.0, 'S'],
            'south-west' => [225.0, 'SW'],
            'west' => [270.0, 'W'],
            'north-west' => [315.0, 'NW'],
        ];
    }

    #[DataProvider('windDirectionProvider')]
    public function testMakeWeatherInfoConvertsWindDegreesToCompassDirection(float $degrees, string $expected): void
    {
        $weather = $this->makeCurrentWeather(['wind' => ['speed' => 1.0, 'deg' => $degrees]]);

        $info = Weather::makeWeatherInfo(536203, $weather);

        self::assertSame($expected, $info['wind_dir']);
    }

    public function testMakeWeatherInfoHandlesUnknownRegionAndMissingData(): void
    {
        $weather = $this->makeCurrentWeather();
        $weather->temperature = null;
        $weather->humidity = null;
        $weather->pressure = null;
        $weather->wind = null;
        $weather->clouds = null;
        $weather->precipitation = null;
        $weather->weather = null;

        $info = Weather::makeWeatherInfo(999, $weather);

        self::assertSame(999, $info['id']);
        self::assertSame('', $info['name']);
        self::assertSame('0 %', $info['humidity']);
        self::assertEquals(0, $info['temperature']);
        self::assertEquals(0, $info['wind_speed']);
        self::assertSame('', $info['wind_dir']);
        self::assertSame('', $info['weather_icon']);
        self::assertSame('', $info['weather_icon_url']);
        self::assertSame('44d', $info['s']);
    }

    public function testFetchWeatherGroupUsesJsonDataAndDerivesWindDirection(): void
    {
        $payload = json_encode([
            'list' => [
                $this->currentWeatherPayload(),
            ],
        ]);

        Weather::init('dummy');
        Weather::$owm = new OpenWeatherMap('dummy', new FakeFetcher($payload));

        $result = Weather::fetchWeatherGroup([536203]);

        self::assertArrayHasKey(536203, $result);
        self::assertSame(536203, $result[536203]['id']);
        self::assertSame('Санкт-Петербург', $result[536203]['name']);
        self::assertSame('ESE', $result[536203]['wind_dir']);
    }

    private function makeWeatherFile(array|string $content): string
    {
        $file = tempnam(sys_get_temp_dir(), 'ajur-weather-');
        self::assertIsString($file);
        $this->tempFiles[] = $file;

        $encoded = is_string($content) ? $content : json_encode($content);
        self::assertIsString($encoded);
        file_put_contents($file, $encoded);

        return $file;
    }

    private function weatherData(): array
    {
        $regions = [];
        foreach (WeatherConstants::map_intid_to_owmid[WeatherConstants::REGION_LO] as $owmId) {
            $regions[(string)$owmId] = ['id' => $owmId, 'name' => "Region {$owmId}"];
        }

        return [
            'update_ts' => time(),
            'update_time' => '2026-01-01 00-00-00',
            'data' => $regions,
        ];
    }

    private function currentWeatherPayload(): array
    {
        return [
            'id' => 536203,
            'name' => 'Sankt-Peterburg',
            'coord' => ['lat' => 59.9, 'lon' => 30.2],
            'sys' => ['country' => 'RU', 'sunrise' => 0, 'sunset' => 1],
            'main' => [
                'temp' => 10.5,
                'temp_min' => 9.0,
                'temp_max' => 12.0,
                'humidity' => 80,
                'pressure' => 1012,
            ],
            'wind' => ['speed' => 2.5, 'deg' => 120],
            'clouds' => ['all' => 10],
            'weather' => [['id' => 800, 'description' => 'clear sky', 'icon' => '01d']],
            'dt' => 1700000000,
        ];
    }

    private function makeCurrentWeather(array $overrides = []): CurrentWeather
    {
        $payload = array_replace($this->currentWeatherPayload(), $overrides);

        return new CurrentWeather(json_decode(json_encode($payload)), 'metric');
    }
}
