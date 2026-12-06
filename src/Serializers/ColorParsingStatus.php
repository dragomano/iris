<?php

declare(strict_types=1);

namespace Bugo\Iris\Serializers;

/** @internal */
enum ColorParsingStatus
{
    case Deferred;
    case Invalid;
}
