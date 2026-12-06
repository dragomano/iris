<?php

declare(strict_types=1);

namespace Bugo\Iris\Operations;

use Bugo\Iris\Converters\SpaceConverter;
use Bugo\Iris\Exceptions\InvalidColorChannel;
use Bugo\Iris\Exceptions\UnsupportedColorSpace;
use Bugo\Iris\SpaceRouter;
use Bugo\Iris\Spaces\OklchColor;

use function is_finite;
use function max;
use function sqrt;

final readonly class GamutMapper
{
    private const LOCAL_MINDE_JND = 0.02;

    private const LOCAL_MINDE_EPSILON = 0.0001;

    private const RGB_EPSILON = 1e-12;

    private SpaceRouter $router;

    public function __construct(private SpaceConverter $converter = new SpaceConverter())
    {
        $this->router = new SpaceRouter($converter);
    }

    public function clip(OklchColor $oklch, string $target = 'srgb'): OklchColor
    {
        $channels = $this->router->convertChannels('oklch', $target, ...$this->oklchCoordinates($oklch, $target));

        return $this->isInGamut($channels) ? $oklch : $this->toOklch($target, $this->clipRgb($channels), $oklch->a);
    }

    public function localMinde(OklchColor $oklch, string $target = 'srgb'): OklchColor
    {
        [$lightness, $maxChroma, $hue] = $this->oklchCoordinates($oklch, $target);

        if ($lightness >= 1.0) {
            return new OklchColor(100.0, 0.0, null, $oklch->a);
        }

        if ($lightness <= 0.0) {
            return new OklchColor(0.0, 0.0, null, $oklch->a);
        }

        $current = $this->router->convertChannels('oklch', $target, $lightness, $maxChroma, $hue);
        if ($this->isInGamut($current)) {
            return $oklch;
        }

        $clipped = $this->clipRgb($current);
        if ($this->deltaEOk($target, $current, $clipped) < self::LOCAL_MINDE_JND) {
            return $this->toOklch($target, $clipped, $oklch->a);
        }

        $minChroma  = 0.0;
        $minInGamut = true;

        while ($maxChroma - $minChroma > self::LOCAL_MINDE_EPSILON) {
            $chroma  = $minChroma + (($maxChroma - $minChroma) / 2.0);
            $current = $this->router->convertChannels('oklch', $target, $lightness, $chroma, $hue);

            if ($minInGamut && $this->isInGamut($current)) {
                $minChroma = $chroma;

                continue;
            }

            $clipped = $this->clipRgb($current);
            $deltaE  = $this->deltaEOk($target, $current, $clipped);

            if ($deltaE < self::LOCAL_MINDE_JND) {
                if (self::LOCAL_MINDE_JND - $deltaE < self::LOCAL_MINDE_EPSILON) {
                    break;
                }

                $minInGamut = false;
                $minChroma  = $chroma;

                continue;
            }

            $maxChroma = $chroma;
        }

        return $this->toOklch($target, $clipped, $oklch->a);
    }

    /** @return array{float, float, float} */
    private function oklchCoordinates(OklchColor $color, string $target): array
    {
        if ($target !== 'srgb' && $target !== 'display-p3') {
            throw new UnsupportedColorSpace($target);
        }

        $lightness = $color->lValue();
        $chroma    = $color->cValue();
        $hue       = $color->hValue();

        if (! is_finite($lightness) || ! is_finite($chroma) || ! is_finite($hue)) {
            throw new InvalidColorChannel('Gamut mapping requires finite OKLCh channels.');
        }

        return [$lightness / 100.0, max(0.0, $chroma), $this->converter->normalizeHue($hue)];
    }

    /** @param array{float, float, float} $channels */
    private function isInGamut(array $channels): bool
    {
        foreach ($channels as $channel) {
            if ($channel >= -self::RGB_EPSILON && $channel <= 1.0 + self::RGB_EPSILON) {
                continue;
            }

            return false;
        }

        return true;
    }

    /**
     * @param array{float, float, float} $channels
     * @return array{float, float, float}
     */
    private function clipRgb(array $channels): array
    {
        return [
            $this->converter->clamp($channels[0], 1.0),
            $this->converter->clamp($channels[1], 1.0),
            $this->converter->clamp($channels[2], 1.0),
        ];
    }

    /**
     * @param array{float, float, float} $current
     * @param array{float, float, float} $clipped
     */
    private function deltaEOk(string $space, array $current, array $clipped): float
    {
        [$l1, $a1, $b1] = $this->router->convertChannels($space, 'oklab', ...$current);
        [$l2, $a2, $b2] = $this->router->convertChannels($space, 'oklab', ...$clipped);

        return sqrt(($l1 - $l2) ** 2 + ($a1 - $a2) ** 2 + ($b1 - $b2) ** 2);
    }

    /** @param array{float, float, float} $channels */
    private function toOklch(string $space, array $channels, float $alpha): OklchColor
    {
        [$lightness, $chroma, $hue] = $this->router->convertChannels($space, 'oklch', ...$channels);

        return new OklchColor($lightness * 100.0, $chroma, $hue, $alpha);
    }
}
