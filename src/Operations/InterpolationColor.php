<?php

declare(strict_types=1);

namespace Bugo\Iris\Operations;

final readonly class InterpolationColor
{
    /** @param array{?float, ?float, ?float} $channels */
    public function __construct(public string $space, public array $channels, public ?float $alpha = 1.0) {}
}
