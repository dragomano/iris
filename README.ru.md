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
В таблице указаны шкалы каналов типизированных объектов. Координаты цвета допускают `null` для CSS `none`.
Альфа по умолчанию равна `1.0`. Среди типизированных объектов только `XyzColor` принимает `null` в качестве альфы.

| Класс        | Пространство | Каналы                                   |
|--------------|--------------|------------------------------------------|
| `RgbColor`   | `rgb`        | r, g, b (0-1), a (0-1)                   |
| `HslColor`   | `hsl`        | h (0-360), s (0-100), l (0-100), a (0-1) |
| `HwbColor`   | `hwb`        | h (0-360), w (0-100), b (0-100), a (0-1) |
| `LabColor`   | `lab`        | l (0-100), a, b, alpha (0-1)             |
| `LchColor`   | `lch`        | l (0-100), c, h (0-360), alpha (0-1)     |
| `OklabColor` | `oklab`      | l (0-100), a, b, alpha (0-1)             |
| `OklchColor` | `oklch`      | l (0-100), c, h (0-360), a (0-1)         |
| `XyzColor`   | `xyz-*`      | x, y, z, alpha (0-1 или `null`)          |

`XyzColor` хранит точку белого. Конструктор по умолчанию использует `XyzWhitePoint::D65`.
Преобразования в XYZ D50 задают `XyzWhitePoint::D50`.

## Шкалы каналов и соглашения

`RgbColor` хранит нормализованные каналы sRGB. Значению `1.0` соответствует `255`, поэтому канал
`128` из legacy-пространства `rgb` в Sass передаётся в `RgbColor` как `128.0 / 255.0`.
У альфы своя шкала 0–1. При расчётах вне цветового охвата каналы RGB могут быть отрицательными
или превышать единицу. `LiteralParser` нормализует каналы из hex и имён цветов, а
`LiteralSerializer` округляет нормализованные каналы до целых байтов при выводе в hex.

`SpaceRouter::convertChannels()` принимает и возвращает три числовые координаты в указанных ниже шкалах. Альфу передавайте отдельно.

| Имя пространства | Порядок и шкала каналов |
| --- | --- |
| `srgb`, `srgb-linear`, `display-p3`, `display-p3-linear`, `a98-rgb`, `prophoto-rgb`, `rec2020` | R, G, B на шкале 0–1 |
| `xyz-d50`, `xyz-d65`, `xyz` | X, Y, Z относительно точки белого с Y = 1. `xyz` — синоним `xyz-d65`. |
| `lab`, `lch` | Светлота на шкале 0–100, затем a/b или хрома и оттенок в градусах |
| `oklab`, `oklch` | Светлота на шкале 0–1, затем a/b или хрома и оттенок в градусах |
| `hsl`, `hwb` | Оттенок в градусах, затем два процентных канала на шкале 0–100 |

Объекты `OklabColor` и `OklchColor` хранят светлоту на шкале 0–100. Одна и та же светлота
передаётся в числовой маршрут как `0.625`, а в конструктор объекта как `62.5`. В CSS ей
соответствуют `oklch(62.5% 0.15 55)` и `oklch(0.625 0.15 55)`. В CSS 100%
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
- `LiteralParser` и `LiteralSerializer` переводят hex и именованные цвета в `RgbColor` и обратно.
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

Lab, LCh и ProPhoto RGB используют D50. sRGB, Display P3, A98 RGB, Rec. 2020, OKLab и OKLCh используют D65.
При переходе между пространствами с разными точками белого маршрутизатор адаптирует координаты XYZ.
`xyzToRgb()` выбирает преобразование по свойству `whitePoint` и использует альфу объекта.

```php
use Bugo\Iris\Converters\SpaceConverter;
use Bugo\Iris\Spaces\RgbColor;

$converter = new SpaceConverter();
$rgb       = new RgbColor(0.2, 0.4, 0.7, 0.375);
$xyzD50    = $converter->rgbToXyzD50($rgb);
$xyzD65    = $converter->xyzD50ToXyzD65($xyzD50);
$restored  = $converter->xyzToRgb($xyzD65);        // альфа равна 0.375
```

`xyzD50ToRgb()` и `xyzD65ToRgb()` интерпретируют координаты в пространстве, указанном в имени метода.
Каждый метод преобразования XYZ в RGB принимает необязательный аргумент `opacity` для переопределения альфы.
Для пропущенной альфы свойство `$xyz->alpha` содержит `null`, а `getAlpha()` возвращает
числовое значение `0.0`. Адаптация точки белого сохраняет исходную альфу и использует ноль для
пропущенных координат в матричном расчёте. Перед интерполяцией пропуски можно считать из
`getChannels()` и `alpha` исходного объекта, чтобы перенести их в аналогичные каналы.
`CssSerializer` использует сохранённую точку белого и выводит пропуски как `none`.

### Допуски при преобразовании

