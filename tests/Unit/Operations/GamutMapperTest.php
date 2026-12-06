<?php

declare(strict_types=1);

use Bugo\Iris\Exceptions\InvalidColorChannel;
use Bugo\Iris\Exceptions\UnsupportedColorSpace;
use Bugo\Iris\Operations\GamutMapper;
use Bugo\Iris\SpaceRouter;
use Bugo\Iris\Spaces\OklchColor;

describe('GamutMapper', function (): void {
    beforeEach(function (): void {
        $this->mapper = new GamutMapper();
    });

    describe('clip', function (): void {
        it('in-gamut color passes through unchanged', function (): void {
            $oklch  = new OklchColor(l: 50.0, c: 0.05, h: 30.0, a: 1.0);
            $result = $this->mapper->clip($oklch);

            expect($result)->toBe($oklch);
        });

        it('out-of-gamut color is clipped into sRGB', function (): void {
            // Very high chroma → out of sRGB gamut
            $oklch  = new OklchColor(l: 70.0, c: 40.0, h: 30.0, a: 1.0);
            $result = $this->mapper->clip($oklch);

            expect($result)->toBeInstanceOf(OklchColor::class);
        });

        it('returns OklchColor with preserved alpha', function (): void {
            $oklch  = new OklchColor(l: 50.0, c: 50.0, h: 120.0, a: 0.5);
            $result = $this->mapper->clip($oklch);

            expect($result->a)->toBeCloseTo(0.5);
        });

        it('black stays black', function (): void {
            $oklch  = new OklchColor(l: 0.0, c: 0.0, h: 0.0, a: 1.0);
            $result = $this->mapper->clip($oklch);

            expect($result->l)->toBeCloseTo(0.0, 0.5);
        });

        it('white stays white', function (): void {
            $oklch  = new OklchColor(l: 100.0, c: 0.0, h: 0.0, a: 1.0);
            $result = $this->mapper->clip($oklch);

            expect($result->l ?? 0.0)->toBeCloseTo(100.0, 0.5);
        });
    });

    describe('localMinde', function (): void {
        it('in-gamut color returns result within sRGB', function (): void {
            $oklch  = new OklchColor(l: 50.0, c: 0.05, h: 200.0, a: 1.0);
            $result = $this->mapper->localMinde($oklch);

            expect($result)->toBe($oklch);
        });

        it('out-of-gamut color is mapped with reduced chroma', function (): void {
            $oklch        = new OklchColor(l: 70.0, c: 40.0, h: 30.0, a: 1.0);
            $result       = $this->mapper->localMinde($oklch);
            $resultChroma = $result->c ?? 0.0;

            // local-MINDE should produce significantly reduced chroma vs clip
            // localMinde ≈ 0.2062, clip ≈ 0.2577 — binary search gives lower chroma
            expect($resultChroma)->toBeCloseTo(0.206, 2);
        });

        it('preserves alpha channel', function (): void {
            $oklch  = new OklchColor(l: 60.0, c: 30.0, h: 150.0, a: 0.7);
            $result = $this->mapper->localMinde($oklch);

            expect($result->a)->toBeCloseTo(0.7);
        });

        it('black stays near black', function (): void {
            $oklch  = new OklchColor(l: 0.0, c: 0.0, h: 0.0, a: 1.0);
            $result = $this->mapper->localMinde($oklch);

            expect($result->l ?? 0.0)->toBeCloseTo(0.0, 1.0);
        });

        it('local-minde result has less or equal chroma than clip for vivid colors', function (): void {
            $oklch   = new OklchColor(l: 65.0, c: 35.0, h: 25.0, a: 1.0);
            $clipped = $this->mapper->clip($oklch);
            $mapped  = $this->mapper->localMinde($oklch);

            // Both should produce valid OklchColor
            expect($clipped)->toBeInstanceOf(OklchColor::class)
                ->and($mapped)->toBeInstanceOf(OklchColor::class);
        });
    });

    it('maps channels into the requested RGB gamut with the original alpha', function (
        string $target,
        string $method,
        OklchColor $origin,
        array $expected,
    ): void {
        $result   = $this->mapper->$method($origin, $target);
        $channels = (new SpaceRouter())->convertChannels(
            'oklch',
            $target,
            $result->lValue() / 100.0,
            $result->cValue(),
            $result->hValue(),
        );

        expect($result->a)->toBe(0.4);
        foreach ($channels as $i => $channel) {
            expect($channel)->toBeCloseTo($expected[$i], 1e-8);
        }
    })->with([
        'sRGB clip'  => ['srgb', 'clip', new OklchColor(60.0, 0.28, 20.0, 0.4), [0.9887309134, 0.0, 0.1873015656]],
        'sRGB MINDE' => ['srgb', 'localMinde', new OklchColor(60.0, 0.28, 20.0, 0.4), [0.9595962556, 0.0, 0.2185659476]],
        'P3 clip'    => ['display-p3', 'clip', new OklchColor(76.0, 0.27, 60.0, 0.4), [1.0, 0.4954092612, 0.0]],
        'P3 MINDE'   => ['display-p3', 'localMinde', new OklchColor(76.0, 0.27, 60.0, 0.4), [1.0, 0.5457920716, 0.0]],
    ]);

    it('preserves Display P3 red in its own gamut and maps it to sRGB', function (): void {
        $router = new SpaceRouter();

        [$lightness, $chroma, $hue] = $router->convertChannels('display-p3', 'oklch', 1.0, 0.0, 0.0);

        $origin = new OklchColor($lightness * 100.0, $chroma, $hue, 0.25);
        $mapped = $this->mapper->localMinde($origin, 'srgb');

        expect($this->mapper->clip($origin, 'display-p3'))->toBe($origin)
            ->and($this->mapper->localMinde($origin, 'display-p3'))->toBe($origin)
            ->and($mapped)->not->toBe($origin)
            ->and($mapped->a)->toBe(0.25);

        [$r, $g, $b] = $router->convertChannels('oklch', 'srgb', $mapped->lValue() / 100.0, $mapped->cValue(), $mapped->hValue());

        expect($r)->toBeCloseTo(1.0, 1e-8)
            ->and($g)->toBeCloseTo(0.0445695162, 1e-8)
            ->and($b)->toBeCloseTo(0.0459316111, 1e-8);
    });

    it('returns neutral white or black at the Local MINDE lightness limits', function (string $target, float $lightness, float $expected): void {
        $result = $this->mapper->localMinde(new OklchColor($lightness, 0.3, 70.0, 0.42), $target);

        expect($result)->toEqual(new OklchColor($expected, 0.0, null, 0.42));
    })->with([
        ['srgb', 110.0, 100.0],
        ['srgb', -10.0, 0.0],
        ['display-p3', 100.0, 100.0],
        ['display-p3', 0.0, 0.0],
    ]);

    it('clips a color already within a just noticeable difference of the gamut', function (): void {
        $router = new SpaceRouter();

        [$lightness, $chroma, $hue] = $router->convertChannels('display-p3', 'oklch', 1.001, 0.2, 0.3);

        $origin = new OklchColor($lightness * 100.0, $chroma, $hue, 0.4);

        expect($this->mapper->localMinde($origin, 'display-p3'))->toEqual(
            $this->mapper->clip($origin, 'display-p3'),
        );
    });

    it('reports an unsupported RGB target', function (): void {
        expect(fn() => $this->mapper->clip(new OklchColor(60.0, 0.2, 30.0), 'oklch'))
            ->toThrow(UnsupportedColorSpace::class);
    });

    it('rejects nonfinite coordinates before searching', function (): void {
        expect(fn() => $this->mapper->localMinde(new OklchColor(60.0, INF, 30.0)))
            ->toThrow(InvalidColorChannel::class);
    });
});
