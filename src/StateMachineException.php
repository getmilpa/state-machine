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
 * Raised for an invalid graph, state reference or attempted entity update.
 */
final class StateMachineException extends \DomainException
{
    /** A state writer or domain mutation violated the evaluated transition before persistence. */
    public static function invalidUpdate(string $step, string $class, string $state, ?\Throwable $previous = null): self
    {
        return new self(\sprintf('%s must return %s in state "%s".', $step, $class, $state), 0, $previous);
    }

    /**
     * Raised when an empty state identifier is supplied.
     */
    public static function emptyState(): self
    {
        return new self('State name cannot be empty.');
    }

    /**
     * Raised when an empty transition identifier is supplied.
     */
    public static function emptyTransition(): self
    {
        return new self('Transition name cannot be empty.');
    }

    /**
     * Raised when a transition name is declared more than once on the same machine.
     */
    public static function duplicateTransition(string $name): self
    {
        return new self(\sprintf('Transition "%s" is already declared.', $name));
    }

    /**
     * Raised when a transition declares no origin states.
     */
    public static function emptyOrigins(string $name): self
    {
        return new self(\sprintf('Transition "%s" must declare at least one origin state.', $name));
    }

    /**
     * Raised when a state referenced by a transition or query was never declared on the machine.
     */
    public static function undeclaredState(string $state): self
    {
        return new self(\sprintf('State "%s" is not declared on this state machine.', $state));
    }

    /**
     * Raised when a transition declares a terminal state as one of its origins.
     */
    public static function outgoingFromTerminal(string $name, string $state): self
    {
        return new self(\sprintf('Transition "%s" cannot leave terminal state "%s".', $name, $state));
    }

    /**
     * Raised when a state already declared with outgoing transitions is re-declared as terminal.
     */
    public static function terminalHasOutgoing(string $state, string $transition): self
    {
        return new self(\sprintf('State "%s" cannot be marked terminal because transition "%s" leaves it.', $state, $transition));
    }
}
