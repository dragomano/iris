<?php

declare(strict_types=1);

namespace Bugo\Iris\Serializers;

use Bugo\Iris\Contracts\ColorValueInterface;
use Bugo\Iris\Encoders\HexEncoder;
use Bugo\Iris\Spaces\HslColor;
use Bugo\Iris\Spaces\HwbColor;
use Bugo\Iris\Spaces\LabColor;
use Bugo\Iris\Spaces\LchColor;
use Bugo\Iris\Spaces\OklabColor;
use Bugo\Iris\Spaces\OklchColor;
use Bugo\Iris\Spaces\RgbColor;
use Bugo\Iris\Spaces\XyzColor;

use function implode;
use function max;
use function min;
use function round;
use function sprintf;

final readonly class CssSerializer
{
    public function __construct(private HexEncoder $hexEncoder = new HexEncoder()) {}

    public function toCss(ColorValueInterface $color, bool $useHex = false): string
    {
        return match ($color::class) {
            RgbColor::class   => $useHex ? $this->toHex($color) : $this->serializeRgb($color),
            HslColor::class   => $this->serializeHsl($color),
            HwbColor::class   => $this->serializeHwb($color),
            LabColor::class   => $this->serializeLab($color),
            LchColor::class   => $this->serializeLch($color),
            OklabColor::class => $this->serializeOklab($color),
            OklchColor::class => $this->serializeOklch($color),
            XyzColor::class   => $this->serializeXyz($color),
            default           => $this->serializeUnknown($color),
        };
    }

    public function toHex(RgbColor $color): string
    {
        $r = $this->toByte($color->r ?? 0.0);
        $g = $this->toByte($color->g ?? 0.0);
        $b = $this->toByte($color->b ?? 0.0);
        $a = $this->toByte($color->a);

        return $a < 255
            ? $this->hexEncoder->encodeRgba($r, $g, $b, $a)
            : $this->hexEncoder->encodeRgb($r, $g, $b);
    }

    private function serializeRgb(RgbColor $color): string
    {
        $r = $color->r === null ? 'none' : (string) $this->toByte($color->r);
        $g = $color->g === null ? 'none' : (string) $this->toByte($color->g);
        $b = $color->b === null ? 'none' : (string) $this->toByte($color->b);

        return $this->serializeFunction('rgb', [$r, $g, $b], $color->a);
    }

    private function serializeHsl(HslColor $color): string
    {
        $h = $color->h === null ? 'none' : (string) $color->h;
        $s = $this->formatPercentage($color->s);
        $l = $this->formatPercentage($color->l);

        return $this->serializeFunction('hsl', [$h, $s, $l], $color->a);
    }

    private function serializeHwb(HwbColor $color): string
    {
        $h = $color->h === null ? 'none' : (string) $color->h;
        $w = $this->formatPercentage($color->w);
        $b = $this->formatPercentage($color->b);

        return $this->serializeFunction('hwb', [$h, $w, $b], $color->a);
    }

    private function serializeLab(LabColor $color): string
    {
        $l = $this->formatPercentage($color->l);
        $a = $color->a === null ? 'none' : (string) $color->a;
        $b = $color->b === null ? 'none' : (string) $color->b;

        return $this->serializeFunction('lab', [$l, $a, $b], $color->alpha);
    }

    private function serializeLch(LchColor $color): string
    {
        $l = $this->formatPercentage($color->l);
        $c = $color->c === null ? 'none' : (string) $color->c;
        $h = $color->h === null ? 'none' : (string) $color->h;

        return $this->serializeFunction('lch', [$l, $c, $h], $color->alpha);
    }

    private function serializeOklab(OklabColor $color): string
    {
        $l = $this->formatPercentage($color->l);
        $a = $color->a === null ? 'none' : (string) $color->a;
        $b = $color->b === null ? 'none' : (string) $color->b;

        return $this->serializeFunction('oklab', [$l, $a, $b], $color->alpha);
    }

    private function serializeOklch(OklchColor $color): string
    {
        $l = $this->formatPercentage($color->l);
        $c = $color->c === null ? 'none' : (string) $color->c;
        $h = $color->h === null ? 'none' : (string) $color->h;

        return $this->serializeFunction('oklch', [$l, $c, $h], $color->a);
    }

    private function serializeXyz(XyzColor $color): string
    {
        $x = $color->x === null ? 'none' : (string) $color->x;
        $y = $color->y === null ? 'none' : (string) $color->y;
        $z = $color->z === null ? 'none' : (string) $color->z;

        return $this->serializeFunction('color', [$color->getSpace(), $x, $y, $z], $color->alpha);
    }

    private function serializeUnknown(ColorValueInterface $color): string
    {
        $parts = [$color->getSpace()];
        foreach ($color->getChannels() as $channel) {
            $parts[] = $channel === null ? 'none' : (string) $channel;
        }

        return $this->serializeFunction('color', $parts, $color->getAlpha());
    }

    /** @param list<string> $parts */
    private function serializeFunction(string $name, array $parts, ?float $alpha): string
    {
        $channels = implode(' ', $parts);
        if ($alpha === null) {
            return sprintf('%s(%s / none)', $name, $channels);
        }

        if ($alpha < 1.0) {
            return sprintf('%s(%s / %s)', $name, $channels, $this->formatAlpha($alpha));
        }

        return sprintf('%s(%s)', $name, $channels);
    }

    private function formatPercentage(?float $channel): string
    {
        return $channel === null ? 'none' : (string) $channel . '%';
    }

    private function formatAlpha(float $alpha): string
    {
        if (round($alpha, 2) === $alpha) {
            return sprintf('%.2F', $alpha);
        }

        $short = (string) $alpha;

        return (float) $short === $alpha ? $short : sprintf('%.17h', $alpha);
    }

    private function toByte(float $value): int
    {
        return max(0, min(255, (int) round($value * 255.0)));
    }
}
