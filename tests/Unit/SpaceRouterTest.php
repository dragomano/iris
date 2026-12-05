<?php

declare(strict_types=1);

use Bugo\Iris\Exceptions\UnsupportedColorSpace;
use Bugo\Iris\SpaceRouter;
use Bugo\Iris\Spaces\RgbColor;
use Bugo\Iris\Spaces\XyzColor;

describe('SpaceRouter', function (): void {
    beforeEach(function (): void {
        $this->router = new SpaceRouter();
    });

    describe('convertChannels', function (): void {
        it('converts from and back to sRGB for :dataset', function (string $space, array $reference): void {
            $srgb     = [118.0 / 255.0, 84.0 / 255.0, 205.0 / 255.0];
            $result   = $this->router->convertChannels('srgb', $space, ...$srgb);
            $restored = $this->router->convertChannels($space, 'srgb', ...$reference);

            expect($result[0])->toBeCloseTo($reference[0], 1e-8)
                ->and($result[1])->toBeCloseTo($reference[1], 1e-8)
                ->and($result[2])->toBeCloseTo($reference[2], 1e-8)
                ->and($restored[0])->toBeCloseTo($srgb[0], 1e-8)
                ->and($restored[1])->toBeCloseTo($srgb[1], 1e-8)
                ->and($restored[2])->toBeCloseTo($srgb[2], 1e-8);
        })->with([
            // Dart Sass 1.108.2, color.to-space(#7654cd, $space), with OK lightness as a fraction.
            'srgb-linear'       => ['srgb-linear', [0.18116424425, 0.08865558629, 0.61049557081]],
            'display-p3'        => ['display-p3', [0.44264451056, 0.33490455990, 0.77688153321]],
            'display-p3-linear' => ['display-p3-linear', [0.16474043924, 0.09172633707, 0.56538158298]],
            'xyz-d65'           => ['xyz-d65', [0.21659503867, 0.14599937208, 0.59436500511]],
            'xyz-d50'           => ['xyz-d50', [0.20049409603, 0.14087197211, 0.44708381288]],
            'a98-rgb'           => ['a98-rgb', [0.42815117602, 0.33228801475, 0.78609506365]],
            'prophoto-rgb'      => ['prophoto-rgb', [0.42127917287, 0.29700223927, 0.71146824381]],
            'rec2020'           => ['rec2020', [0.47709550162, 0.38467386686, 0.78393169316]],
            'lab'               => ['lab', [44.35772389400, 36.04790479076, -58.98589914833]],
            'lch'               => ['lch', [44.35772389400, 69.12877648375, 301.43024909076]],
            'oklab'             => ['oklab', [0.54432373949, 0.06816654914, -0.16567028009]],
            'oklch'             => ['oklch', [0.54432373949, 0.17914608599, 292.36516335435]],
            'hsl'               => ['hsl', [256.85950413223, 54.75113122172, 56.66666666667]],
            'hwb'               => ['hwb', [256.85950413223, 32.94117647059, 19.60784313725]],
        ]);

        it('preserves channels exactly for the same space or XYZ aliases', function (): void {
            expect($this->router->convertChannels('srgb', 'srgb', -0.2, 1.25, 0.4))->toBe([-0.2, 1.25, 0.4])
                ->and($this->router->convertChannels('hsl', 'hsl', 720.0, 25.0, 150.0))->toBe([720.0, 25.0, 150.0])
                ->and($this->router->convertChannels('xyz', 'xyz-d65', 0.2, -0.5, 1.2))->toBe([0.2, -0.5, 1.2])
                ->and($this->router->convertChannels('xyz-d65', 'xyz', 0.2, -0.5, 1.2))->toBe([0.2, -0.5, 1.2]);
        });

        it('reports an unknown source or destination even for an identity conversion', function (): void {
            expect(fn() => $this->router->convertChannels('source', 'srgb', 0.0, 0.0, 0.0))
                ->toThrow(UnsupportedColorSpace::class, 'Unsupported color space: "source".')
                ->and(fn() => $this->router->convertChannels('srgb', 'target', 0.0, 0.0, 0.0))
                ->toThrow(UnsupportedColorSpace::class, 'Unsupported color space: "target".')
                ->and(fn() => $this->router->convertChannels('unknown', 'unknown', 0.0, 0.0, 0.0))
                ->toThrow(UnsupportedColorSpace::class);
        });

        it('requires the srgb name for normalized RGB channels', function (): void {
            expect(fn() => $this->router->convertChannels('rgb', 'hsl', 51.0, 128.0, 255.0))
                ->toThrow(UnsupportedColorSpace::class, 'Unsupported color space: "rgb".');
        });

        it('keeps negative and greater-than-unit channels when converting between RGB gamuts', function (): void {
            $srgb   = $this->router->convertChannels('display-p3', 'srgb', 1.0, 0.0, 0.0);
            $linear = $this->router->convertChannels('display-p3', 'srgb-linear', 1.0, 0.0, 0.0);
            $p3     = $this->router->convertChannels('srgb', 'display-p3', 1.0930663624, -0.2267419736, -0.1501345809);

            expect($srgb[0])->toBeCloseTo(1.0930663624, 1e-9)
                ->and($srgb[1])->toBeCloseTo(-0.2267419736, 1e-9)
                ->and($srgb[2])->toBeCloseTo(-0.1501345809, 1e-9)
                ->and($linear[0])->toBeCloseTo(1.22494017628, 1e-9)
                ->and($linear[1])->toBeCloseTo(-0.04205695471, 1e-9)
                ->and($linear[2])->toBeCloseTo(-0.01963755459, 1e-9)
                ->and($p3[0])->toBeCloseTo(1.0, 1e-9)
                ->and($p3[1])->toBeCloseTo(0.0, 1e-9)
                ->and($p3[2])->toBeCloseTo(0.0, 1e-9);
        });

        it('uses the transfer curve directly for Display P3 and its linear variant', function (): void {
            $linear  = $this->router->convertChannels('display-p3', 'display-p3-linear', 0.0, 0.04045, -1.0);
            $encoded = $this->router->convertChannels('display-p3-linear', 'display-p3', 0.0, 0.0031308, -1.0);

            expect($linear[0])->toBe(0.0)
                ->and($linear[1])->toBeCloseTo(0.0031308049535603713, 1e-14)
                ->and($linear[2])->toBeCloseTo(-1.0, 1e-14)
                ->and($encoded[0])->toBe(0.0)
                ->and($encoded[1])->toBeCloseTo(0.040449936, 1e-14)
                ->and($encoded[2])->toBeCloseTo(-1.0, 1e-14);
        });

        it('transforms between D50 spaces and adapts to D65 only when needed', function (): void {
            $d50 = $this->router->convertChannels('prophoto-rgb', 'xyz-d50', 1.0, 0.0, 0.0);
            $lab = $this->router->convertChannels('xyz-d50', 'lab', 0.20049409603, 0.14087197211, 0.44708381288);
            $d65 = $this->router->convertChannels('xyz-d50', 'xyz', 0.20049409603, 0.14087197211, 0.44708381288);

            expect($d50[0])->toBeCloseTo(0.79776664490, 1e-12)
                ->and($d50[1])->toBeCloseTo(0.28807482882, 1e-12)
                ->and($d50[2])->toBe(0.0)
                ->and($lab[0])->toBeCloseTo(44.35772389400, 1e-8)
                ->and($lab[1])->toBeCloseTo(36.04790479076, 1e-8)
                ->and($lab[2])->toBeCloseTo(-58.98589914833, 1e-8)
                ->and($d65[0])->toBeCloseTo(0.21659503867, 1e-8)
                ->and($d65[1])->toBeCloseTo(0.14599937208, 1e-8)
                ->and($d65[2])->toBeCloseTo(0.59436500511, 1e-8);
        });

        it('keeps out-of-gamut HSL and HWB channels in both directions', function (): void {
            $hsl     = $this->router->convertChannels('srgb', 'hsl', -0.3, -0.2, -0.1);
            $hwb     = $this->router->convertChannels('srgb', 'hwb', -0.3, -0.2, -0.1);
            $fromHsl = $this->router->convertChannels('hsl', 'srgb', 30.0, 50.0, -20.0);
            $fromHwb = $this->router->convertChannels('hwb', 'srgb', 210.0, -30.0, 110.0);

            expect($hsl[0])->toBeCloseTo(30.0, 1e-8)
                ->and($hsl[1])->toBeCloseTo(50.0, 1e-8)
                ->and($hsl[2])->toBeCloseTo(-20.0, 1e-8)
                ->and($hwb[0])->toBeCloseTo(210.0, 1e-8)
                ->and($hwb[1])->toBeCloseTo(-30.0, 1e-8)
                ->and($hwb[2])->toBeCloseTo(110.0, 1e-8);

            foreach ([$fromHsl, $fromHwb] as $channels) {
                expect($channels[0])->toBeCloseTo(-0.3, 1e-8)
                    ->and($channels[1])->toBeCloseTo(-0.2, 1e-8)
                    ->and($channels[2])->toBeCloseTo(-0.1, 1e-8);
            }
        });

        it('matches Dart Sass for out-of-gamut RGB at singular HSL lightness', function (array $srgb, float $lightness, float $gray): void {
            $hsl = $this->router->convertChannels('srgb', 'hsl', ...$srgb);

            expect($hsl)->toBe([0.0, 0.0, $lightness])
                ->and($this->router->convertChannels('hsl', 'srgb', ...$hsl))->toBe([$gray, $gray, $gray]);
        })->with([
            'zero lightness' => [[-0.25, 0.0, 0.25], 0.0, 0.0],
            'full lightness' => [[0.75, 1.0, 1.25], 100.0, 1.0],
        ]);

        it('matches Dart Sass for extended HSL lightness away from the singularities', function (array $srgb, array $reference): void {
            // Dart Sass 1.108.2, color.to-space(color(srgb ...), hsl).
            $hsl    = $this->router->convertChannels('srgb', 'hsl', ...$srgb);
            $result = $this->router->convertChannels('hsl', 'srgb', ...$hsl);

            expect($hsl[0])->toBeCloseTo($reference[0], 1e-8)
                ->and($hsl[1])->toBeCloseTo($reference[1], 1e-8)
                ->and($hsl[2])->toBeCloseTo($reference[2], 1e-8)
                ->and($result[0])->toBeCloseTo($srgb[0], 1e-8)
                ->and($result[1])->toBeCloseTo($srgb[1], 1e-8)
                ->and($result[2])->toBeCloseTo($srgb[2], 1e-8);
        })->with([
            'below zero'              => [[-0.3, -0.2, -0.1], [30.0, 50.0, -20.0]],
            'above one hundred'       => [[1.1, 1.2, 1.3], [30.0, 50.0, 120.0]],
            'just above zero'         => [[-0.25, 0.0, 0.25000762939453125], [210.00045775668707, 6553700.0, 0.0003814697265625]],
            'just below one hundred' => [[0.75, 1.0, 1.24999237060546875], [209.9995422293431, 6553500.0, 99.99961853027344]],
        ]);

        it('uses zero hue and saturation for an achromatic HSL result', function (): void {
            expect($this->router->convertChannels('srgb', 'hsl', 0.5, 0.5, 0.5))->toBe([0.0, 0.0, 50.0]);
        });

        it('routes HSL through XYZ to a wide gamut and back', function (): void {
            $p3  = $this->router->convertChannels('hsl', 'display-p3', 616.85950413223, 54.75113122172, 56.66666666667);
            $hsl = $this->router->convertChannels('display-p3', 'hsl', 0.44264451056, 0.33490455990, 0.77688153321);

            expect($p3[0])->toBeCloseTo(0.44264451056, 1e-8)
                ->and($p3[1])->toBeCloseTo(0.33490455990, 1e-8)
                ->and($p3[2])->toBeCloseTo(0.77688153321, 1e-8)
                ->and($hsl[0])->toBeCloseTo(256.85950413223, 1e-8)
                ->and($hsl[1])->toBeCloseTo(54.75113122172, 1e-8)
                ->and($hsl[2])->toBeCloseTo(56.66666666667, 1e-8);
        });
    });

    it('converts srgb(1.0, 0.0, 0.0) to rgba red', function (): void {
        $rgb = $this->router->convertToRgba('srgb', 1.0, 0.0, 0.0, 1.0);

        expect(round($rgb->r, 4))->toBe(1.0)
            ->and(round($rgb->g, 4))->toBe(0.0)
            ->and(round($rgb->b, 4))->toBe(0.0)
            ->and($rgb->a)->toBe(1.0);
    });

    it('converts srgb(0.0, 1.0, 0.0) to rgba green', function (): void {
        $rgb = $this->router->convertToRgba('srgb', 0.0, 1.0, 0.0, 1.0);

        expect(round($rgb->r, 4))->toBe(0.0)
            ->and(round($rgb->g, 4))->toBe(1.0)
            ->and(round($rgb->b, 4))->toBe(0.0);
    });

    it('converts srgb(0.0, 0.0, 1.0) to rgba blue', function (): void {
        $rgb = $this->router->convertToRgba('srgb', 0.0, 0.0, 1.0, 1.0);

        expect(round($rgb->r, 4))->toBe(0.0)
            ->and(round($rgb->g, 4))->toBe(0.0)
            ->and(round($rgb->b, 4))->toBe(1.0);
    });

    it('converts srgb-linear to rgba', function (): void {
        // linear(1.0, 0.0, 0.0) -> srgb red ≈ 1.0
        $rgb = $this->router->convertToRgba('srgb-linear', 1.0, 0.0, 0.0, 1.0);

        expect(round($rgb->r, 2))->toBe(1.0)
            ->and(round($rgb->g, 2))->toBe(0.0)
            ->and(round($rgb->b, 2))->toBe(0.0);
    });

    it('converts xyz-d65 to rgba', function (): void {
        // XYZ D65 of white: x≈0.9505, y≈1.0, z≈1.089
        $rgb = $this->router->convertToRgba('xyz-d65', 0.9505, 1.0, 1.0890, 1.0);

        expect($rgb->r)->toBeGreaterThan(0.9)
            ->and($rgb->g)->toBeGreaterThan(0.9)
            ->and($rgb->b)->toBeGreaterThan(0.9);
    });

    it('throws UnsupportedColorSpace for unknown space', function (): void {
        expect(fn() => $this->router->convertToRgba('hsl', 0.0, 100.0, 50.0, 1.0))
            ->toThrow(UnsupportedColorSpace::class);
    });

    it('throws UnsupportedColorSpace for completely unknown space name', function (): void {
        expect(fn() => $this->router->convertToRgba('unknown-space', 0.0, 0.0, 0.0, 1.0))
            ->toThrow(UnsupportedColorSpace::class);
    });

    it('convertToXyzD65 for srgb produces correct xyz', function (): void {
        // srgb red (1,0,0) -> XYZ D65: x≈0.4124, y≈0.2126, z≈0.0193
        $xyz = $this->router->convertToXyzD65('srgb', 1.0, 0.0, 0.0);

        expect($xyz->x)->toBeGreaterThan(0.40)
            ->and($xyz->x)->toBeLessThan(0.42)
            ->and($xyz->y)->toBeGreaterThan(0.21)
            ->and($xyz->y)->toBeLessThan(0.22)
            ->and($xyz->z)->toBeGreaterThan(0.01)
            ->and($xyz->z)->toBeLessThan(0.03);
    });

    it('convertToXyzD65 throws UnsupportedColorSpace for unknown space', function (): void {
        expect(fn() => $this->router->convertToXyzD65('unknown', 0.0, 0.0, 0.0))
            ->toThrow(UnsupportedColorSpace::class);
    });

    it('converts srgb white (1, 1, 1) to white RgbColor', function (): void {
        $result = $this->router->convertToRgba('srgb', 1.0, 1.0, 1.0, 1.0);

        expect($result)->toBeInstanceOf(RgbColor::class)
            ->and($result->r)->toBeCloseTo(1.0, 0.00001)
            ->and($result->g)->toBeCloseTo(1.0, 0.00001)
            ->and($result->b)->toBeCloseTo(1.0, 0.00001);
    });

    it('converts srgb black (0, 0, 0) to black RgbColor', function (): void {
        $result = $this->router->convertToRgba('srgb', 0.0, 0.0, 0.0, 1.0);

        expect($result)->toBeInstanceOf(RgbColor::class)
            ->and($result->r)->toBeCloseTo(0.0, 0.00001)
            ->and($result->g)->toBeCloseTo(0.0, 0.00001)
            ->and($result->b)->toBeCloseTo(0.0, 0.00001);
    });

    it('clamps srgb channel above 1 to 1', function (): void {
        $result = $this->router->convertToRgba('srgb', 1.5, 0.0, 0.0, 1.0);

        expect($result)->toBeInstanceOf(RgbColor::class)
            ->and($result->r)->toBeCloseTo(1.0, 0.00001);
    });

    it('converts srgb-linear white to RgbColor white', function (): void {
        $result = $this->router->convertToRgba('srgb-linear', 1.0, 1.0, 1.0, 1.0);

        expect($result)->toBeInstanceOf(RgbColor::class)
            ->and($result->r)->toBeCloseTo(1.0, 0.001)
            ->and($result->g)->toBeCloseTo(1.0, 0.001)
            ->and($result->b)->toBeCloseTo(1.0, 0.001);
    });

    it('converts xyz black (0, 0, 0) to black RgbColor', function (): void {
        $result = $this->router->convertToRgba('xyz', 0.0, 0.0, 0.0, 1.0);

        expect($result)->toBeInstanceOf(RgbColor::class)
            ->and($result->r)->toBeCloseTo(0.0, 0.0001)
            ->and($result->g)->toBeCloseTo(0.0, 0.0001)
            ->and($result->b)->toBeCloseTo(0.0, 0.0001);
    });

    it('xyz and xyz-d65 produce the same result', function (): void {
        $xyz    = $this->router->convertToRgba('xyz', 0.3, 0.2, 0.1, 1.0);
        $xyzD65 = $this->router->convertToRgba('xyz-d65', 0.3, 0.2, 0.1, 1.0);

        expect($xyz)->toBeInstanceOf(RgbColor::class)
            ->and($xyzD65)->toBeInstanceOf(RgbColor::class)
            ->and($xyz->r)->toBeCloseTo($xyzD65->r, 0.000001)
            ->and($xyz->g)->toBeCloseTo($xyzD65->g, 0.000001)
            ->and($xyz->b)->toBeCloseTo($xyzD65->b, 0.000001);
    });

    it('preserves alpha channel through conversion', function (): void {
        $result = $this->router->convertToRgba('srgb', 1.0, 0.0, 0.0, 0.5);

        expect($result)->toBeInstanceOf(RgbColor::class)
            ->and($result->a)->toBeCloseTo(0.5, 0.00001);
    });

    it('converts display-p3 to RgbColor without error', function (): void {
        $result = $this->router->convertToRgba('display-p3', 0.5, 0.5, 0.5, 1.0);

        expect($result)->toBeInstanceOf(RgbColor::class);
    });

    it('converts display-p3-linear to RgbColor without error', function (): void {
        $result = $this->router->convertToRgba('display-p3-linear', 0.5, 0.5, 0.5, 1.0);

        expect($result)->toBeInstanceOf(RgbColor::class);
    });

    it('converts xyz-d50 to RgbColor without error', function (): void {
        $result = $this->router->convertToRgba('xyz-d50', 0.5, 0.5, 0.5, 1.0);

        expect($result)->toBeInstanceOf(RgbColor::class);
    });

    it('converts a98-rgb to RgbColor without error', function (): void {
        $result = $this->router->convertToRgba('a98-rgb', 0.5, 0.5, 0.5, 1.0);

        expect($result)->toBeInstanceOf(RgbColor::class);
    });

    it('converts prophoto-rgb to RgbColor without error', function (): void {
        $result = $this->router->convertToRgba('prophoto-rgb', 0.5, 0.5, 0.5, 1.0);

        expect($result)->toBeInstanceOf(RgbColor::class);
    });

    it('converts rec2020 to RgbColor without error', function (): void {
        $result = $this->router->convertToRgba('rec2020', 0.5, 0.5, 0.5, 1.0);

        expect($result)->toBeInstanceOf(RgbColor::class);
    });

    it('convertToXyzD65 returns XyzColor passthrough for xyz-d65', function (): void {
        $result = $this->router->convertToXyzD65('xyz-d65', 0.3, 0.2, 0.1);

        expect($result)->toBeInstanceOf(XyzColor::class)
            ->and($result->x)->toBeCloseTo(0.3, 0.000001)
            ->and($result->y)->toBeCloseTo(0.2, 0.000001)
            ->and($result->z)->toBeCloseTo(0.1, 0.000001);
    });

    it('convertToXyzD65 returns XyzColor passthrough for xyz', function (): void {
        $result = $this->router->convertToXyzD65('xyz', 0.3, 0.2, 0.1);

        expect($result)->toBeInstanceOf(XyzColor::class)
            ->and($result->x)->toBeCloseTo(0.3, 0.000001)
            ->and($result->y)->toBeCloseTo(0.2, 0.000001)
            ->and($result->z)->toBeCloseTo(0.1, 0.000001);
    });

    it('convertToXyzD65 produces same result for xyz and xyz-d65', function (): void {
        $xyz    = $this->router->convertToXyzD65('xyz', 0.3, 0.2, 0.1);
        $xyzD65 = $this->router->convertToXyzD65('xyz-d65', 0.3, 0.2, 0.1);

        expect($xyz->x)->toBeCloseTo($xyzD65->x, 0.000001)
            ->and($xyz->y)->toBeCloseTo($xyzD65->y, 0.000001)
            ->and($xyz->z)->toBeCloseTo($xyzD65->z, 0.000001);
    });

    it('convertToXyzD65 maps srgb black to xyz origin', function (): void {
        $result = $this->router->convertToXyzD65('srgb', 0.0, 0.0, 0.0);

        expect($result)->toBeInstanceOf(XyzColor::class)
            ->and($result->x)->toBeCloseTo(0.0, 0.00001)
            ->and($result->y)->toBeCloseTo(0.0, 0.00001)
            ->and($result->z)->toBeCloseTo(0.0, 0.00001);
    });

    it('convertToXyzD65 converts srgb-linear without error', function (): void {
        $result = $this->router->convertToXyzD65('srgb-linear', 0.5, 0.5, 0.5);

        expect($result)->toBeInstanceOf(XyzColor::class);
    });

    it('convertToXyzD65 converts display-p3 without error', function (): void {
        $result = $this->router->convertToXyzD65('display-p3', 0.5, 0.5, 0.5);

        expect($result)->toBeInstanceOf(XyzColor::class);
    });

    it('convertToXyzD65 converts display-p3-linear without error', function (): void {
        $result = $this->router->convertToXyzD65('display-p3-linear', 0.5, 0.5, 0.5);

        expect($result)->toBeInstanceOf(XyzColor::class);
    });

    it('convertToXyzD65 converts a98-rgb without error', function (): void {
        $result = $this->router->convertToXyzD65('a98-rgb', 0.5, 0.5, 0.5);

        expect($result)->toBeInstanceOf(XyzColor::class);
    });

    it('convertToXyzD65 converts rec2020 without error', function (): void {
        $result = $this->router->convertToXyzD65('rec2020', 0.5, 0.5, 0.5);

        expect($result)->toBeInstanceOf(XyzColor::class);
    });

    it('convertToXyzD65 converts xyz-d50 without error', function (): void {
        $result = $this->router->convertToXyzD65('xyz-d50', 0.5, 0.5, 0.5);

        expect($result)->toBeInstanceOf(XyzColor::class);
    });

    it('convertToXyzD65 converts prophoto-rgb without error', function (): void {
        $result = $this->router->convertToXyzD65('prophoto-rgb', 0.5, 0.5, 0.5);

        expect($result)->toBeInstanceOf(XyzColor::class);
    });

    it('convertToXyzD65 converts lab without error', function (): void {
        $result = $this->router->convertToXyzD65('lab', 50.0, 20.0, -10.0);

        expect($result)->toBeInstanceOf(XyzColor::class);
    });

    it('convertToXyzD65 converts lch without error', function (): void {
        $result = $this->router->convertToXyzD65('lch', 50.0, 30.0, 180.0);

        expect($result)->toBeInstanceOf(XyzColor::class);
    });

    it('convertToXyzD65 converts oklab without error', function (): void {
        $result = $this->router->convertToXyzD65('oklab', 0.6, 0.1, -0.05);

        expect($result)->toBeInstanceOf(XyzColor::class);
    });

    it('convertToXyzD65 converts oklch without error', function (): void {
        $result = $this->router->convertToXyzD65('oklch', 0.6, 0.15, 30.0);

        expect($result)->toBeInstanceOf(XyzColor::class);
    });

    it('converts lab to rgba', function (): void {
        // Lab white: L=100, a=0, b=0
        $result = $this->router->convertToRgba('lab', 100.0, 0.0, 0.0, 1.0);

        expect($result)->toBeInstanceOf(RgbColor::class)
            ->and($result->r)->toBeGreaterThan(0.9)
            ->and($result->g)->toBeGreaterThan(0.9)
            ->and($result->b)->toBeGreaterThan(0.9);
    });

    it('converts lch to rgba', function (): void {
        // LCh white: L=100, C=0, H=0
        $result = $this->router->convertToRgba('lch', 100.0, 0.0, 0.0, 1.0);

        expect($result)->toBeInstanceOf(RgbColor::class);
    });

    it('converts oklab to rgba', function (): void {
        // Oklab white: L=1.0, a=0, b=0
        $result = $this->router->convertToRgba('oklab', 1.0, 0.0, 0.0, 1.0);

        expect($result)->toBeInstanceOf(RgbColor::class)
            ->and($result->r)->toBeGreaterThan(0.9)
            ->and($result->g)->toBeGreaterThan(0.9)
            ->and($result->b)->toBeGreaterThan(0.9);
    });

    it('converts oklch to rgba', function (): void {
        // OkLCh white: L=100, C=0, H=0
        $result = $this->router->convertToRgba('oklch', 100.0, 0.0, 0.0, 1.0);

        expect($result)->toBeInstanceOf(RgbColor::class)
            ->and($result->r)->toBeGreaterThan(0.9)
            ->and($result->g)->toBeGreaterThan(0.9)
            ->and($result->b)->toBeGreaterThan(0.9);
    });

    it('converts lab with custom opacity', function (): void {
        $result = $this->router->convertToRgba('lab', 50.0, 25.0, -30.0, 0.5);

        expect($result)->toBeInstanceOf(RgbColor::class)
            ->and($result->a)->toBeCloseTo(0.5, 0.00001);
    });

    it('converts lch with custom opacity', function (): void {
        $result = $this->router->convertToRgba('lch', 50.0, 30.0, 180.0, 0.7);

        expect($result)->toBeInstanceOf(RgbColor::class)
            ->and($result->a)->toBeCloseTo(0.7, 0.00001);
    });

    it('converts oklab with custom opacity', function (): void {
        $result = $this->router->convertToRgba('oklab', 0.6, 0.1, -0.05, 0.8);

        expect($result)->toBeInstanceOf(RgbColor::class)
            ->and($result->a)->toBeCloseTo(0.8, 0.00001);
    });

    it('converts oklch with custom opacity', function (): void {
        $result = $this->router->convertToRgba('oklch', 75.0, 0.15, 30.0, 0.6);

        expect($result)->toBeInstanceOf(RgbColor::class)
            ->and($result->a)->toBeCloseTo(0.6, 0.00001);
    });
});