Преобразования используют числа с плавающей точкой. Сравнивайте координаты в одном пространстве и на
одной шкале с допуском, подходящим для операции. Тесты обратного преобразования через Lab, LCh, OKLab,
OKLCh и XYZ используют абсолютный допуск `1e-6` на нормализованный канал sRGB. Для проверочного
полупрозрачного цвета в цепочке sRGB → XYZ D50 → XYZ D65 → sRGB допуск составляет `1e-8`.
Эти пороги относятся к конкретным тестовым примерам. Если оба оттенка заданы, сравнивайте их по
кратчайшему угловому расстоянию по окружности. Hex-вывод округляет каналы до байтов, и тесты
сравнивают его как точную строку. [Тесты конверсии](https://github.com/dragomano/iris/blob/main/tests/Feature/ColorContractRegressionTest.php)

### Маршрутизация по имени пространства

```php
use Bugo\Iris\Exceptions\UnsupportedColorSpace;
use Bugo\Iris\SpaceRouter;

$router = new SpaceRouter();

[$r, $g, $b] = $router->convertChannels('display-p3', 'srgb', 1.0, 0.0, 0.0);
// Приблизительно [1.0931, -0.2267, -0.1501].

try {
    $rgba = $router->convertToRgba('display-p3', 1.0, 0.5, 0.0, 1.0);
    echo $rgba->r; // примерно 1.0740 на нормализованной шкале sRGB
} catch (UnsupportedColorSpace $e) {
    // неизвестное цветовое пространство
}

$xyz = $router->convertToXyzD65('rec2020', 0.4, 0.3, 0.2);
echo $xyz->y;
```

`convertChannels()` возвращает три числа в [указанных выше шкалах](#шкалы-каналов-и-соглашения).
Метод сохраняет расширенный диапазон RGB и возвращает исходные координаты при преобразовании
пространства в себя. `convertToRgba()` возвращает `RgbColor` с переданной альфой. Для прямого входа
`srgb` метод ограничивает каналы диапазоном 0–1. Преобразование из другого пространства может дать
каналы sRGB вне этого диапазона, как в примере с Display P3.

### Манипуляции с цветом

```php
use Bugo\Iris\Converters\ModelConverter;
use Bugo\Iris\Manipulators\LegacyManipulator;
use Bugo\Iris\Spaces\RgbColor;

$manipulator = new LegacyManipulator();
$model       = new ModelConverter();
$color       = new RgbColor(r: 0.784, g: 0.392, b: 0.196, a: 1.0);

$gray      = $manipulator->grayscale($model->rgbToHslColor($color));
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

Показанные типизированные методы принимают `premultiplied: true` для интерполяции альфы по правилам CSS.
`Serializer` вычисляет `color-mix()` через `mixInSpace()`, который использует премультиплицированную альфу.
В полярных пространствах оттенок интерполируется отдельно.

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

$parser     = new LiteralParser();
$serializer = new LiteralSerializer();

$rgbFromHex  = $parser->toRgb('#ff8000');
$rgbFromName = $parser->toRgb('tomato');

echo $serializer->serialize(new RgbColor(r: 1.0, g: 0.0, b: 0.0, a: 1.0));   // 'red'
echo $serializer->serialize(new RgbColor(r: 1.0, g: 0.502, b: 0.0, a: 1.0)); // '#ff8000'
```

### Режимы CSS-вывода

`Serializer::serialize($value, $outputHexColors)` принимает строку с CSS-цветом. Оба режима приводят
hex к нижнему регистру и сокращают до эквивалентного `#rgb` или `#rgba`, если это возможно. При `false`
остальные строки возвращаются в исходном виде. При `true` Iris также переводит поддерживаемые
вычисляемые функции в hex на основе sRGB. Пропущенные компоненты заменяются нулём, каналы
ограничиваются диапазоном от 0 до 255 и округляются до байтов, а альфа добавляется, если её байт
меньше 255. Выражения, которые нужно вычислить позже, например `rgb(var(--channels))`, и
неподдерживаемые цветовые профили передаются как есть. Если парсер распознаёт функцию и считает
её аргументы ошибочными, результатом будет `#000`.

```php
use Bugo\Iris\Serializers\Serializer;

$serializer = new Serializer();

echo $serializer->serialize('#AABBCC', false);           // '#abc'
echo $serializer->serialize('rgb(255, 128, 0)', true);  // '#ff8000'
echo $serializer->serialize('rgb(255, 128, 0)', false); // 'rgb(255, 128, 0)'
echo $serializer->serialize('rgb(var(--channels))', true); // 'rgb(var(--channels))'
echo $serializer->serialize('rgb(100% 0% 0% / none)', true); // '#f000'
```

`CssSerializer::toCss($color, $useHex = false)` записывает типизированный цвет в виде CSS-функции.
Он выводит `none` для пропущенных координат и пропущенной альфы XYZ, сохраняет дробную альфу и
опускает её при полной непрозрачности. В `rgb()` заданные каналы RGB ограничиваются диапазоном
от 0 до 255 и округляются до байтов.

```php
use Bugo\Iris\Serializers\CssSerializer;
use Bugo\Iris\Spaces\HslColor;
use Bugo\Iris\Spaces\LabColor;
use Bugo\Iris\Spaces\LchColor;
use Bugo\Iris\Spaces\OklabColor;
use Bugo\Iris\Spaces\OklchColor;
use Bugo\Iris\Spaces\RgbColor;
use Bugo\Iris\Spaces\XyzColor;
use Bugo\Iris\Spaces\XyzWhitePoint;

$serializer = new CssSerializer();
$oklch      = new OklchColor(l: 70.0, c: 0.15, h: 55.0, a: 1.0);

echo $serializer->toCss($oklch);       // 'oklch(70% 0.15 55)'
echo $serializer->toCss($oklch, true); // 'oklch(70% 0.15 55)'

$hsl   = new HslColor(h: 30.0, s: 100.0, l: 50.0, a: 0.8);
$lab   = new LabColor(l: 50.0, a: 20.0, b: -30.0, alpha: 1.0);
$lch   = new LchColor(l: 70.0, c: 30.0, h: 180.0, alpha: 1.0);
$oklab = new OklabColor(l: 50.0, a: 0.1, b: -0.05, alpha: 1.0);
$xyz   = new XyzColor(x: 0.9505, y: 1.0, z: 1.0890);
$d50   = new XyzColor(0.5, null, 0.2, alpha: null, whitePoint: XyzWhitePoint::D50);
$rgb   = new RgbColor(1.0, null, 0.5, 0.998);

echo $serializer->toCss($hsl);   // 'hsl(30 100% 50% / 0.80)'
echo $serializer->toCss($lab);   // 'lab(50% 20 -30)'
echo $serializer->toCss($lch);   // 'lch(70% 30 180)'
echo $serializer->toCss($oklab); // 'oklab(50% 0.1 -0.05)'
echo $serializer->toCss($xyz);   // 'color(xyz-d65 0.9505 1 1.089)'
echo $serializer->toCss($d50);   // 'color(xyz-d50 0.5 none 0.2 / none)'
echo $serializer->toCss($rgb);   // 'rgb(255 none 128 / 0.998)'
echo $serializer->toCss($rgb, true); // '#ff0080fe'
```

`toCss($color, useHex: true)` выбирает hex только для `RgbColor` по тем же правилам, что и `toHex()`.
Оба метода выводят полный `#rrggbb` или `#rrggbbaa` в зависимости от округлённого байта альфы и
подставляют ноль вместо пропущенных каналов RGB. Для остальных пространств сохраняется запись
в виде функции. Чтобы использовать `toHex()`, сначала преобразуйте цвет в `RgbColor`. Если перед
выводом в hex нужно привести цвет к целевому охвату, используйте `GamutMapper`.

`LiteralSerializer::serialize($rgb)` предпочитает подходящее имя цвета, если альфа, ограниченная
диапазоном 0–1, отличается от `1.0` менее чем на `1e-5`. В остальных случаях он выводит полный hex.
Когда разница достигает допуска, в hex добавляется байт альфы, даже если этот байт округляется до `ff`.

### Интеграция с Sass

При создании `RgbColor` делите каналы legacy RGB из Sass на `255`, а при возврате на байтовую
шкалу умножайте на `255`. `LiteralParser::toRgb()` уже возвращает нормализованные каналы.
При передаче типизированной светлоты OKLab/OKLCh в числовой маршрут делите её на `100`.
Способ вывода зависит от того, ожидает ли потребитель исходное CSS-выражение, функцию из
типизированного цвета, именованный цвет или hex. Правила Sass и форматирование оставляйте в адаптере
компилятора.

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

### Операции над числовыми RGB-каналами

`SrgbManipulator` изменяет переданные каналы на шкале 0–1. Для операции в линейном свете
сначала преобразуйте каналы через `SpaceConverter::linSrgb()`.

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

Типизированные классы цветов реализуют `Bugo\Iris\Contracts\ColorValueInterface`.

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

- `SpaceRouter` выбрасывает `UnsupportedColorSpace` для неизвестного пространства, а `GamutMapper` использует его для неподдерживаемой цели.
- `GamutMapper` выбрасывает `InvalidColorChannel` для координат OKLCh, которые не являются конечными числами.
- `Serializer` возвращает строки по правилам раздела [«Режимы CSS-вывода»](#режимы-css-вывода). `InvalidColorFormat` доступен как тип исключения.

## Сравнение с другими реализациями

Смотрите файл [comparisons_results.md](https://github.com/dragomano/iris/blob/main/comparisons_results.md) для просмотра результатов.

## Полезные ссылки

* https://www.w3.org/TR/css-color-4/
* https://github.com/w3c/csswg-drafts/blob/main/css-color-4/conversions.js
* https://github.com/color-js/color.js/tree/main/src/spaces
