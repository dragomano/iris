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

| Class        | Space     | Channels                                 |
|--------------|-----------|------------------------------------------|
| `RgbColor`   | `rgb`     | r, g, b (0-1), a (0-1)                   |
| `HslColor`   | `hsl`     | h (0-360), s (0-100), l (0-100), a (0-1) |
| `HwbColor`   | `hwb`     | h (0-360), w (0-100), b (0-100), a (0-1) |
| `LabColor`   | `lab`     | l (0-100), a, b, alpha (0-1)             |
| `LchColor`   | `lch`     | l (0-100), c, h (0-360), alpha (0-1)     |
| `OklabColor` | `oklab`   | l (0-100), a, b, alpha (0-1)             |
| `OklchColor` | `oklch`   | l (0-100), c, h (0-360), a (0-1)         |
| `XyzColor`   | `xyz-*`   | x, y, z, alpha (0-1 or `null`)            |

`XyzColor` carries a white point. Its constructor defaults to `XyzWhitePoint::D65`.
Conversions to XYZ D50 select `XyzWhitePoint::D50`.

## Channel scales and conventions

`RgbColor` stores normalized sRGB. Each channel uses the scale where `1.0` corresponds to `255`,
so a Sass legacy `rgb` channel of `128` becomes `128.0 / 255.0` when constructing a `RgbColor`.
Alpha uses its own 0–1 scale. Negative RGB channels and channels above 1 are valid in extended-gamut
calculations. `LiteralParser` normalizes hex and named colors at input, and `LiteralSerializer`
quantizes the normalized channels when producing a hex literal.

Use the following scales on both sides of `SpaceRouter::convertChannels()`.

| Space name | Channel order and scale |
| --- | --- |
| `srgb`, `srgb-linear`, `display-p3`, `display-p3-linear`, `a98-rgb`, `prophoto-rgb`, `rec2020` | R, G, B on the 0–1 reference scale |
| `xyz-d50`, `xyz-d65`, `xyz` | X, Y, Z relative to a white point with Y = 1. `xyz` is a synonym for `xyz-d65`. |
| `lab`, `lch` | Lightness on the 0–100 scale, then native a/b or chroma and hue in degrees |
| `oklab`, `oklch` | Lightness on the 0–1 scale, then native a/b or chroma and hue in degrees |
| `hsl`, `hwb` | Hue in degrees, then two percentages on the 0–100 scale |

Typed `OklabColor` and `OklchColor` use 0–100 lightness. Pass `0.625` to the numeric router or
`62.5` to either typed constructor for the same lightness. For CSS percentages, 100% corresponds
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
- `LiteralConverter` and `LiteralSerializer`: convert hex and named colors to or from `RgbColor`.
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

Use `xyzToRgb()` to convert a typed XYZ color using its stored white point and alpha.

```php
$rgb = new RgbColor(0.2, 0.4, 0.7, 0.375);
$xyzD50 = $converter->rgbToXyzD50($rgb);
$xyzD65 = $converter->xyzD50ToXyzD65($xyzD50);
$restored = $converter->xyzToRgb($xyzD65); // alpha is 0.375
```

`xyzD50ToRgb()` and `xyzD65ToRgb()` interpret coordinates in the space named by the method.
Each XYZ-to-RGB method accepts an optional alpha override. For XYZ with a missing alpha,
`$xyz->alpha` is `null` and `getAlpha()` returns the effective numeric value `0.0`.
White-point adaptation preserves the raw alpha and uses zero for missing XYZ coordinates in
the matrix calculation. For interpolation, capture missing components from the source
`getChannels()` and `alpha` before converting so they can be carried to analogous channels.
`CssSerializer` uses the stored white point and emits missing components as `none`.

The `*Channels*` methods are the low-level channel API. Methods that accept color objects such as `RgbColor` or `OklchColor` remain object-oriented entry points; both operate on the same normalized sRGB channels, so `rgbToOklch()` and `oklchToRgb()` round-trip exactly.

### Routing by space name

```php
use Bugo\Iris\SpaceRouter;
use Bugo\Iris\Exceptions\UnsupportedColorSpace;

$router = new SpaceRouter();

[$r, $g, $b] = $router->convertChannels('display-p3', 'srgb', 1.0, 0.0, 0.0);
// Approximately [1.0931, -0.2267, -0.1501].

try {
    $rgba = $router->convertToRgba('display-p3', 1.0, 0.5, 0.0, 1.0);
    echo $rgba->r; // normalized 0-1
} catch (UnsupportedColorSpace $e) {
    // unknown color space
}

$xyz = $router->convertToXyzD65('rec2020', 0.4, 0.3, 0.2);
echo $xyz->y;
```

`convertChannels()` returns three numeric channels using the [scales above](#channel-scales-and-conventions).
It preserves extended-range RGB and returns identical-space inputs verbatim.

### Color manipulations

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

Every `mix*()` method takes an optional `$premultiplied` flag. Per CSS Color Level 4, interpolation should
happen in premultiplied form when alpha differs between the two colors; the hue channel of cylindrical
spaces is never premultiplied. `Serializer` enables the flag when resolving `color-mix()`.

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

$converter  = new LiteralParser();
$serializer = new LiteralSerializer();

$rgbFromHex  = $converter->toRgb('#ff8000');
$rgbFromName = $converter->toRgb('tomato');

echo $serializer->serialize(new RgbColor(r: 1.0, g: 0.0, b: 0.0, a: 1.0));   // 'red'
echo $serializer->serialize(new RgbColor(r: 1.0, g: 0.502, b: 0.0, a: 1.0)); // '#ff8000'
```

### `Serializer` vs `CssSerializer`

Use `Serializer` when the input is already a CSS string and you want normalization or optional hex conversion.

```php
use Bugo\Iris\Serializers\Serializer;

$serializer = new Serializer();

echo $serializer->serialize('#AABBCC', false);          // '#abc'
echo $serializer->serialize('rgb(255, 128, 0)', true); // '#ff8000'
echo $serializer->serialize('rgb(255, 128, 0)', false); // 'rgb(255, 128, 0)'
```

Use `CssSerializer` when the input is a typed color object and you want a CSS function string.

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
echo $serializer->toCss($oklch, true); // still serialized as a CSS color string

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

CSS function output preserves `none` and fractional alpha. For example, `new HslColor(30, null, 50, 0.003)` produces `hsl(30 none 50% / 0.003)`. `rgb()` uses byte-rounded RGB channels.

- `CssSerializer::toHex()` emits `#rrggbb` or `#rrggbbaa` based on the rounded alpha byte.
- `LiteralSerializer` prefers a matching name for colors with alpha within `0.00001` of full opacity, otherwise it emits full-length hex. Translucent colors outside this tolerance include the alpha byte.
- `Serializer` shortens hex to `#rgb` or `#rgba` when possible, including after opt-in conversion from a CSS function.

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

### Linear RGB manipulations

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

All `Spaces/*` classes implement `Bugo\Iris\Contracts\ColorValueInterface`.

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

- `UnsupportedColorSpace`: unknown space passed to `SpaceRouter` or other string-based conversion entry points.
- `InvalidColorFormat`: malformed CSS color literals, unsupported function syntax, or invalid serialization input.
- `InvalidColorChannel`: out-of-domain or malformed channel values for APIs that validate channel content.

## Comparison with other implementations

See [comparisons_results.md](comparisons_results.md) for the results.

## Useful links

* https://www.w3.org/TR/css-color-4/
* https://github.com/w3c/csswg-drafts/blob/main/css-color-4/conversions.js
* https://github.com/color-js/color.js/tree/main/src/spaces
