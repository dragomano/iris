<?php

declare(strict_types=1);

namespace Bugo\Iris\Spaces;

use Bugo\Iris\Contracts\ColorValueInterface;

final readonly class XyzColor implements ColorValueInterface
{
    public function __construct(
        public ?float $x = 0.0,
        public ?float $y = 0.0,
        public ?float $z = 0.0,
        public ?float $alpha = 1.0,
        public XyzWhitePoint $whitePoint = XyzWhitePoint::D65,
    ) {}

    public function getSpace(): string
    {
        return $this->whitePoint->value;
    }

    public function getChannels(): array
    {
        return [$this->x, $this->y, $this->z];
    }

    /** Returns the effective numeric alpha. The alpha property retains CSS none as null. */
    public function getAlpha(): float
    {
        return $this->alpha ?? 0.0;
    }
}
