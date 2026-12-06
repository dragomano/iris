# Iris

![PHP](https://img.shields.io/badge/PHP-^8.2-blue.svg?style=flat)
[![Coverage Status](https://coveralls.io/repos/github/dragomano/iris/badge.svg?branch=main)](https://coveralls.io/github/dragomano/iris?branch=main)

[English](README.md)

**Конвертация цветовых пространств, сериализация и операции над устаревшими и современными CSS-цветами.**

Названа в честь Ириды, богини радуги в древнегреческой мифологии.

## Установка

```bash
composer require bugo/iris
```

## Цветовые пространства

Iris поддерживает устаревшие CSS-пространства и современные пространства, используемые в `lab()`, `lch()`, `oklab()`, `oklch()` и `color(...)`.

| Класс        | Пространство | Каналы                                   |
|--------------|--------------|------------------------------------------|
| `RgbColor`   | `rgb`        | r, g, b (0-1), a (0-1)                   |
| `HslColor`   | `hsl`        | h (0-360), s (0-100), l (0-100), a (0-1) |
| `HwbColor`   | `hwb`        | h (0-360), w (0-100), b (0-100), a (0-1) |
| `LabColor`   | `lab`        | l (0-100), a, b, alpha (0-1)             |
| `LchColor`   | `lch`        | l (0-100), c, h (0-360), alpha (0-1)     |
| `OklabColor` | `oklab`      | l (0-100), a, b, alpha (0-1)             |
| `OklchColor` | `oklch`      | l (0-100), c, h (0-360), a (0-1)         |
| `XyzColor`   | `xyz-*`      | x, y, z, alpha (0-1 или `null`)           |

`XyzColor` хранит точку белого. Конструктор по умолчанию использует `XyzWhitePoint::D65`.
Преобразования в XYZ D50 задают `XyzWhitePoint::D50`.

## Шкалы каналов и соглашения

`RgbColor` хранит нормализованные каналы sRGB. Значению `1.0` соответствует `255`, поэтому канал
`128` из legacy-пространства `rgb` в Sass передаётся в `RgbColor` как `128.0 / 255.0`.
У альфы своя шкала 0–1. При расчётах вне цветового охвата каналы RGB могут быть отрицательными
или превышать единицу. `LiteralParser` нормализует каналы из hex и имён цветов, а
`LiteralSerializer` округляет нормализованные каналы до целых байтов при выводе в hex.

Шкалы одинаковы для источника и назначения в `SpaceRouter::convertChannels()`.

| Имя пространства | Порядок и шкала каналов |
| --- | --- |
| `srgb`, `srgb-linear`, `display-p3`, `display-p3-linear`, `a98-rgb`, `prophoto-rgb`, `rec2020` | R, G, B на шкале 0–1 |
| `xyz-d50`, `xyz-d65`, `xyz` | X, Y, Z относительно точки белого с Y = 1. `xyz` — синоним `xyz-d65`. |
| `lab`, `lch` | Светлота на шкале 0–100, затем a/b или хрома и оттенок в градусах |
| `oklab`, `oklch` | Светлота на шкале 0–1, затем a/b или хрома и оттенок в градусах |
| `hsl`, `hwb` | Оттенок в градусах, затем два процентных канала на шкале 0–100 |

Объекты `OklabColor` и `OklchColor` хранят светлоту на шкале 0–100. Одна и та же светлота
передаётся в числовой маршрут как `0.625`, а в конструктор объекта как `62.5`. В CSS 100%
соответствуют 125 для осей a/b в Lab, 150 для хромы LCh и 0.4 для осей a/b в OKLab или хромы
OKLCh. Низкоуровневые `SpaceConverter::hslToRgb()` и `hwbToRgb()` принимают процентные каналы
в долях единицы. Например, для 50% передайте `0.5`.

Для HSL вне цветового охвата используйте `SpaceRouter::convertChannels('srgb', 'hsl', ...)` или
`SpaceConverter::srgbToHsl()`. В проверенных случаях они совпадают с Dart Sass, включая поворот
оттенка на 180° при отрицательной промежуточной насыщенности. При светлоте ровно 0% или 100%
числовой результат имеет нулевые оттенок и насыщенность. `ModelConverter::rgbToHslColor()`
использует историческое правило и сохраняет вычисленный оттенок с нулевой насыщенностью при
светлоте вне диапазона 0–100.

## Когда использовать что

- `SpaceConverter`: типизированная математика и прямые конвертации между конкретными пространствами.
- `SpaceRouter`: числовое преобразование между именованными пространствами и получение объектов `RgbColor` и `XyzColor`.
- `Serializer`: нормализация CSS-строк с цветами и опциональная конвертация поддержанных функций в hex.
- `CssSerializer`: сериализация типизированных объектов цвета обратно в CSS-функции.
- `LiteralConverter` и `LiteralSerializer`: перевод hex и именованных цветов в `RgbColor` и обратно.
- `LegacyManipulator`, `PerceptualManipulator`, `SrgbManipulator`: изменение, смешивание и преобразование цветов на разных уровнях абстракции.

## Использование

### Создание объектов цвета

```php
use Bugo\Iris\Spaces\HslColor;
use Bugo\Iris\Spaces\OklchColor;
use Bugo\Iris\Spaces\RgbColor;

$red   = new RgbColor(r: 1.0, g: 0.0, b: 0.0, a: 1.0);
$green = new HslColor(h: 120.0, s: 100.0, l: 50.0, a: 1.0);
$blue  = new OklchColor(l: 45.2, c: 0.313, h: 264.1, a: 1.0);
```

### Конвертация между цветовыми пространствами

```php
use Bugo\Iris\Converters\SpaceConverter;
use Bugo\Iris\Spaces\RgbColor;

$converter = new SpaceConverter();
$rgb       = new RgbColor(r: 1.0, g: 0.5, b: 0.0, a: 1.0);

// RGB -> OKLCh объект
$oklch = $converter->rgbToOklch($rgb);
echo $oklch->l; // ~73 по шкале светлоты 0-100
echo $oklch->h; // ~53

// RGB -> XYZ D65 объект
$xyz = $converter->rgbToXyzD65($rgb);
echo $xyz->x;

// Каналы HSL -> каналы RGB (возвращает [r, g, b] как нормализованные float)
[$r, $g, $b] = $converter->hslToRgb(30.0, 1.0, 0.5);

// Каналы sRGB -> XYZ D65 объект
$xyzFromChannels = $converter->srgbToXyzD65(1.0, 0.5, 0.0);
```

`xyzToRgb()` использует точку белого и альфу из объекта XYZ.

```php
$rgb = new RgbColor(0.2, 0.4, 0.7, 0.375);
$xyzD50 = $converter->rgbToXyzD50($rgb);
$xyzD65 = $converter->xyzD50ToXyzD65($xyzD50);
$restored = $converter->xyzToRgb($xyzD65); // альфа равна 0.375
```

`xyzD50ToRgb()` и `xyzD65ToRgb()` интерпретируют координаты в пространстве, указанном в имени метода.
Каждый метод преобразования XYZ в RGB принимает необязательное значение альфы.
Для пропущенной альфы свойство `$xyz->alpha` содержит `null`, а `getAlpha()` возвращает
числовое значение `0.0`. Адаптация точки белого сохраняет исходную альфу и использует ноль для
пропущенных координат в матричном расчёте. Перед интерполяцией пропуски можно считать из
`getChannels()` и `alpha` исходного объекта, чтобы перенести их в аналогичные каналы.
`CssSerializer` использует сохранённую точку белого и выводит пропуски как `none`.

Методы вида `*Channels*` образуют низкоуровневый канальный API. Методы, принимающие объекты вроде `RgbColor` или `OklchColor`, остаются объектными точками входа; и те, и другие работают с одними и теми же нормализованными каналами sRGB, поэтому пара `rgbToOklch()` / `oklchToRgb()` дает точный round-trip.

### Маршрутизация по имени пространства

```php
use Bugo\Iris\Exceptions\UnsupportedColorSpace;
use Bugo\Iris\SpaceRouter;

$router = new SpaceRouter();

[$r, $g, $b] = $router->convertChannels('display-p3', 'srgb', 1.0, 0.0, 0.0);
// Приблизительно [1.0931, -0.2267, -0.1501].

try {
    $rgba = $router->convertToRgba('display-p3', 1.0, 0.5, 0.0, 1.0);
    echo $rgba->r; // нормализованное значение 0-1
} catch (UnsupportedColorSpace $e) {
    // неизвестное цветовое пространство
}

$xyz = $router->convertToXyzD65('rec2020', 0.4, 0.3, 0.2);
echo $xyz->y;
```

`convertChannels()` возвращает три числа в [указанных выше шкалах](#шкалы-каналов-и-соглашения).
Метод сохраняет расширенный диапазон RGB и передаёт исходные значения при преобразовании пространства в себя.

### Манипуляции с цветом

```php
use Bugo\Iris\Manipulators\LegacyManipulator;
use Bugo\Iris\Spaces\RgbColor;

$manipulator = new LegacyManipulator();
$color       = new RgbColor(r: 0.784, g: 0.392, b: 0.196, a: 1.0);

$gray      = $manipulator->grayscale($color);
$mixed     = $manipulator->mix($color, new RgbColor(0.0, 0.588, 1.0, 1.0), 0.5);
$darker    = $manipulator->darken($color, 10.0);
$saturated = $manipulator->saturate($color, 20.0);
$rotated   = $manipulator->spin($color, 30.0);
```

### Гамут-маппинг

`GamutMapper` отображает цвета в охват sRGB или Display P3 с помощью отсечения каналов или Local MINDE из CSS Color 4.

```php
use Bugo\Iris\Operations\GamutMapper;
use Bugo\Iris\Spaces\OklchColor;

$mapper = new GamutMapper();
$oklch  = new OklchColor(l: 70.0, c: 0.35, h: 30.0, a: 1.0);

$clipped = $mapper->clip($oklch);
$mapped  = $mapper->localMinde($oklch, target: 'display-p3');
```

Оба метода принимают и возвращают `OklchColor` и сохраняют альфу. Пространство назначения по умолчанию — `'srgb'`.
Чтобы получить RGB-каналы в целевом пространстве, используйте `SpaceRouter::convertChannels()`, передав светлоту OKLCh, делённую на `100`.

### Интерполяция CSS `color-mix()`

`ColorMixResolver` реализует правила интерполяции CSS Color Level 4, включая обработку `none`-каналов и все четыре метода интерполяции оттенка.

```php
use Bugo\Iris\Operations\ColorMixResolver;
use Bugo\Iris\Spaces\OklchColor;
use Bugo\Iris\Spaces\RgbColor;

$resolver = new ColorMixResolver();

$mixSrgb = $resolver->mixSrgb(
    new RgbColor(r: 1.0, g: 0.0, b: 0.0, a: 1.0),
    new RgbColor(r: 0.0, g: 0.0, b: 1.0, a: 1.0),
    0.5,
);

$mixOklch = $resolver->mixOklch(
    new OklchColor(l: 70.0, c: 0.2, h: 30.0, a: 1.0),
    new OklchColor(l: 50.0, c: 0.1, h: 200.0, a: 1.0),
    0.5,
    hueMethod: 'shorter',
);
```

Если у одной стороны канал равен `null`, побеждает значение другой стороны. Если `null` у обеих сторон, `null` остается в результате.

У каждого метода `mix*()` есть необязательный флаг `$premultiplied`. По CSS Color Level 4 интерполяция должна
выполняться в премультиплицированной форме, когда альфа у цветов различается; канал оттенка в цилиндрических
пространствах не премультиплицируется. `Serializer` включает этот флаг при разборе `color-mix()`.

### Hex-кодирование

```php
use Bugo\Iris\Encoders\HexEncoder;
use Bugo\Iris\Encoders\HexNormalizer;
use Bugo\Iris\Encoders\HexShortener;

$encoder    = new HexEncoder();
$shortener  = new HexShortener();
$normalizer = new HexNormalizer();

$hex   = $encoder->encodeRgb(255, 128, 0);       // '#ff8000'
$hexA  = $encoder->encodeRgba(255, 128, 0, 255); // '#ff8000ff'
$short = $shortener->shorten('#aabbcc');         // '#abc'
$norm  = $normalizer->normalize('#AABBCC');      // '#abc'
```

### Парсинг CSS-цветовых литералов

```php
use Bugo\Iris\LiteralParser;
use Bugo\Iris\Serializers\LiteralSerializer;
use Bugo\Iris\Spaces\RgbColor;

$converter  = new LiteralParser();
$serializer = new LiteralSerializer();

$rgbFromHex  = $converter->toRgb('#ff8000');
$rgbFromName = $converter->toRgb('tomato');

echo $serializer->serialize(new RgbColor(r: 1.0, g: 0.0, b: 0.0, a: 1.0));   // 'red'
echo $serializer->serialize(new RgbColor(r: 1.0, g: 0.502, b: 0.0, a: 1.0)); // '#ff8000'
```

### `Serializer` и `CssSerializer`

Используйте `Serializer`, когда вход уже является CSS-строкой и нужна нормализация или опциональная конвертация в hex.

```php
use Bugo\Iris\Serializers\Serializer;

$serializer = new Serializer();

echo $serializer->serialize('#AABBCC', false);           // '#abc'
echo $serializer->serialize('rgb(255, 128, 0)', true);  // '#ff8000'
echo $serializer->serialize('rgb(255, 128, 0)', false); // 'rgb(255, 128, 0)'
```

Используйте `CssSerializer`, когда входом является типизированный объект цвета и нужна CSS-функция.

```php
use Bugo\Iris\Serializers\CssSerializer;
use Bugo\Iris\Spaces\HslColor;
use Bugo\Iris\Spaces\LabColor;
use Bugo\Iris\Spaces\LchColor;
use Bugo\Iris\Spaces\OklabColor;
use Bugo\Iris\Spaces\OklchColor;
use Bugo\Iris\Spaces\XyzColor;

$serializer = new CssSerializer();
$oklch      = new OklchColor(l: 70.0, c: 0.15, h: 55.0, a: 1.0);

echo $serializer->toCss($oklch);       // 'oklch(70% 0.15 55)'
echo $serializer->toCss($oklch, true); // все равно возвращает CSS-строку цвета

$hsl   = new HslColor(h: 30.0, s: 100.0, l: 50.0, a: 0.8);
$lab   = new LabColor(l: 50.0, a: 20.0, b: -30.0, alpha: 1.0);
$lch   = new LchColor(l: 70.0, c: 30.0, h: 180.0, alpha: 1.0);
$oklab = new OklabColor(l: 50.0, a: 0.1, b: -0.05, alpha: 1.0);
$xyz   = new XyzColor(x: 0.9505, y: 1.0, z: 1.0890);

echo $serializer->toCss($hsl);   // 'hsl(30 100% 50% / 0.80)'
echo $serializer->toCss($lab);   // 'lab(50% 20 -30)'
echo $serializer->toCss($lch);   // 'lch(70% 30 180)'
echo $serializer->toCss($oklab); // 'oklab(50% 0.1 -0.05)'
echo $serializer->toCss($xyz);   // 'color(xyz-d65 0.9505 1 1.089)'
```

CSS-функции сохраняют `none` и дробную альфу. Например, `new HslColor(30, null, 50, 0.003)` даёт `hsl(30 none 50% / 0.003)`. В `rgb()` каналы RGB округляются до байтов.

- `CssSerializer::toHex()` выводит `#rrggbb` или `#rrggbbaa` по округлённому байту альфы.
- `LiteralSerializer` предпочитает подходящее имя, если альфа отличается от полной непрозрачности меньше чем на `0.00001`. В остальных случаях выводится полный hex. За пределами допуска полупрозрачные цвета получают байт альфы.
- `Serializer` сокращает hex до `#rgb` или `#rgba`, когда это возможно, в том числе после включённой конверсии из CSS-функции.

### Конвертация моделей

```php
use Bugo\Iris\Converters\ModelConverter;
use Bugo\Iris\Spaces\RgbColor;

$converter = new ModelConverter();
$rgb       = new RgbColor(r: 1.0, g: 0.5, b: 0.0, a: 1.0);
$hsl       = $converter->rgbToHslColor($rgb);
$rgbBack   = $converter->hslToRgbColor($hsl);
```

### Перцептуальные манипуляции

```php
use Bugo\Iris\Manipulators\PerceptualManipulator;
use Bugo\Iris\Spaces\LabColor;
use Bugo\Iris\Spaces\OklchColor;

$manipulator = new PerceptualManipulator();

$adjusted = $manipulator->adjustOklch(
    new OklchColor(l: 70.0, c: 0.15, h: 55.0, a: 1.0),
    ['lightness' => 10.0, 'chroma' => -0.05, 'hue' => 20.0],
);

$labChanged = $manipulator->changeLab(
    new LabColor(l: 50.0, a: 20.0, b: -30.0, alpha: 1.0),
    ['lightness' => 70.0, 'alpha' => 0.5],
);
```

### Манипуляции с линейным RGB

```php
use Bugo\Iris\Manipulators\SrgbManipulator;

$manipulator = new SrgbManipulator();

$adjusted = $manipulator->adjust(
    red: 1.0,
    green: 0.5,
    blue: 0.0,
    values: ['red' => -0.1, 'green' => 0.1, 'blue' => 0.05],
);
```

### Широкогамутные цветовые пространства

```php
use Bugo\Iris\Converters\SpaceConverter;
use Bugo\Iris\Spaces\RgbColor;
use Bugo\Iris\Spaces\XyzColor;

$converter = new SpaceConverter();
$rgb       = new RgbColor(r: 1.0, g: 0.5, b: 0.0, a: 1.0);

[$p3R, $p3G, $p3B] = $converter->rgbToP3Channels($rgb);

$a98      = $converter->rgbToA98Channels($rgb);
$prophoto = $converter->rgbToProphotoChannels($rgb);
$rec2020  = $converter->rgbToRec2020Channels($rgb);

$xyz       = new XyzColor(x: 0.5, y: 0.4, z: 0.2);
$p3FromXyz = $converter->xyzD65ToP3Channels($xyz);
```

### Утилиты полярной математики

```php
use Bugo\Iris\Operations\PolarMath;

$math = new PolarMath();

[$a, $b] = $math->toCartesian(chroma: 0.2, hue: 55.0);
$radians = $math->toRadians(180.0); // pi
```

### Именованные цвета

```php
use Bugo\Iris\NamedColors;

$tomatoRgb = NamedColors::NAMED_RGB['tomato']; // [255.0, 99.0, 71.0]
$redRgb    = NamedColors::NAMED_RGB['red'];    // [255.0, 0.0, 0.0]

$hex = NamedColors::toHex('tomato');      // '#ff6347'
$hex = NamedColors::toHex('transparent'); // '#00000000'

NamedColors::isNamedColor('tomato'); // true
$names = NamedColors::getNames();
```

`NamedColors::NAMED_RGB` хранит байтовые значения каналов, повторяя таблицу именованных цветов CSS.
Чтобы получить нормализованный `RgbColor` по имени, используйте `LiteralParser::toRgb()`.

### ColorValueInterface

Все классы из `Spaces/*` реализуют `Bugo\Iris\Contracts\ColorValueInterface`.

```php
use Bugo\Iris\Contracts\ColorValueInterface;
use Bugo\Iris\Spaces\OklchColor;

function describeColor(ColorValueInterface $color): string
{
    return sprintf(
        'Пространство: %s, каналы: [%s], альфа: %s',
        $color->getSpace(),
        implode(', ', $color->getChannels()),
        $color->getAlpha(),
    );
}

echo describeColor(new OklchColor(l: 70.0, c: 0.15, h: 55.0, a: 1.0));
```

## Исключения

```php
use Bugo\Iris\Exceptions\IrisException;
use Bugo\Iris\Exceptions\InvalidColorChannel;
use Bugo\Iris\Exceptions\InvalidColorFormat;
use Bugo\Iris\Exceptions\UnsupportedColorSpace;
```

Все исключения наследуют `IrisException`, который наследует `\RuntimeException`.

- `UnsupportedColorSpace`: неизвестное пространство в `SpaceRouter` или других строковых точках входа.
- `InvalidColorFormat`: некорректный CSS-цвет, неподдерживаемый синтаксис функции или неверный вход сериализации.
- `InvalidColorChannel`: некорректные значения каналов в API, которые валидируют содержимое каналов.

## Сравнение с другими реализациями

Смотрите файл [comparisons_results.md](comparisons_results.md) для просмотра результатов.

## Полезные ссылки

* https://www.w3.org/TR/css-color-4/
* https://github.com/w3c/csswg-drafts/blob/main/css-color-4/conversions.js
* https://github.com/color-js/color.js/tree/main/src/spaces
