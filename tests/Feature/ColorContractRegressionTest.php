<?php

declare(strict_types=1);

use Bugo\Iris\Converters\SpaceConverter;
use Bugo\Iris\Encoders\HexNormalizer;
use Bugo\Iris\LiteralParser;
use Bugo\Iris\Operations\ColorMixResolver;
use Bugo\Iris\Serializers\CssSerializer;
use Bugo\Iris\Serializers\LiteralSerializer;
use Bugo\Iris\Serializers\Serializer;
use Bugo\Iris\SpaceRouter;
use Bugo\Iris\Spaces\HslColor;
use Bugo\Iris\Spaces\HwbColor;
use Bugo\Iris\Spaces\OklabColor;
use Bugo\Iris\Spaces\OklchColor;
use Bugo\Iris\Spaces\RgbColor;
use Bugo\Iris\Spaces\XyzColor;
use Bugo\Iris\Spaces\XyzWhitePoint;

/**
 * Guards the contracts that used to be broken by the byte/normalized channel split:
 * a single RgbColor scale, spec-correct percentage references, premultiplied
 * interpolation, and a closed CssSerializer -> Serializer loop.
 */
describe('CSS Color 4 contract regressions', function (): void {
    beforeEach(function (): void {
        $this->converter         = new SpaceConverter();
        $this->cssSerializer     = new CssSerializer();
        $this->literalSerializer = new LiteralSerializer();
        $this->parser            = new LiteralParser();
        $this->serializer        = new Serializer();
        $this->normalizer        = new HexNormalizer();

        // Serializer::serialize() shortens hex output, CssSerializer::toHex() does not
        $this->referenceHex = function (RgbColor $rgb): string {
            $hex = $this->cssSerializer->toHex($rgb);

            return $this->normalizer->normalize($hex) ?? $hex;
        };
    });

    describe('single RgbColor channel scale', function (): void {
        it('serializes an intermediate color identically through both serializers', function (): void {
            $rgb = new RgbColor(r: 200.0 / 255.0, g: 100.0 / 255.0, b: 50.0 / 255.0, a: 1.0);

            expect($this->cssSerializer->toHex($rgb))->toBe('#c86432')
                ->and($this->literalSerializer->serialize($rgb))->toBe('#c86432')
                ->and($this->cssSerializer->toCss($rgb))->toBe('rgb(200 100 50)');
        });

        it('keeps parser output on the same scale the serializers expect', function (): void {
            $rgb = $this->parser->toRgb('#c86432');

            expect($rgb)->toBeInstanceOf(RgbColor::class)
                ->and($this->cssSerializer->toHex($rgb))->toBe('#c86432')
                ->and($this->literalSerializer->serialize($rgb))->toBe('#c86432');
        });

        it('keeps named color parsing on the normalized scale', function (): void {
            $rgb = $this->parser->toRgb('tomato');

            expect($rgb)->toBeInstanceOf(RgbColor::class)
                ->and($this->cssSerializer->toHex($rgb))->toBe('#ff6347');
        });
    });

    describe('scales at numeric and typed conversion boundaries', function (): void {
        it('uses 0.625 for numeric OK lightness and 62.5 for typed colors', function (): void {
            $router = new SpaceRouter();

            // For neutral OKLab, linear sRGB = L cubed. Encode with the sRGB transfer curve.
            $gray = 0.5312764929972073;
            $rgb  = new RgbColor($gray, $gray, $gray);

            $conversions = [
                $router->convertChannels('oklab', 'srgb', 0.625, 0.0, 0.0),
                $router->convertChannels('oklch', 'srgb', 0.625, 0.0, 0.0),
                $this->converter->oklabToRgb(new OklabColor(62.5, 0.0, 0.0))->getChannels(),
                $this->converter->oklchToRgb(new OklchColor(62.5, 0.0, 0.0))->getChannels(),
            ];

            foreach ($conversions as [$red, $green, $blue]) {
                expect($red)->toBeCloseTo($gray, 1e-10)
                    ->and($green)->toBeCloseTo($gray, 1e-10)
                    ->and($blue)->toBeCloseTo($gray, 1e-10);
            }

            expect($router->convertChannels('srgb', 'oklab', $gray, $gray, $gray)[0])->toBeCloseTo(0.625, 1e-10)
                ->and($router->convertChannels('srgb', 'oklch', $gray, $gray, $gray)[0])->toBeCloseTo(0.625, 1e-10)
                ->and($this->converter->rgbToOklab($rgb)->l)->toBeCloseTo(62.5, 1e-8)
                ->and($this->converter->rgbToOklch($rgb)->l)->toBeCloseTo(62.5, 1e-8);
        });

        it('uses percentages for HSL and HWB routes and fractions for the low-level converter', function (): void {
            $router = new SpaceRouter();

            $conversions = [
                [$router->convertChannels('hsl', 'srgb', 240.0, 60.0, 25.0), 0.4],
                [$this->converter->hslToRgb(240.0, 0.6, 0.25), 0.4],
                [$router->convertChannels('hwb', 'srgb', 240.0, 10.0, 20.0), 0.8],
                [$this->converter->hwbToRgb(240.0, 0.1, 0.2), 0.8],
            ];

            foreach ($conversions as [[$red, $green, $blue], $blueReference]) {
                expect($red)->toBeCloseTo(0.1, 1e-10)
                    ->and($green)->toBeCloseTo(0.1, 1e-10)
                    ->and($blue)->toBeCloseTo($blueReference, 1e-10);
            }
        });
    });

    describe('reference values for color conversion', function (): void {
        it('matches the published XYZ coordinates of #7654cd under D50 and D65', function (): void {
            // CSS Color 4, XYZ spaces: https://www.w3.org/TR/css-color-4/#predefined-xyz
            $rgb = new RgbColor(118.0 / 255.0, 84.0 / 255.0, 205.0 / 255.0);
            $d50 = new XyzColor(0.2004941, 0.140872, 0.4470838);
            $d65 = new XyzColor(0.216595, 0.1459994, 0.594365);

            $conversions = [
                [$this->converter->rgbToXyzD50($rgb), $d50],
                [$this->converter->rgbToXyzD65($rgb), $d65],
                [$this->converter->xyzD65ToXyzD50($d65), $d50],
                [$this->converter->xyzD50ToXyzD65($d50), $d65],
            ];

            foreach ($conversions as [$actual, $reference]) {
                expect($actual->x)->toBeCloseTo($reference->x, 1e-7)
                    ->and($actual->y)->toBeCloseTo($reference->y, 1e-7)
                    ->and($actual->z)->toBeCloseTo($reference->z, 1e-7);
            }
        });

        it('keeps the extended sRGB channels of Display P3 red until hex encoding', function (): void {
            // Dart Sass 1.108.2: color.to-space(color(display-p3 1 0 0), srgb).
            $rgb = (new SpaceRouter())->convertToRgba('display-p3', 1.0, 0.0, 0.0, 1.0);

            expect($rgb->r)->toBeCloseTo(1.0930663624, 1e-9)
                ->and($rgb->g)->toBeCloseTo(-0.2267419736, 1e-9)
                ->and($rgb->b)->toBeCloseTo(-0.1501345809, 1e-9)
                ->and($this->serializer->serialize('color(display-p3 1 0 0)', true))->toBe('#f00');
        });
    });

    describe('XYZ white point and alpha', function (): void {
        it('round-trips translucent sRGB through XYZ D50 and D65', function (): void {
            $rgb = new RgbColor(118.0 / 255.0, 84.0 / 255.0, 205.0 / 255.0, 0.375);
            $d50 = $this->converter->rgbToXyzD50($rgb);
            $d65 = $this->converter->xyzD50ToXyzD65($d50);

            expect($this->converter->rgbToXyzD65($rgb)->alpha)->toBe(0.375)
                ->and($d50->whitePoint)->toBe(XyzWhitePoint::D50)
                ->and($d50->alpha)->toBe(0.375)
                ->and($d65->whitePoint)->toBe(XyzWhitePoint::D65)
                ->and($d65->alpha)->toBe(0.375);

            $restored = [
                $this->converter->xyzToRgb($d50),
                $this->converter->xyzToRgb($d65),
                $this->converter->xyzD50ToRgb($d50),
                $this->converter->xyzD65ToRgb($d65),
            ];

            foreach ($restored as $color) {
                expect($color->r)->toBeCloseTo($rgb->r, 1e-8)
                    ->and($color->g)->toBeCloseTo($rgb->g, 1e-8)
                    ->and($color->b)->toBeCloseTo($rgb->b, 1e-8)
                    ->and($color->a)->toBe(0.375);
            }

            expect($this->converter->xyzToRgb($d50, opacity: 0.0)->a)->toBe(0.0)
                ->and($this->converter->xyzD65ToRgb($d65, opacity: 0.8)->a)->toBe(0.8);
        });

        it('serializes each white point and preserves alpha through CSS to hex', function (): void {
            $rgb = new RgbColor(118.0 / 255.0, 84.0 / 255.0, 205.0 / 255.0, 0.375);
            $d50 = $this->cssSerializer->toCss($this->converter->rgbToXyzD50($rgb));
            $d65 = $this->cssSerializer->toCss($this->converter->rgbToXyzD65($rgb));

            expect($d50)->toStartWith('color(xyz-d50 ')->toEndWith(' / 0.375)')
                ->and($d65)->toStartWith('color(xyz-d65 ')->toEndWith(' / 0.375)')
                ->and($this->serializer->serialize($d50, true))->toBe('#7654cd60')
                ->and($this->serializer->serialize($d65, true))->toBe('#7654cd60');
        });

        it('keeps missing alpha through adaptation and uses zero for missing numeric coordinates', function (): void {
            $input  = new XyzColor(null, 0.2, 0.5, alpha: null, whitePoint: XyzWhitePoint::D50);
            $zeroed = new XyzColor(0.0, 0.2, 0.5, alpha: 0.0, whitePoint: XyzWhitePoint::D50);
            $d65    = $this->converter->xyzD50ToXyzD65($input);
            $d50    = $this->converter->xyzD65ToXyzD50($d65);

            expect($input->alpha)->toBeNull()
                ->and($input->getAlpha())->toBe(0.0)
                ->and($d65->alpha)->toBeNull()
                ->and($d50->alpha)->toBeNull()
                ->and($d65->getChannels())->toBe($this->converter->xyzD50ToXyzD65($zeroed)->getChannels())
                ->and($this->converter->xyzToRgb($d65)->a)->toBe(0.0)
                ->and($this->cssSerializer->toCss($input))->toBe('color(xyz-d50 none 0.2 0.5 / none)')
                ->and($this->cssSerializer->toCss($zeroed))->toBe('color(xyz-d50 0 0.2 0.5 / 0.00)')
                ->and($this->cssSerializer->toCss($d65))->toEndWith(' / none)');
        });

        it('labels XYZ from ProPhoto RGB, Lab, and LCh as D50', function (): void {
            expect($this->converter->linProphotoToXyzD50(1.0, 1.0, 1.0)->getSpace())->toBe('xyz-d50')
                ->and($this->converter->prophotoToXyzD50(1.0, 1.0, 1.0)->getSpace())->toBe('xyz-d50')
                ->and($this->converter->labToXyzD50(100.0, 0.0, 0.0)->getSpace())->toBe('xyz-d50')
                ->and($this->converter->lchToXyzD50(100.0, 0.0, 0.0)->getSpace())->toBe('xyz-d50');
        });

        it('inherits XYZ alpha when converting to perceptual color objects', function (): void {
            $rgb = new RgbColor(0.5, 0.5, 0.5, 0.25);
            $d50 = $this->converter->rgbToXyzD50($rgb);
            $d65 = $this->converter->rgbToXyzD65($rgb);
            $lab = $this->converter->xyzD50ToLab($d50);
            $lch = $this->converter->rgbToLch($rgb);

            expect($lab->alpha)->toBe(0.25)
                ->and($this->converter->labToRgb($lab)->a)->toBe(0.25)
                ->and($this->converter->xyzD50ToLch($d50)->alpha)->toBe(0.25)
                ->and($lch->alpha)->toBe(0.25)
                ->and($this->converter->lchToRgb($lch)->a)->toBe(0.25)
                ->and($this->converter->xyzD65ToOklab($d65)->alpha)->toBe(0.25)
                ->and($this->converter->xyzD65ToOklch($d65)->a)->toBe(0.25)
                ->and($this->converter->oklchToLch(new OklchColor(58.0, 0.14, 42.0, 0.7))->alpha)->toBe(0.7);
        });
    });

    describe('RGB transfer curve boundaries', function (): void {
        // Expected values are calculated from https://www.w3.org/TR/css-color-4/#color-conversion-code.
        it('decodes sRGB and Display P3 at the linear to power curve boundary', function (float $encoded, float $linear): void {
            expect($this->converter->linSrgb($encoded))->toBeCloseTo($linear, 1e-12)
                ->and($this->converter->linP3($encoded))->toBeCloseTo($linear, 1e-12);
        })->with([
            'below'                   => [0.04044, 0.003130030959752322],
            'at'                      => [0.04045, 0.003130804953560371],
            'above, negative channel' => [-0.04046, -0.003131594552688991],
        ]);

        it('encodes sRGB and Display P3 at the linear to power curve boundary', function (float $linear, float $encoded): void {
            expect($this->converter->gamSrgb($linear))->toBeCloseTo($encoded, 1e-12)
                ->and($this->converter->gamP3($linear))->toBeCloseTo($encoded, 1e-12);
        })->with([
            'below'                   => [0.0031307, 0.040448644],
            'at'                      => [0.0031308, 0.040449936],
            'above, negative channel' => [-0.0031309, -0.04045117777859802],
        ]);

        it('decodes ProPhoto RGB around its linear to power curve boundary', function (float $encoded, float $linear): void {
            expect($this->converter->linProphoto($encoded))->toBeCloseTo($linear, 1e-12);
        })->with([
            'below'                   => [0.03124, 0.0019525],
            'at'                      => [0.03125, 0.001953125],
            'above, negative channel' => [-0.03126, -0.001954250143996928],
        ]);

        it('encodes ProPhoto RGB around its linear to power curve boundary', function (float $linear, float $encoded): void {
            expect($this->converter->gamProphoto($linear))->toBeCloseTo($encoded, 1e-12);
        })->with([
            'below'                   => [0.001953, 0.031248],
            'at'                      => [0.001953125, 0.03125],
            'above, negative channel' => [-0.001954, -0.03125777700362376],
        ]);
    });

    describe('achromatic colors and missing components', function (): void {
        it('converts mid-gray to OKLCH with a missing hue', function (): void {
            // Dart Sass 1.108.2: color.to-space(#808080, oklch).
            $channel = 128.0 / 255.0;
            $gray    = $this->converter->rgbToOklch(new RgbColor($channel, $channel, $channel));

            expect($gray->l)->toBeCloseTo(59.9870805622, 1e-7)
                ->and($gray->c)->toBeCloseTo(0.0, 1e-7)
                ->and($gray->h)->toBeNull()
                ->and($this->cssSerializer->toCss($gray))->toEndWith(' none)');
        });

        it('inherits the hue from blue when mixing it with gray in HSL', function (): void {
            // Sass color values: https://sass-lang.com/documentation/values/colors/#missing-channels
            $color = (new ColorMixResolver())->mixHsl(new HslColor(null, 0.0, 50.0), new HslColor(240.0, 100.0, 50.0), 0.5);

            expect($this->cssSerializer->toCss($color))->toBe('hsl(240 50% 50%)');
        });

        it('takes the shorter hue arc across 360 degrees', function (): void {
            $color = (new ColorMixResolver())->mixHsl(new HslColor(350.0, 100.0, 50.0), new HslColor(10.0, 100.0, 50.0), 0.5);

            expect($color->h)->toBeFloat();

            $distanceFromRed = abs(fmod($color->hValue() + 180.0, 360.0) - 180.0);

            expect($distanceFromRed)->toBeCloseTo(0.0, 1e-7);
        });

        it('keeps missing green and alpha in CSS and encodes both as zero in hex', function (): void {
            // Missing components outside interpolation: https://www.w3.org/TR/css-color-4/#missing
            $css = 'color(srgb 1 none 0.5 / none)';

            expect($this->serializer->serialize($css, false))->toBe($css)
                ->and($this->serializer->serialize($css, true))->toBe('#ff008000');
        });
    });

    describe('hex rounding at half a byte', function (): void {
        it('quantizes color channels and alpha at the midpoint and on either side', function (float $alpha, string $hex): void {
            // 127.5 rounds to byte 128 (0x80). Alpha 50% is also exactly 127.5 bytes.
            $rgb = new RgbColor(127.499 / 255.0, 127.5 / 255.0, 127.501 / 255.0, $alpha / 100.0);

            expect($this->serializer->serialize("rgb(127.499 127.5 127.501 / {$alpha}%)", true))->toBe($hex)
                ->and($this->cssSerializer->toHex($rgb))->toBe($hex)
                ->and($this->literalSerializer->serialize($rgb))->toBe($hex);
        })->with([
            'below' => [49.999, '#7f80807f'],
            'at'    => [50.0, '#7f808080'],
            'above' => [50.001, '#7f808080'],
        ]);
    });

    describe('rgbToX and XToRgb are inverse functions', function (): void {
        it('round-trips through every typed conversion pair', function (): void {
            $source = $this->parser->toRgb('#ff8000');

            expect($source)->toBeInstanceOf(RgbColor::class);

            /** @var RgbColor $source */
            $roundTrips = [
                'oklch'  => $this->converter->oklchToRgb($this->converter->rgbToOklch($source)),
                'oklab'  => $this->converter->oklabToRgb($this->converter->rgbToOklab($source)),
                'lab'    => $this->converter->labToRgb($this->converter->rgbToLab($source)),
                'xyzD65' => $this->converter->xyzD65ToRgb($this->converter->rgbToXyzD65($source), 1.0),
                'xyzD50' => $this->converter->xyzD50ToRgb($this->converter->rgbToXyzD50($source), 1.0),
            ];

            foreach ($roundTrips as $restored) {
                expect($restored->rValue())->toBeCloseTo($source->rValue(), 0.000001)
                    ->and($restored->gValue())->toBeCloseTo($source->gValue(), 0.000001)
                    ->and($restored->bValue())->toBeCloseTo($source->bValue(), 0.000001);
            }
        });

        it('round-trips lch while preserving the achromatic hue convention', function (): void {
            $source = $this->parser->toRgb('#4080c0');

            expect($source)->toBeInstanceOf(RgbColor::class);

            /** @var RgbColor $source */
            $restored = $this->converter->lchToRgb($this->converter->rgbToLch($source));

            expect($restored->rValue())->toBeCloseTo($source->rValue(), 0.000001)
                ->and($restored->gValue())->toBeCloseTo($source->gValue(), 0.000001)
                ->and($restored->bValue())->toBeCloseTo($source->bValue(), 0.000001);
        });
    });

    describe('color-mix() agrees across input notations', function (): void {
        it('produces the same result for hex, named and functional inputs', function (): void {
            $spaces = ['srgb', 'srgb-linear', 'hsl', 'oklab', 'oklch', 'lab', 'lch'];

            foreach ($spaces as $space) {
                $fromHex        = $this->serializer->serialize("color-mix(in {$space}, #000000, #ffffff)", true);
                $fromNamed      = $this->serializer->serialize("color-mix(in {$space}, black, white)", true);
                $fromFunctional = $this->serializer->serialize(
                    "color-mix(in {$space}, rgb(0 0 0), rgb(255 255 255))",
                    true,
                );

                expect($fromNamed)->toBe($fromHex)
                    ->and($fromFunctional)->toBe($fromHex);
            }
        });

        it('produces the same result when notations are mixed within one expression', function (): void {
            $expected = $this->serializer->serialize('color-mix(in srgb, red, blue)', true);

            expect($this->serializer->serialize('color-mix(in srgb, #ff0000, #0000ff)', true))->toBe($expected)
                ->and($this->serializer->serialize('color-mix(in srgb, red, #0000ff)', true))->toBe($expected)
                ->and($this->serializer->serialize('color-mix(in srgb, #ff0000, blue)', true))->toBe($expected)
                ->and($this->serializer->serialize('color-mix(in srgb, rgb(255 0 0), blue)', true))->toBe($expected);
        });

        it('matches the low-level channel API for the srgb midpoint', function (): void {
            $reference = ($this->referenceHex)($this->converter->srgbChannelsToRgb(0.5, 0.5, 0.5, 1.0));

            expect($this->serializer->serialize('color-mix(in srgb, black, white)', true))->toBe($reference);
        });

        it('matches the low-level channel API for the oklab midpoint', function (): void {
            $reference = ($this->referenceHex)($this->converter->oklabChannelsToRgb(0.5, 0.0, 0.0, 1.0));

            expect($this->serializer->serialize('color-mix(in oklab, black, white)', true))->toBe($reference)
                ->and($this->serializer->serialize('color-mix(in oklch, black, white)', true))->toBe($reference);
        });

        it('matches the low-level channel API for the lab midpoint', function (): void {
            $reference = ($this->referenceHex)($this->converter->labChannelsToRgb(50.0, 0.0, 0.0, 1.0));

            expect($this->serializer->serialize('color-mix(in lab, black, white)', true))->toBe($reference)
                ->and($this->serializer->serialize('color-mix(in lch, black, white)', true))->toBe($reference);
        });

        it('does not treat a nested channel percentage as the mix weight', function (): void {
            // the 50% inside lab() belongs to the lightness channel, not to the mix weight
            $reference = ($this->referenceHex)($this->converter->labChannelsToRgb(25.0, 0.0, 0.0, 1.0));

            expect($this->serializer->serialize('color-mix(in lab, lab(50% 0 0), lab(0% 0 0))', true))
                ->toBe($reference);
        });
    });

    describe('srgb-linear interpolates in linear light', function (): void {
        it('differs from srgb and matches the linear-light midpoint', function (): void {
            $midpoint = $this->converter->linSrgbChannelsToRgb(
                ($this->converter->linSrgb(1.0) + $this->converter->linSrgb(0.0)) / 2.0,
                0.0,
                ($this->converter->linSrgb(0.0) + $this->converter->linSrgb(1.0)) / 2.0,
                1.0,
            );

            $linear = $this->serializer->serialize('color-mix(in srgb-linear, red, blue)', true);

            expect($linear)->toBe(($this->referenceHex)($midpoint))
                ->and($linear)->not->toBe($this->serializer->serialize('color-mix(in srgb, red, blue)', true));
        });
    });

    describe('percentage channels equal their numeric counterparts', function (): void {
        it('applies the CSS Color 4 percentage reference range per space and channel', function (): void {
            $pairs = [
                ['lab(50% 0 0)', 'lab(50 0 0)'],
                ['lab(50% 50% 0)', 'lab(50 62.5 0)'],
                ['lab(50% 0 -50%)', 'lab(50 0 -62.5)'],
                ['lch(50% 0 0)', 'lch(50 0 0)'],
                ['lch(50 50% 0)', 'lch(50 75 0)'],
                ['oklab(50% 0 0)', 'oklab(0.5 0 0)'],
                ['oklab(0.5 50% 0)', 'oklab(0.5 0.2 0)'],
                ['oklab(0.5 0 -50%)', 'oklab(0.5 0 -0.2)'],
                ['oklch(50% 0 0)', 'oklch(0.5 0 0)'],
                ['oklch(0.5 50% 0)', 'oklch(0.5 0.2 0)'],
            ];

            foreach ($pairs as [$percentForm, $numberForm]) {
                expect($this->serializer->serialize($percentForm, true))
                    ->toBe($this->serializer->serialize($numberForm, true));
            }
        });
    });

    describe('CssSerializer output is readable by Serializer', function (): void {
        it('reparses missing percentage channels and converts alpha at byte precision', function (
            HslColor|HwbColor $color,
            string $expected,
        ): void {
            $css = $this->cssSerializer->toCss($color);

            expect($this->serializer->serialize($css, true))->toBe($expected);
        })->with([
            'HSL without saturation' => [new HslColor(30.0, null, 50.0, 0.003), '#80808001'],
            'HSL without lightness' => [new HslColor(30.0, 100.0, null, 0.998), '#000000fe'],
            'HWB without whiteness' => [new HwbColor(0.0, null, 0.0, 0.003), '#ff000001'],
            'HWB without blackness' => [new HwbColor(0.0, 0.0, null, 0.998), '#ff0000fe'],
        ]);

        it('preserves the hex and named-color policies across serializers', function (
            float $alpha,
            string $typedHex,
            string $literal,
            string $shortHex,
        ): void {
            $rgb = new RgbColor(1.0, 0.0, 0.0, $alpha);

            expect($this->cssSerializer->toCss($rgb, useHex: true))->toBe($typedHex)
                ->and($this->literalSerializer->serialize($rgb))->toBe($literal)
                ->and($this->serializer->serialize($this->cssSerializer->toCss($rgb), true))->toBe($shortHex);
        })->with([
            [1.0, '#ff0000', 'red', '#f00'],
            [0.4, '#ff000066', '#ff000066', '#f006'],
            [0.998, '#ff0000fe', '#ff0000fe', '#ff0000fe'],
            [0.999, '#ff0000', '#ff0000ff', '#f00'],
            [0.999999, '#ff0000', 'red', '#f00'],
        ]);

        it('closes the loop for every modern color space', function (): void {
            $source = $this->parser->toRgb('#ff8000');

            expect($source)->toBeInstanceOf(RgbColor::class);

            /** @var RgbColor $source */
            $colors = [
                $this->converter->rgbToLab($source),
                $this->converter->rgbToLch($source),
                $this->converter->rgbToOklab($source),
                $this->converter->rgbToOklch($source),
            ];

            foreach ($colors as $color) {
                $css = $this->cssSerializer->toCss($color);

                expect($this->serializer->serialize($css, true))->toBe('#ff8000');
            }
        });

        it('emits a percentage lightness for oklab and oklch', function (): void {
            $source = $this->parser->toRgb('#ff8000');

            expect($source)->toBeInstanceOf(RgbColor::class);

            /** @var RgbColor $source */
            expect($this->cssSerializer->toCss($this->converter->rgbToOklab($source)))->toStartWith('oklab(73.1')
                ->and($this->cssSerializer->toCss($this->converter->rgbToOklab($source)))->toContain('%')
                ->and($this->cssSerializer->toCss($this->converter->rgbToOklch($source)))->toContain('%');
        });
    });

    describe('alpha is premultiplied during interpolation', function (): void {
        it('premultiplies srgb channels when alpha differs', function (): void {
            expect($this->serializer->serialize('color-mix(in srgb, rgb(255 0 0 / 0.5), blue)', true))
                ->toBe('#5500aabf');
        });

        it('leaves fully opaque mixes untouched', function (): void {
            expect($this->serializer->serialize('color-mix(in srgb, red, blue)', true))->toBe('#800080');
        });

        it('keeps constant-color transitions unaffected by premultiplication', function (): void {
            // CSS Color 4: premultiplication changes nothing when only alpha differs
            expect($this->serializer->serialize('color-mix(in srgb, rgb(255 0 0 / 1), rgb(255 0 0 / 0))', true))
                ->toBe('#ff000080');
        });
    });
});
