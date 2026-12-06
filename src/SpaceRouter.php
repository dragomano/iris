<?php

declare(strict_types=1);

namespace Bugo\Iris;

use Bugo\Iris\Converters\SpaceConverter;
use Bugo\Iris\Exceptions\UnsupportedColorSpace;
use Bugo\Iris\Spaces\RgbColor;
use Bugo\Iris\Spaces\XyzColor;
use Bugo\Iris\Spaces\XyzWhitePoint;

use function in_array;

final readonly class SpaceRouter
{
    private const SRGB_SPACES = ['srgb', 'srgb-linear', 'hsl', 'hwb'];

    private const D50_SPACES = ['xyz-d50', 'lab', 'lch', 'prophoto-rgb'];

    private const OTHER_D65_SPACES = ['xyz-d65', 'display-p3', 'display-p3-linear', 'a98-rgb', 'rec2020', 'oklab', 'oklch'];

    public function __construct(
        private SpaceConverter $colorSpaceConverter = new SpaceConverter(),
    ) {}

    public function supports(string $space): bool
    {
        return (
            $space === 'xyz'
            || in_array($space, self::SRGB_SPACES, true)
            || in_array($space, self::D50_SPACES, true)
            || in_array($space, self::OTHER_D65_SPACES, true)
        );
    }

    /**
     * Converts numeric channels using the reference scales of the named CSS spaces.
     *
     * @return array{float, float, float}
     */
    public function convertChannels(string $sourceSpace, string $targetSpace, float $c1, float $c2, float $c3): array
    {
        $sourceSpace   = $sourceSpace === 'xyz' ? 'xyz-d65' : $sourceSpace;
        $targetSpace   = $targetSpace === 'xyz' ? 'xyz-d65' : $targetSpace;
        $sourceUsesD50 = $this->usesD50($sourceSpace);
        $targetUsesD50 = $this->usesD50($targetSpace);

        if ($sourceSpace === $targetSpace) {
            return [$c1, $c2, $c3];
        }

        if (in_array($sourceSpace, self::SRGB_SPACES, true) && in_array($targetSpace, self::SRGB_SPACES, true)) {
            return $this->fromSrgb($targetSpace, ...$this->toSrgb($sourceSpace, $c1, $c2, $c3));
        }

        $converter = $this->colorSpaceConverter;

        if ($sourceSpace === 'display-p3' && $targetSpace === 'display-p3-linear') {
            return [$converter->linP3($c1), $converter->linP3($c2), $converter->linP3($c3)];
        }

        if ($sourceSpace === 'display-p3-linear' && $targetSpace === 'display-p3') {
            return [$converter->gamP3($c1), $converter->gamP3($c2), $converter->gamP3($c3)];
        }

        // @mago-format-ignore-next
        $xyz = match (true) {
            $sourceSpace === 'hsl',
            $sourceSpace === 'hwb' => $converter->srgbToXyzD65(...$this->toSrgb($sourceSpace, $c1, $c2, $c3)),
            $sourceUsesD50         => $this->toXyzD50($sourceSpace, $c1, $c2, $c3),
            default                => $this->convertToXyzD65($sourceSpace, $c1, $c2, $c3),
        };

        if ($sourceUsesD50 !== $targetUsesD50) {
            $xyz = $targetUsesD50 ? $converter->xyzD65ToXyzD50($xyz) : $converter->xyzD50ToXyzD65($xyz);
        }

        return $this->fromXyz($targetSpace, $xyz);
    }

    public function convertToRgba(string $space, float $c1, float $c2, float $c3, float $opacity): RgbColor
    {
        return match ($space) {
            'srgb'              => $this->colorSpaceConverter->srgbChannelsToRgb($c1, $c2, $c3, $opacity),
            'srgb-linear'       => $this->colorSpaceConverter->linSrgbChannelsToRgb($c1, $c2, $c3, $opacity),
            'display-p3'        => $this->colorSpaceConverter->p3ChannelsToRgb($c1, $c2, $c3, $opacity),
            'display-p3-linear' => $this->colorSpaceConverter->xyzD65ToRgb(
                $this->colorSpaceConverter->linP3ToXyzD65($c1, $c2, $c3),
                $opacity,
            ),
            'a98-rgb'           => $this->colorSpaceConverter->a98ChannelsToRgb($c1, $c2, $c3, $opacity),
            'prophoto-rgb'      => $this->colorSpaceConverter->prophotoChannelsToRgb($c1, $c2, $c3, $opacity),
            'rec2020'           => $this->colorSpaceConverter->rec2020ChannelsToRgb($c1, $c2, $c3, $opacity),
            'xyz', 'xyz-d65'    => $this->colorSpaceConverter->xyzD65ToRgb(new XyzColor($c1, $c2, $c3), $opacity),
            'xyz-d50'           => $this->colorSpaceConverter->xyzD50ToRgb(
                new XyzColor($c1, $c2, $c3, whitePoint: XyzWhitePoint::D50),
                $opacity,
            ),
            'lab'               => $this->colorSpaceConverter->labChannelsToRgb($c1, $c2, $c3, $opacity),
            'lch'               => $this->colorSpaceConverter->lchChannelsToRgb($c1, $c2, $c3, $opacity),
            'oklab'             => $this->colorSpaceConverter->oklabChannelsToRgb($c1, $c2, $c3, $opacity),
            'oklch'             => $this->colorSpaceConverter->oklchChannelsToRgb($c1, $c2, $c3, $opacity),
            default             => throw new UnsupportedColorSpace($space),
        };
    }

    public function convertToXyzD65(string $space, float $c1, float $c2, float $c3): XyzColor
    {
        return match ($space) {
            'srgb'              => $this->colorSpaceConverter->srgbToXyzD65($c1, $c2, $c3),
            'srgb-linear'       => $this->colorSpaceConverter->linSrgbToXyzD65($c1, $c2, $c3),
            'display-p3'        => $this->colorSpaceConverter->p3ToXyzD65($c1, $c2, $c3),
            'display-p3-linear' => $this->colorSpaceConverter->linP3ToXyzD65($c1, $c2, $c3),
            'a98-rgb'           => $this->colorSpaceConverter->a98ToXyzD65($c1, $c2, $c3),
            'prophoto-rgb'      => $this->colorSpaceConverter->prophotoToXyzD65($c1, $c2, $c3),
            'rec2020'           => $this->colorSpaceConverter->rec2020ToXyzD65($c1, $c2, $c3),
            'xyz', 'xyz-d65'    => new XyzColor($c1, $c2, $c3),
            'xyz-d50'           => $this->colorSpaceConverter->xyzD50ToXyzD65(new XyzColor($c1, $c2, $c3, whitePoint: XyzWhitePoint::D50)),
            'lab'               => $this->colorSpaceConverter->labToXyzD65($c1, $c2, $c3),
            'lch'               => $this->colorSpaceConverter->lchToXyzD65($c1, $c2, $c3),
            'oklab'             => $this->colorSpaceConverter->oklabToXyzD65($c1, $c2, $c3),
            'oklch'             => $this->colorSpaceConverter->oklchToXyzD65($c1, $c2, $c3),
            default             => throw new UnsupportedColorSpace($space),
        };
    }

    private function usesD50(string $space): bool
    {
        if (in_array($space, self::D50_SPACES, true)) {
            return true;
        }

        if ($this->supports($space)) {
            return false;
        }

        throw new UnsupportedColorSpace($space);
    }

    /**
     * @return array{float, float, float}
     */
    private function toSrgb(string $space, float $c1, float $c2, float $c3): array
    {
        $converter = $this->colorSpaceConverter;

        return match ($space) {
            'srgb'        => [$c1, $c2, $c3],
            'srgb-linear' => [$converter->gamSrgb($c1), $converter->gamSrgb($c2), $converter->gamSrgb($c3)],
            'hsl'         => $converter->hslToRgb($converter->normalizeHue($c1), $c2 / 100.0, $c3 / 100.0),
            'hwb'         => $converter->hwbToRgb($converter->normalizeHue($c1), $c2 / 100.0, $c3 / 100.0),
            default       => throw new UnsupportedColorSpace($space),
        };
    }

    /**
     * @return array{float, float, float}
     */
    private function fromSrgb(string $space, float $r, float $g, float $b): array
    {
        $converter = $this->colorSpaceConverter;

        return match ($space) {
            'srgb'        => [$r, $g, $b],
            'srgb-linear' => [$converter->linSrgb($r), $converter->linSrgb($g), $converter->linSrgb($b)],
            'hsl'         => $converter->srgbToHsl($r, $g, $b),
            'hwb'         => $converter->srgbToHwb($r, $g, $b),
            default       => throw new UnsupportedColorSpace($space),
        };
    }

    private function toXyzD50(string $space, float $c1, float $c2, float $c3): XyzColor
    {
        return match ($space) {
            'xyz-d50'      => new XyzColor($c1, $c2, $c3, whitePoint: XyzWhitePoint::D50),
            'lab'          => $this->colorSpaceConverter->labToXyzD50($c1, $c2, $c3),
            'lch'          => $this->colorSpaceConverter->lchToXyzD50($c1, $c2, $c3),
            'prophoto-rgb' => $this->colorSpaceConverter->prophotoToXyzD50($c1, $c2, $c3),
            default        => throw new UnsupportedColorSpace($space),
        };
    }

    /**
     * @return array{float, float, float}
     */
    private function fromXyz(string $space, XyzColor $xyz): array
    {
        $converter = $this->colorSpaceConverter;

        return match ($space) {
            'xyz-d50', 'xyz-d65' => [$xyz->x ?? 0.0, $xyz->y ?? 0.0, $xyz->z ?? 0.0],
            'srgb'               => $converter->xyzD65ToSrgbChannels($xyz),
            'srgb-linear'        => $converter->xyzD65ToLinSrgb($xyz),
            'hsl', 'hwb'         => $this->fromSrgb($space, ...$converter->xyzD65ToSrgbChannels($xyz)),
            'display-p3'         => $converter->xyzD65ToP3Channels($xyz),
            'display-p3-linear'  => $converter->xyzD65ToLinP3($xyz),
            'a98-rgb'            => $converter->xyzD65ToA98Channels($xyz),
            'prophoto-rgb'       => $converter->xyzD50ToProphotoChannels($xyz),
            'rec2020'            => $converter->xyzD65ToRec2020Channels($xyz),
            'lab'                => $converter->xyzD50ToLabChannels($xyz),
            'lch'                => $converter->xyzD50ToLchChannels($xyz),
            'oklab'              => $converter->xyzD65ToOklabChannels($xyz),
            'oklch'              => $converter->xyzD65ToOklchChannels($xyz),
            default              => throw new UnsupportedColorSpace($space),
        };
    }
}
