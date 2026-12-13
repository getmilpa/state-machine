<?php

/**
 * This file is part of milpa/state-machine — zero-ORM declarative state transitions for Milpa apps.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/state-machine
 */

declare(strict_types=1);

namespace Milpa\StateMachine\Tests\Fixtures;

/**
 * Sample backed enum used to test BackedEnum state support.
 */
enum OrderStatus: string
{
    case Draft = 'draft';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';
}
