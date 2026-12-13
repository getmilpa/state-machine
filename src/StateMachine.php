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

use BackedEnum;
use Closure;
use Milpa\Data\EntityInterface;

/**
 * Immutable declarative state machine graph with terminal states, guarded transitions, and
 * Open/Closed extension via fluent chaining.
 *
 * Every mutation method returns a fresh instance without altering the base graph, so extending a
 * domain workflow with a new state or transition never modifies prior rules.
 */
final readonly class StateMachine
{
    /**
     * @param array<string, bool>                 $states      state name => isTerminal
     * @param array<string, TransitionDefinition> $transitions transition name => definition
     */
    private function __construct(
        private array $states = [],
        private array $transitions = [],
    ) {
    }

    /**
     * Starts an empty immutable state machine definition.
     */
    public static function define(): self
    {
        return new self();
    }

    /**
     * Returns a new state machine with `$state` declared as an active (non-terminal) state.
     *
     * Re-declaring an already-active state is idempotent; downgrading a terminal state is allowed
     * only if no invariant is broken, and returns a new instance with `$state` marked active.
     */
    public function state(string|BackedEnum $state): self
    {
        $key = self::normalizeState($state);
        $states = $this->states;
        $states[$key] = false;

        return new self($states, $this->transitions);
    }

    /**
     * Returns a new state machine with `$state` declared as a terminal state that permits no
     * outgoing transitions and is excluded from {@see StateRunner::active()}.
     */
    public function terminal(string|BackedEnum $state): self
    {
        $key = self::normalizeState($state);
        foreach ($this->transitions as $transition) {
            if (\in_array($key, $transition->from, true)) {
                throw StateMachineException::terminalHasOutgoing($key, $transition->name);
            }
        }

        $states = $this->states;
        $states[$key] = true;

        return new self($states, $this->transitions);
    }

    /**
     * Returns a new state machine with a named transition added from one or more declared active
     * origin states to a declared destination state.
     *
     * @param list<string|BackedEnum>                                                  $from
     * @param null|callable(EntityInterface|null, array<string, mixed>): (string|null) $guard
     */
    public function transition(
        string $name,
        array $from,
        string|BackedEnum $to,
        ?callable $guard = null,
        ?string $refusalMessage = null,
    ): self {
        $name = trim($name);
        if ($name === '') {
            throw StateMachineException::emptyTransition();
        }
        if (isset($this->transitions[$name])) {
            throw StateMachineException::duplicateTransition($name);
        }
        if ($from === []) {
            throw StateMachineException::emptyOrigins($name);
        }

        $normalizedFrom = [];
        foreach ($from as $origin) {
            $originKey = self::normalizeState($origin);
            if (!\array_key_exists($originKey, $this->states)) {
                throw StateMachineException::undeclaredState($originKey);
            }
            if ($this->states[$originKey] === true) {
                throw StateMachineException::outgoingFromTerminal($name, $originKey);
            }
            if (!\in_array($originKey, $normalizedFrom, true)) {
                $normalizedFrom[] = $originKey;
            }
        }

        $toKey = self::normalizeState($to);
        if (!\array_key_exists($toKey, $this->states)) {
            throw StateMachineException::undeclaredState($toKey);
        }

        $transitions = $this->transitions;
        $transitions[$name] = new TransitionDefinition(
            name: $name,
            from: $normalizedFrom,
            to: $toKey,
            guard: $guard === null ? null : Closure::fromCallable($guard),
            refusalMessage: $refusalMessage,
        );

        return new self($this->states, $transitions);
    }

    /**
     * Whether `$state` is declared on this machine.
     */
    public function hasState(string|BackedEnum $state): bool
    {
        return \array_key_exists(self::normalizeState($state), $this->states);
    }

    /**
     * Whether `$state` is declared and marked terminal.
     */
    public function isTerminal(string|BackedEnum $state): bool
    {
        $key = self::normalizeState($state);

        return ($this->states[$key] ?? false) === true;
    }

    /**
     * Whether a transition named `$name` is declared on this machine.
     */
    public function hasTransition(string $name): bool
    {
        return isset($this->transitions[$name]);
    }

    /**
     * Returns the immutable declaration of transition `$name`, or `null` when undeclared.
     */
    public function transitionDefinition(string $name): ?TransitionDefinition
    {
        return $this->transitions[$name] ?? null;
    }

    /**
     * All declared state names in declaration order.
     *
     * @return list<string>
     */
    public function states(): array
    {
        return array_keys($this->states);
    }

    /**
     * All declared non-terminal (active) state names in declaration order.
     *
     * @return list<string>
     */
    public function activeStates(): array
    {
        return array_keys(array_filter($this->states, static fn (bool $isTerminal): bool => !$isTerminal));
    }

    /**
     * All declared terminal state names in declaration order.
     *
     * @return list<string>
     */
    public function terminalStates(): array
    {
        return array_keys(array_filter($this->states, static fn (bool $isTerminal): bool => $isTerminal));
    }

    /**
     * All declared transition names in declaration order.
     *
     * @return list<string>
     */
    public function transitions(): array
    {
        return array_keys($this->transitions);
    }

    /**
     * Names of transitions that accept `$state` as an origin state.
     *
     * @return list<string>
     */
    public function allowedFrom(string|BackedEnum $state): array
    {
        $key = self::normalizeState($state);
        if (!\array_key_exists($key, $this->states) || $this->states[$key] === true) {
            return [];
        }

        $allowed = [];
        foreach ($this->transitions as $transition) {
            if (\in_array($key, $transition->from, true)) {
                $allowed[] = $transition->name;
            }
        }

        return $allowed;
    }

    /**
     * Pure boolean check for whether `$transition` is permitted from `$currentState`.
     *
     * @param array<string, mixed> $context
     */
    public function canTransition(
        string|BackedEnum $currentState,
        string $transition,
        ?EntityInterface $entity = null,
        array $context = [],
    ): bool {
        return $this->evaluate($currentState, $transition, $entity, $context)->ok;
    }

    /**
     * Evaluates `$transition` from `$currentState` without performing persistence.
     *
     * @template T of EntityInterface
     *
     * @param T|null               $entity
     * @param array<string, mixed> $context
     *
     * @return TransitionResult<T>
     */
    public function evaluate(
        string|BackedEnum $currentState,
        string $transition,
        ?EntityInterface $entity = null,
        array $context = [],
    ): TransitionResult {
        $from = self::normalizeState($currentState);
        $definition = $this->transitions[$transition] ?? null;

        if ($definition === null) {
            return TransitionResult::refused(
                code: TransitionCode::UnknownTransition,
                transition: $transition,
                error: \sprintf('Transition "%s" is not defined on this state machine.', $transition),
                from: $from,
                entity: $entity,
            );
        }

        if (($this->states[$from] ?? false) === true) {
            return TransitionResult::refused(
                code: TransitionCode::TerminalState,
                transition: $transition,
                error: $definition->refusalMessage ?? \sprintf(
                    'Cannot apply "%s" from terminal state "%s".',
                    $transition,
                    $from,
                ),
                from: $from,
                entity: $entity,
            );
        }

        if (!\in_array($from, $definition->from, true)) {
            return TransitionResult::refused(
                code: TransitionCode::InvalidState,
                transition: $transition,
                error: $definition->refusalMessage ?? \sprintf(
                    'Cannot apply "%s" from state "%s" (allowed: %s).',
                    $transition,
                    $from,
                    implode(', ', $definition->from),
                ),
                from: $from,
                entity: $entity,
            );
        }

        if ($definition->guard !== null) {
            $reason = ($definition->guard)($entity, $context);
            if ($reason !== null && trim($reason) !== '') {
                return TransitionResult::refused(
                    code: TransitionCode::GuardRefused,
                    transition: $transition,
                    error: $reason,
                    from: $from,
                    entity: $entity,
                );
            }
        }

        return TransitionResult::applied(
            entity: $entity,
            transition: $transition,
            from: $from,
            to: $definition->to,
        );
    }

    /**
     * Verifies that `$state` is declared on this machine and returns its normalized string value.
     */
    public function assertDeclaredState(string|BackedEnum $state): string
    {
        $key = self::normalizeState($state);
        if (!\array_key_exists($key, $this->states)) {
            throw StateMachineException::undeclaredState($key);
        }

        return $key;
    }

    /**
     * Normalizes a string or BackedEnum state identifier into a non-empty string key.
     */
    public static function normalizeState(string|BackedEnum $state): string
    {
        $raw = $state instanceof BackedEnum ? (string) $state->value : $state;
        $key = trim($raw);
        if ($key === '') {
            throw StateMachineException::emptyState();
        }

        return $key;
    }

    /**
     * Returns a plain JSON-serializable description of the state machine graph.
     *
     * @return array{
     *     states: list<string>,
     *     active: list<string>,
     *     terminal: list<string>,
     *     transitions: list<array{name: string, from: list<string>, to: string, guarded: bool}>
     * }
     */
    public function describe(): array
    {
        return [
            'states' => $this->states(),
            'active' => $this->activeStates(),
            'terminal' => $this->terminalStates(),
            'transitions' => array_values(
                array_map(
                    static fn (TransitionDefinition $t): array => $t->describe(),
                    $this->transitions,
                ),
            ),
        ];
    }
}
