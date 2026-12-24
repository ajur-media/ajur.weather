# AJUR Media Steamboat Weather toolkit

Пакет для получения и подготовки данных о погоде OpenWeatherMap для регионов Санкт-Петербурга и Ленинградской области.

Требования: PHP `^8.2`, `ext-json`, `psr/log`, `ajur-media/openweathermap-data-parser`.

## Методы

### `Weather::init()`

```php
public static function init(
    string $api_key = '',
    string $units = 'metric',
    string $lang = 'ru',
    ?LoggerInterface $logger = null
): void
```

Инициализирует доступ к OpenWeatherMap и настройки запроса.

- `$api_key` — обязательный непустой API-ключ OpenWeatherMap; при пустом ключе выбрасывается `RuntimeException`.
- `$units` — система единиц (`metric` или `imperial`).
- `$lang` — язык описаний погоды.
- `$logger` — PSR-3 логгер; если `null`, используется `Psr\Log\NullLogger`.

`init()` нужен только для методов, которые обращаются к сети (`fetchWeatherGroup()`, `fetchWeatherGroupDebug()`).
Для `loadLocalWeather()` инициализация не требуется: логгер при необходимости автоматически создаётся как `NullLogger`.

### `Weather::loadLocalWeather()`

```php
public static function loadLocalWeather(int $district_id = 0, $source_file = null): array
```

Загружает погоду из локального JSON-файла.

Структура файла:

```json
{
    "update_ts": 1592480232,
    "update_time": "2020-06-18 14-37-12",
    "data": {
        "536203": {
            "id": 536203,
            "name": "Санкт-Петербург"
        }
    }
}
```

- `$district_id = 0` — возвращает погоду по всем регионам в перемешанном порядке.
- `$district_id > 0` — возвращает погоду для указанного района и смежных с ним районов (внутренние ID районов Ленинградской области).
- При ошибке чтения/парсинга файла, отсутствии секции `data` или неизвестном ID района пишет ошибку в логгер и возвращает `[]`.
- Ключи исходного объекта `data` при выборке всех регионов не сохраняются (результат перемешивается через `shuffle()`); для идентификации используйте поле `id` каждого элемента.

### `Weather::makeWeatherInfo()`

```php
public static function makeWeatherInfo($id, CurrentWeather $weather): array
```

Формирует массив данных для экспорта по региону.

Возвращаемые поля: `id`, `name`, `temperature`, `t`, `humidity`, `pressure_hpa`, `pressure_mm`, `wind_speed`, `wind_dir_raw`, `wind_dir`, `clouds_value`, `clouds_text`, `precipitation`, `weather_icon`, `weather_icon_url`, `s`.

- Если регион `$id` отсутствует в `WeatherConstants::outer_regions`, поле `name` будет пустым.
- Отсутствующие погодные данные заполняются значениями по умолчанию.
- Направление ветра (`wind_dir`) берётся из ответа, а если API вернул только градусы — вычисляется как 16-румбовая аббревиатура (`N`, `NNE`, ..., `NNW`).
- При штиле/отсутствии направления ветра `wind_dir` остаётся пустой строкой.
- Если погодная иконка неизвестна или отсутствует, `s` получает значение `44d`.

### `Weather::fetchWeatherGroup()`

```php
public static function fetchWeatherGroup(array $regions_list): array
```

Загружает погоду из OpenWeatherMap для переданного массива регионов. Требует предварительного вызова `Weather::init()`.

Аргументом `$regions_list` может служить как многомерный список регионов (например, `WeatherConstants::outer_regions`), так и список OWM-идентификаторов (`array_keys(WeatherConstants::outer_regions)`).

### `Weather::fetchWeatherGroupDebug()`

```php
public static function fetchWeatherGroupDebug(array $regions_list, bool $print_debug = true): array
```

Отладочный метод: последовательно запрашивает погоду для каждого региона из многомерного списка регионов и при `$print_debug = true` выводит прогресс в stdout. Требует `Weather::init()`.

## Константы (`WeatherConstants`)

- `REGION_SPB` — внутренний код группы «Санкт-Петербург» (`812`).
- `REGION_LO` — внутренний код группы «Ленинградская область» (`813`).
- `lo_adjacency_lists` — список смежности районов Ленинградской области (внутренние ID 1–18).
- `map_intid_to_owmid` — маппинг внутренних ID районов на OWM city ID.
- `outer_regions` — справочник всех регионов СПб и Ленобласти по OWM city ID: `owm_id`, `geoname_en`, `geoname_ru`, `lon`, `lat`, `group_code`.
- `icons_conversion` — таблица преобразования кодов иконок OpenWeatherMap в коды иконок проекта.
- Коды ошибок `ERROR_SOURCE_FILE_NOT_DEFINED`, `ERROR_SOURCE_FILE_NOT_READABLE`, `ERROR_SOURCE_FILE_READING_ERROR`, `ERROR_SOURCE_FILE_PARSING_ERROR`, `ERROR_SOURCE_FILE_HAVE_NO_DATA`, `ERROR_NO_SUCH_DISTRICT_ID`.

## Как использовать

### Получение погоды с сервера OpenWeatherMap

```php
require_once 'vendor/autoload.php';

use AJUR\Toolkit\Weather;
use AJUR\Toolkit\WeatherConstants;

Weather::init('<api key>');

$data = Weather::fetchWeatherGroup(array_keys(WeatherConstants::outer_regions));

$payload = [
    'update_ts'   => time(),
    'update_time' => (new DateTime())->format('Y-m-d H-i-s'),
    'data'        => $data,
];

file_put_contents(
    'weather.json',
    json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
    LOCK_EX
);
```

### Загрузка погоды из локального файла

`Weather::init()` для этого не требуется:

```php
use AJUR\Toolkit\Weather;

$weather = Weather::loadLocalWeather($current_district_id, getenv('STORAGE.WEATHER'));
```

При необходимости логгер можно передать явно через `Weather::init()` с API-ключом:

```php
Weather::init($apiKey, 'metric', 'ru', $logger);
```

## Тесты

```shell
composer install
composer test
```

Тесты написаны на PHPUnit 11 и не требуют сети или API-ключа. Покрыты константы регионов, загрузка и обработка ошибок `loadLocalWeather()`, формирование данных `makeWeatherInfo()`, направление ветра и интеграция с `fetchWeatherGroup()` через fake-fetcher. Проверено на PHP 8.2 и PHP 8.4.
