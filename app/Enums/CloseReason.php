<?php

namespace App\Enums;

/**
 * Where the price stood, relative to the grid range, when a bot was closed with a market order.
 */
enum CloseReason: string
{
    case InRange = 'in_range';
    case AboveRange = 'above_range';
    case BelowRange = 'below_range';
}
