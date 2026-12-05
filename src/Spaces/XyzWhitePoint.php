<?php

declare(strict_types=1);

namespace Bugo\Iris\Spaces;

enum XyzWhitePoint: string
{
    case D50 = 'xyz-d50';
    case D65 = 'xyz-d65';
}
