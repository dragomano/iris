# Iris

![PHP](https://img.shields.io/badge/PHP-^8.2-blue.svg?style=flat)
[![Coverage Status](https://coveralls.io/repos/github/dragomano/iris/badge.svg?branch=main)](https://coveralls.io/github/dragomano/iris?branch=main)

[По-русски](README.ru.md)

**Color space conversions, serialization, and operations for legacy and modern CSS colors.**

Named after Iris, the goddess of the rainbow in Greek mythology.

## Installation

```bash
composer require bugo/iris
```

## Color spaces

Iris supports the legacy CSS spaces and the modern color spaces used by `lab()`, `lch()`, `oklab()`, `oklch()`, and `color(...)`.
The table gives reference scales for typed color objects. Color coordinates can be `null` for CSS `none`.
Alpha defaults to `1.0`. Among the typed colors, only `XyzColor` accepts `null` for alpha.

| Class        | Space     | Channels                                 |
|--------------|-----------|------------------------------------------|
| `RgbColor`   | `rgb`     | r, g, b (0-1), a (0-1)                   |
| `HslColor`   | `hsl`     | h (0-360), s (0-100), l (0-100), a (0-1) |
| `HwbColor`   | `hwb`     | h (0-360), w (0-100), b (0-100), a (0-1) |
| `LabColor`   | `lab`     | l (0-100), a, b, alpha (0-1)             |
| `LchColor`   | `lch`     | l (0-100), c, h (0-360), alpha (0-1)     |
| `OklabColor` | `oklab`   | l (0-100), a, b, alpha (0-1)             |
| `OklchColor` | `oklch`   | l (0-100), c, h (0-360), a (0-1)         |
| `XyzColor`   | `xyz-*`   | x, y, z, alpha (0-1 or `null`)           |

`XyzColor` carries a white point. Its constructor defaults to `XyzWhitePoint::D65`.
Conversions to XYZ D50 select `XyzWhitePoint::D50`.

## Channel scales and conventions

`RgbColor` stores normalized sRGB. Each channel uses the scale where `1.0` corresponds to `255`,
so a Sass legacy `rgb` channel of `128` becomes `128.0 / 255.0` when constructing a `RgbColor`.
Alpha uses its own 0–1 scale. Negative RGB channels and channels above 1 are valid in extended-gamut
calculations. `LiteralParser` normalizes hex and named colors at input, and `LiteralSerializer`
quantizes the normalized channels when producing a hex literal.

`SpaceRouter::convertChannels()` accepts and returns three numeric coordinates in the following scales. Carry alpha separately.

| Space name | Channel order and scale |
| --- | --- |
| `srgb`, `srgb-linear`, `display-p3`, `display-p3-linear`, `a98-rgb`, `prophoto-rgb`, `rec2020` | R, G, B on the 0–1 reference scale |
| `xyz-d50`, `xyz-d65`, `xyz` | X, Y, Z relative to a white point with Y = 1. `xyz` is a synonym for `xyz-d65`. |
| `lab`, `lch` | Lightness on the 0–100 scale, then native a/b or chroma and hue in degrees |
| `oklab`, `oklch` | Lightness on the 0–1 scale, then native a/b or chroma and hue in degrees |
| `hsl`, `hwb` | Hue in degrees, then two percentages on the 0–100 scale |

Typed `OklabColor` and `OklchColor` use 0–100 lightness. Pass `0.625` to the numeric router or
`62.5` to either typed constructor for the same lightness. In CSS, `oklch(62.5% 0.15 55)` and
`oklch(0.625 0.15 55)` use that same lightness. For CSS percentages, 100% corresponds
to 125 on the Lab a/b axes, 150 for LCh chroma, and 0.4 on the OKLab a/b axes or for OKLCh chroma.
The low-level `SpaceConverter::hslToRgb()` and `hwbToRgb()` accept percentages as fractions,
so pass `0.5` for 50%.

For extended HSL, use `SpaceRouter::convertChannels('srgb', 'hsl', ...)` or
`SpaceConverter::srgbToHsl()`. They follow the tested Dart Sass behavior, including the 180° hue
rotation for negative intermediate saturation. At exactly 0% or 100% lightness the numeric HSL
result has zero hue and saturation. `ModelConverter::rgbToHslColor()` uses its legacy policy,
retaining the calculated hue with zero saturation outside the 0–100 lightness range.

## When to use what

- `SpaceConverter`: typed color math and direct conversions between concrete spaces.
- `SpaceRouter`: convert numeric channels between named spaces or return a typed `RgbColor` or `XyzColor`.
- `Serializer`: normalize CSS color strings and optionally convert supported functions to hex.
- `CssSerializer`: serialize typed color objects back to CSS functions.
- `LiteralParser` and `LiteralSerializer`: convert hex and named colors to or from `RgbColor`.
- `LegacyManipulator`, `PerceptualManipulator`, `SrgbManipulator`: adjust, mix, and transform colors at different abstraction levels.

## Usage

### Creating color objects

```php
use Bugo\Iris\Spaces\HslColor;
use Bugo\Iris\Spaces\OklchColor;
use Bugo\Iris\Spaces\RgbColor;

$red   = new RgbColor(r: 1.0, g: 0.0, b: 0.0, a: 1.0);
$green = new HslColor(h: 120.0, s: 100.0, l: 50.0, a: 1.0);
$blue  = new OklchColor(l: 45.2, c: 0.313, h: 264.1, a: 1.0);
```

### Converting between color spaces

```php
use Bugo\Iris\Converters\SpaceConverter;
use Bugo\Iris\Spaces\RgbColor;

$converter = new SpaceConverter();
$rgb       = new RgbColor(r: 1.0, g: 0.5, b: 0.0, a: 1.0);

// RGB -> OKLCh object
$oklch = $converter->rgbToOklch($rgb);
echo $oklch->l; // ~73 on the 0-100 lightness scale
echo $oklch->h; // ~53

// RGB -> XYZ D65 object
$xyz = $converter->rgbToXyzD65($rgb);
echo $xyz->x;

// HSL channels -> RGB channels (returns [r, g, b] as normalized floats)
[$r, $g, $b] = $converter->hslToRgb(30.0, 1.0, 0.5);

// sRGB channels -> XYZ D65 object
$xyzFromChannels = $converter->srgbToXyzD65(1.0, 0.5, 0.0);
```

Lab, LCh, and ProPhoto RGB use D50. sRGB, Display P3, A98 RGB, Rec. 2020, OKLab, and OKLCh use D65.
The router adapts XYZ coordinates when the source and target use different white points. For typed XYZ,
`xyzToRgb()` selects the conversion from the object's `whitePoint` and uses its alpha.

```php
use Bugo\Iris\Converters\SpaceConverter;
use Bugo\Iris\Spaces\RgbColor;

$converter = new SpaceConverter();
$rgb       = new RgbColor(0.2, 0.4, 0.7, 0.375);
$xyzD50    = $converter->rgbToXyzD50($rgb);
$xyzD65    = $converter->xyzD50ToXyzD65($xyzD50);
$restored  = $converter->xyzToRgb($xyzD65);        // alpha is 0.375
```

`xyzD50ToRgb()` and `xyzD65ToRgb()` interpret coordinates in the space named by the method.
Each XYZ-to-RGB method accepts an optional `opacity` override. For XYZ with a missing alpha,
`$xyz->alpha` is `null` and `getAlpha()` returns the effective numeric value `0.0`.
White-point adaptation preserves the raw alpha and uses zero for missing XYZ coordinates in
the matrix calculation. For interpolation, capture missing components from the source
`getChannels()` and `alpha` before converting so they can be carried to analogous channels.
`CssSerializer` uses the stored white point and emits missing components as `none`.

### Conversion tolerances

Color conversions use floating-point arithmetic. Compare coordinates in the same space and scale with
a tolerance suited to the operation. The round-trip fixtures use an absolute tolerance of `1e-6` per
normalized sRGB channel through Lab, LCh, OKLab, OKLCh, and XYZ, and `1e-8` for the translucent
sRGB → XYZ D50 → XYZ D65 → sRGB fixture. These thresholds apply to those fixtures.
Compare defined hues by the shortest angular distance around 360°. Hex output quantizes channels to bytes
and is checked as an exact string. [Conversion tests](https://github.com/dragomano/iris/blob/main/tests/Feature/ColorContractRegressionTest.php)

### Routing by space name

```php
use Bugo\Iris\Exceptions\UnsupportedColorSpace;
use Bugo\Iris\SpaceRouter;

$router = new SpaceRouter();

[$r, $g, $b] = $router->convertChannels('display-p3', 'srgb', 1.0, 0.0, 0.0);
// Approximately [1.0931, -0.2267, -0.1501].

try {
    $rgba = $router->convertToRgba('display-p3', 1.0, 0.5, 0.0, 1.0);
    echo $rgba->r; // approximately 1.0740 on the normalized sRGB scale
} catch (UnsupportedColorSpace $e) {
    // unknown color space
}

$xyz = $router->convertToXyzD65('rec2020', 0.4, 0.3, 0.2);
echo $xyz->y;
```

`convertChannels()` returns three numeric channels using the [scales above](#channel-scales-and-conventions).
It preserves extended-range RGB and returns identical-space inputs verbatim. `convertToRgba()` returns
a `RgbColor` with the supplied alpha. Its direct `srgb` input is clamped to 0–1. Conversions from other
spaces can produce extended-range sRGB channels, as the Display P3 example shows.

### Color manipulations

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

### Gamut mapping

`GamutMapper` maps colors into sRGB or Display P3 using channel clipping or CSS Color 4 Local MINDE.

```php
use Bugo\Iris\Operations\GamutMapper;
use Bugo\Iris\Spaces\OklchColor;

$mapper = new GamutMapper();
$oklch  = new OklchColor(l: 70.0, c: 0.35, h: 30.0, a: 1.0);

$clipped = $mapper->clip($oklch);
$mapped  = $mapper->localMinde($oklch, target: 'display-p3');
```

Both methods accept and return `OklchColor` and preserve alpha. The default target is `'srgb'`.
Use `SpaceRouter::convertChannels()` to obtain RGB channels in the target space. Divide the OKLCh lightness by `100` when passing it to the router.

### CSS `color-mix()` interpolation

`ColorMixResolver` implements CSS Color Level 4 interpolation rules, including `none` channel handling and all four hue interpolation methods.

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

If one side uses `null` for a channel, the other side wins instead of interpolating. If both sides are `null`, the result stays `null`.

The typed mixing methods above accept `premultiplied: true` for CSS-style alpha interpolation.
`Serializer` resolves `color-mix()` through `mixInSpace()`, which uses premultiplied alpha.
Hue is interpolated separately in polar spaces.

### Hex encoding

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

### Parsing CSS color literals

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

### CSS output modes

`Serializer::serialize($value, $outputHexColors)` accepts a CSS color string. Both modes normalize
hex literals to lowercase and use the shortest equivalent form (`#rgb` or `#rgba` when possible).
With `false`, other input is returned as supplied. With `true`, Iris also converts supported,
computable functions to sRGB hex. It treats missing components as zero, clamps and rounds channels
to bytes, and includes the alpha byte when it rounds below 255. Deferred expressions such as
`rgb(var(--channels))` and unsupported color profiles pass through. Inputs classified as invalid
by the functional parser return `#000`.

```php
use Bugo\Iris\Serializers\Serializer;

$serializer = new Serializer();

echo $serializer->serialize('#AABBCC', false);          // '#abc'
echo $serializer->serialize('rgb(255, 128, 0)', true); // '#ff8000'
echo $serializer->serialize('rgb(255, 128, 0)', false); // 'rgb(255, 128, 0)'
echo $serializer->serialize('rgb(var(--channels))', true); // 'rgb(var(--channels))'
echo $serializer->serialize('rgb(100% 0% 0% / none)', true); // '#f000'
```

`CssSerializer::toCss($color, $useHex = false)` writes a CSS function for a typed color. It emits
`none` for missing coordinates and missing XYZ alpha, preserves fractional alpha, and omits the
alpha component at full opacity. In `rgb()`, present RGB channels are clamped and rounded to bytes.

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

`toCss($color, useHex: true)` selects hex only for `RgbColor` and uses the same policy as `toHex()`.
Both return full-length `#rrggbb` or `#rrggbbaa` according to the rounded alpha byte and use zero for
missing RGB channels. Other typed spaces keep their functional notation. Convert them to `RgbColor`
first to use `toHex()`. Use `GamutMapper` before hex output when you need explicit gamut mapping.

`LiteralSerializer::serialize($rgb)` prefers a matching color name when the clamped alpha differs
from `1.0` by less than `1e-5`. Otherwise it writes full-length hex. When the difference reaches
that tolerance, the hex includes an alpha byte even if it rounds to `ff`.

### Integrating with Sass

Scale legacy Sass RGB channels by `1 / 255` when creating a `RgbColor` and multiply them by `255`
when returning to a byte-scale API. `LiteralParser::toRgb()` already returns normalized channels.
Divide typed OKLab/OKLCh lightness by `100` when passing it to the numeric router. Choose the output API
according to whether the consumer needs an unchanged CSS expression, a typed CSS function, a named
literal, or hex. Keep Sass-specific behavior and formatting in the compiler adapter.

### Model conversion

```php
use Bugo\Iris\Converters\ModelConverter;
use Bugo\Iris\Spaces\RgbColor;

$converter = new ModelConverter();
$rgb       = new RgbColor(r: 1.0, g: 0.5, b: 0.0, a: 1.0);
$hsl       = $converter->rgbToHslColor($rgb);
$rgbBack   = $converter->hslToRgbColor($hsl);
```

### Perceptual manipulations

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

### Numeric RGB manipulations

`SrgbManipulator` adjusts the supplied channels on the 0–1 scale. Use `SpaceConverter::linSrgb()`
first if the operation should work in linear light.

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

### Wide-gamut color spaces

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

### Polar math utilities

```php
use Bugo\Iris\Operations\PolarMath;

$math = new PolarMath();

[$a, $b] = $math->toCartesian(chroma: 0.2, hue: 55.0);
$radians = $math->toRadians(180.0); // pi
```

### Named colors

```php
use Bugo\Iris\NamedColors;

$tomatoRgb = NamedColors::NAMED_RGB['tomato']; // [255.0, 99.0, 71.0]
$redRgb    = NamedColors::NAMED_RGB['red'];    // [255.0, 0.0, 0.0]

$hex = NamedColors::toHex('tomato');      // '#ff6347'
$hex = NamedColors::toHex('transparent'); // '#00000000'

NamedColors::isNamedColor('tomato'); // true
$names = NamedColors::getNames();
```

`NamedColors::NAMED_RGB` stores byte-like channel values, mirroring the CSS named color table.
Use `LiteralParser::toRgb()` to get a normalized `RgbColor` from a name.

### ColorValueInterface

The typed color classes implement `Bugo\Iris\Contracts\ColorValueInterface`.

```php
use Bugo\Iris\Contracts\ColorValueInterface;
use Bugo\Iris\Spaces\OklchColor;

function describeColor(ColorValueInterface $color): string
{
    return sprintf(
        'Space: %s, channels: [%s], alpha: %s',
        $color->getSpace(),
        implode(', ', $color->getChannels()),
        $color->getAlpha(),
    );
}

echo describeColor(new OklchColor(l: 70.0, c: 0.15, h: 55.0, a: 1.0));
```

## Exceptions

```php
use Bugo\Iris\Exceptions\IrisException;
use Bugo\Iris\Exceptions\InvalidColorChannel;
use Bugo\Iris\Exceptions\InvalidColorFormat;
use Bugo\Iris\Exceptions\UnsupportedColorSpace;
```

All exceptions extend `IrisException`, which extends `\RuntimeException`.

- `SpaceRouter` throws `UnsupportedColorSpace` for unknown spaces. `GamutMapper` uses the same exception for unsupported targets.
- `GamutMapper` throws `InvalidColorChannel` for non-finite OKLCh coordinates.
- `Serializer` uses the string results described under [CSS output modes](#css-output-modes). `InvalidColorFormat` is available as an exception type.

## Comparison with other implementations

See [comparisons_results.md](https://github.com/dragomano/iris/blob/main/comparisons_results.md) for the results.

## Useful links

* https://www.w3.org/TR/css-color-4/
* https://github.com/w3c/csswg-drafts/blob/main/css-color-4/conversions.js
* https://github.com/color-js/color.js/tree/main/src/spaces
