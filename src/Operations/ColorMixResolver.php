<?php

declare(strict_types=1);

namespace Bugo\Iris\Operations;

use Bugo\Iris\Converters\SpaceConverter;
use Bugo\Iris\SpaceRouter;
use Bugo\Iris\Spaces\HslColor;
use Bugo\Iris\Spaces\LabColor;
use Bugo\Iris\Spaces\LchColor;
use Bugo\Iris\Spaces\OklabColor;
use Bugo\Iris\Spaces\OklchColor;
use Bugo\Iris\Spaces\RgbColor;
use Closure;

use function array_search;
use function fmod;
use function in_array;
use function max;
use function min;

final readonly class ColorMixResolver
{
    public function __construct(
        private SpaceConverter $converter = new SpaceConverter(),
        private SpaceRouter $router = new SpaceRouter(),
    ) {}

    /** $weight is the normalized share of the first color. */
    public function mixInSpace(
        InterpolationColor $a,
        InterpolationColor $b,
        string $space,
        float $weight,
        string $hueMethod = 'shorter',
    ): InterpolationColor {
        $space    = $space === 'xyz' ? 'xyz-d65' : $space;
        $left     = $this->channelsInSpace($a, $space);
        $right    = $this->channelsInSpace($b, $space);
        $alphaA   = $a->alpha ?? $b->alpha ?? 1.0;
        $alphaB   = $b->alpha ?? $alphaA;
        $alpha    = $this->converter->mixChannel($alphaA, $alphaB, $weight);
        $channel  = $this->channelMixer($alphaA, $alphaB, $weight, $alpha, true);
        $hueIndex = $this->hueIndex($space);

        $result = [0 => null, 1 => null, 2 => null];
        foreach ($result as $index => $_) {
            $result[$index] = $index === $hueIndex
                ? $this->interpolateCssHue($left[$index], $right[$index], $weight, $hueMethod)
                : $channel($left[$index] ?? $right[$index], $right[$index] ?? $left[$index]);
        }

        return new InterpolationColor($space, $result, $a->alpha === null && $b->alpha === null ? null : $alpha);
    }

    public function mixSrgb(RgbColor $a, RgbColor $b, float $weight, bool $premultiplied = false): RgbColor
    {
        $alpha   = $this->converter->mixChannel($a->a, $b->a, $weight);
        $channel = $this->channelMixer($a->a, $b->a, $weight, $alpha, $premultiplied);

        return new RgbColor(
            r: $channel($a->r, $b->r),
            g: $channel($a->g, $b->g),
            b: $channel($a->b, $b->b),
            a: $alpha,
        );
    }

    public function mixHsl(
        HslColor $a,
        HslColor $b,
        float $weight,
        string $hueMethod = 'shorter',
        bool $premultiplied = false,
    ): HslColor {
        $alpha   = $this->converter->mixChannel($a->a, $b->a, $weight);
        $channel = $this->channelMixer($a->a, $b->a, $weight, $alpha, $premultiplied);

        return new HslColor(
            h: $this->hue($a->h, $b->h, $weight, $hueMethod),
            s: $channel($a->s, $b->s),
            l: $channel($a->l, $b->l),
            a: $alpha,
        );
    }

    public function mixOklab(OklabColor $a, OklabColor $b, float $weight, bool $premultiplied = false): OklabColor
    {
        $alpha   = $this->converter->mixChannel($a->alpha, $b->alpha, $weight);
        $channel = $this->channelMixer($a->alpha, $b->alpha, $weight, $alpha, $premultiplied);

        return new OklabColor(
            l: $channel($a->l, $b->l),
            a: $channel($a->a, $b->a),
            b: $channel($a->b, $b->b),
            alpha: $alpha,
        );
    }

    public function mixOklch(
        OklchColor $a,
        OklchColor $b,
        float $weight,
        string $hueMethod = 'shorter',
        bool $premultiplied = false,
    ): OklchColor {
        $alpha   = $this->converter->mixChannel($a->a, $b->a, $weight);
        $channel = $this->channelMixer($a->a, $b->a, $weight, $alpha, $premultiplied);

        return new OklchColor(
            l: $channel($a->l, $b->l),
            c: $channel($a->c, $b->c),
            h: $this->hue($a->h, $b->h, $weight, $hueMethod),
            a: $alpha,
        );
    }

    public function mixLab(LabColor $a, LabColor $b, float $weight, bool $premultiplied = false): LabColor
    {
        $alpha   = $this->converter->mixChannel($a->alpha, $b->alpha, $weight);
        $channel = $this->channelMixer($a->alpha, $b->alpha, $weight, $alpha, $premultiplied);

        return new LabColor(
            l: $channel($a->l, $b->l),
            a: $channel($a->a, $b->a),
            b: $channel($a->b, $b->b),
            alpha: $alpha,
        );
    }

    public function mixLch(
        LchColor $a,
        LchColor $b,
        float $weight,
        string $hueMethod = 'shorter',
        bool $premultiplied = false,
    ): LchColor {
        $alpha   = $this->converter->mixChannel($a->alpha, $b->alpha, $weight);
        $channel = $this->channelMixer($a->alpha, $b->alpha, $weight, $alpha, $premultiplied);

        return new LchColor(
            l: $channel($a->l, $b->l),
            c: $channel($a->c, $b->c),
            h: $this->hue($a->h, $b->h, $weight, $hueMethod),
            alpha: $alpha,
        );
    }

    /** @return array{?float, ?float, ?float} */
    private function channelsInSpace(InterpolationColor $color, string $space): array
    {
        $source = $color->space === 'xyz' ? 'xyz-d65' : $color->space;
        if ($source === $space) {
            return $color->channels;
        }

        [$first, $second, $third] = $color->channels;

        $channels = $this->router->convertChannels($source, $space, $first ?? 0.0, $second ?? 0.0, $third ?? 0.0);

        $this->markPowerlessHue($space, $channels);

        $sourceRoles = $this->componentRoles($source);
        $targetRoles = $this->componentRoles($space);

        // Components left after matching individual analogues form one analogous set.
        $carrySet = true;
        foreach ($sourceRoles as $index => $role) {
            if (in_array($role, $targetRoles, true) || $color->channels[$index] === null) {
                continue;
            }

            $carrySet = false;

            break;
        }

        foreach ($targetRoles as $index => $role) {
            $sourceIndex = array_search($role, $sourceRoles, true);
            if ($sourceIndex === false ? $carrySet : $color->channels[$sourceIndex] === null) {
                $channels[$index] = null;
            }
        }

        return $channels;
    }

    /** @return array{string, string, string} */
    private function componentRoles(string $space): array
    {
        return match ($space) {
            'hsl'          => ['hue', 'colorfulness', 'lightness'],
            'hwb'          => ['hue', 'whiteness', 'blackness'],
            'lab', 'oklab' => ['lightness', 'a', 'b'],
            'lch', 'oklch' => ['lightness', 'colorfulness', 'hue'],
            default        => ['red', 'green', 'blue'],
        };
    }

    /** @param array{?float, ?float, ?float} $channels */
    private function markPowerlessHue(string $space, array &$channels): void
    {
        $epsilon = match ($space) {
            'hsl'   => 0.001,
            'lch'   => 0.0015,
            'oklch' => 0.000004,
            default => null,
        };

        if ($space === 'hwb' && ($channels[1] ?? 0.0) + ($channels[2] ?? 0.0) >= 99.999) {
            $channels[0] = null;
            $channels[2] = max($channels[2] ?? 0.0, 100.0 - ($channels[1] ?? 0.0));
        } elseif ($epsilon !== null && $channels[1] !== null && $channels[1] <= $epsilon) {
            $channels[$space === 'hsl' ? 0 : 2] = null;

            $channels[1] = min($channels[1], 0.0);
        }
    }

    private function hueIndex(string $space): ?int
    {
        return match ($space) {
            'hsl', 'hwb'   => 0,
            'lch', 'oklch' => 2,
            default        => null,
        };
    }

    private function interpolateCssHue(?float $left, ?float $right, float $weight, string $method): ?float
    {
        if ($left === null && $right === null) {
            return null;
        }

        $left  = $this->normalizeHue($left ?? $right ?? 0.0);
        $right = $this->normalizeHue($right ?? $left);
        $delta = $right - $left;

        $adjustment = match ($method) {
            'longer'     => match (true) {
                $delta > 0.0 && $delta < 180.0   => -360.0,
                $delta > -180.0 && $delta <= 0.0 => 360.0,
                default                          => 0.0,
            },
            'increasing' => $delta < 0.0 ? 360.0 : 0.0,
            'decreasing' => $delta > 0.0 ? -360.0 : 0.0,
            default      => match (true) {
                $delta > 180.0  => -360.0,
                $delta < -180.0 => 360.0,
                default         => 0.0,
            },
        };

        return $this->normalizeHue($left + ((1.0 - $weight) * ($delta + $adjustment)));
    }

    /**
     * Builds a channel interpolator bound to the alpha pair of the two colors being mixed.
     *
     * @return Closure(?float, ?float): ?float
     */
    private function channelMixer(
        float $alphaA,
        float $alphaB,
        float $weight,
        float $resultAlpha,
        bool $premultiplied,
    ): Closure {
        if (! $premultiplied) {
            return fn(?float $a, ?float $b): ?float => $this->channel($a, $b, $weight);
        }

        return static function (?float $a, ?float $b) use ($alphaA, $alphaB, $weight, $resultAlpha): ?float {
            // CSS Color 4: missing components are carried forward before premultiplication
            if ($a === null || $b === null) {
                return $a ?? $b;
            }

            $mixed = ($a * $alphaA * $weight) + ($b * $alphaB * (1.0 - $weight));

            // CSS Color 4: a zero interpolated alpha leaves the premultiplied value as-is
            return $resultAlpha > 0.0 ? $mixed / $resultAlpha : $mixed;
        };
    }

    private function channel(?float $a, ?float $b, float $weight): ?float
    {
        if ($a === null || $b === null) {
            return $a ?? $b;
        }

        return $this->converter->mixChannel($a, $b, $weight);
    }

    private function hue(?float $h1, ?float $h2, float $weight, string $method): ?float
    {
        if ($h1 === null || $h2 === null) {
            return $h1 ?? $h2;
        }

        return $this->interpolateHueWithMethod($h1, $h2, $weight, $method);
    }

    private function interpolateHueWithMethod(float $h1, float $h2, float $p, string $method): float
    {
        if ($method === 'longer') {
            $delta = $h2 - $h1;

            if ($delta > 0.0 && $delta < 180.0) {
                $h2 += 360.0;
            }

            if ($delta > -180.0 && $delta <= 0.0) {
                $h1 += 360.0;
            }

            return $this->normalizeHue($this->converter->mixChannel($h1, $h2, $p));
        }

        if ($method === 'increasing') {
            if ($h2 < $h1) {
                $h2 += 360.0;
            }

            return $this->normalizeHue($this->converter->mixChannel($h1, $h2, $p));
        }

        if ($method === 'decreasing') {
            if ($h1 < $h2) {
                $h1 += 360.0;
            }

            return $this->normalizeHue($this->converter->mixChannel($h1, $h2, $p));
        }

        return $this->converter->interpolateHue($h1, $h2, $p);
    }

    private function normalizeHue(float $hue): float
    {
        $h = fmod($hue, 360.0);

        return $h < 0.0 ? $h + 360.0 : $h;
    }
}
