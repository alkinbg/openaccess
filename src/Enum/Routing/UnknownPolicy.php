<?php

declare(strict_types=1);

namespace App\Enum\Routing;

enum UnknownPolicy: string
{
    case Strict = 'strict';
    case Exploratory = 'exploratory';
}
