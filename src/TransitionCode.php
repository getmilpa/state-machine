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

namespace Milpa\StateMachine;

/**
 * Typed outcome codes returned by {@see StateMachine::evaluate()} and {@see StateRunner::apply()}.
 */
enum TransitionCode: string
{
    case Applied = 'applied';
    case NotFound = 'not_found';
    case UnknownTransition = 'unknown_transition';
    case TerminalState = 'terminal_state';
    case InvalidState = 'invalid_state';
    case GuardRefused = 'guard_refused';
    case InvalidTarget = 'invalid_target';
}
