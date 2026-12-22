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
 *
 * @phpstan-import-type Description from TransitionDefinition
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
     * origin states. Strings and backed enums always name fixed states. Only a resolver can
     * restrict its possible destinations to a non-empty list of declared states.
     *
     * @param list<string|BackedEnum>                                                                            $from
     * @param string|BackedEnum|(callable(EntityInterface|null, array<string, mixed>): (string|BackedEnum|null)) $to
     * @param null|callable(EntityInterface|null, array<string, mixed>): (string|null)                           $guard
     * @param list<string|BackedEnum>|null                                                                       $allowedTargets
     */
    public function transition(
        string $name,
        array $from,
        string|BackedEnum|callable $to,
        ?callable $guard = null,
        ?string $refusalMessage = null,
        ?array $allowedTargets = null,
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

        // A state named "trim" or an invokable enum is still a fixed destination.
        $fixed = \is_string($to) || $to instanceof BackedEnum;
        $transitions = $this->transitions;
        $transitions[$name] = new TransitionDefinition(
            name: $name,
            from: $this->declaredStates($from, originOf: $name),
            to: $fixed ? $this->assertDeclaredState($to) : null,
            guard: $guard === null ? null : Closure::fromCallable($guard),
            refusalMessage: $refusalMessage,
            toResolver: $fixed ? null : Closure::fromCallable($to),
            allowedTargets: $allowedTargets === null ? null : $this->declaredStates($allowedTargets),
        );

        return new self($this->states, $transitions);
    }

    /**
     * Preserve declaration order. Only origins must be non-terminal, and only the new
     * allowedTargets parameter requires list keys, for compatibility with older graphs.
     *
     * @param array<array-key, mixed> $states
     *
     * @return list<string>
     */
    private function declaredStates(array $states, ?string $originOf = null): array
    {
        if ($originOf === null && ($states === [] || !array_is_list($states))) {
            throw new StateMachineException('allowedTargets must be a non-empty list of states.');
        }
        $keys = [];
        foreach ($states as $state) {
            if (!\is_string($state) && !$state instanceof BackedEnum) {
                throw new StateMachineException('Each state must be a string or backed enum.');
            }
            $key = $this->assertDeclaredState($state);
            if ($originOf !== null && $this->states[$key]) {
                throw StateMachineException::outgoingFromTerminal($originOf, $key);
            }
            $keys[] = $key;
        }

        return array_values(array_unique($keys));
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
        $definition = $this->transitionDefinition($transition);
        if ($definition === null) {
            $error = \sprintf('Transition "%s" is not defined on this state machine.', $transition);

            return TransitionResult::refused(TransitionCode::UnknownTransition, $transition, $error, $from, $entity);
        }

        if ($this->states[$from] ?? false) {
            $error = $definition->refusalMessage ?? \sprintf('Cannot apply "%s" from terminal state "%s".', $transition, $from);

            return TransitionResult::refused(TransitionCode::TerminalState, $transition, $error, $from, $entity);
        }

        if (!\in_array($from, $definition->from, true)) {
            $error = $definition->refusalMessage ?? \sprintf(
                'Cannot apply "%s" from state "%s" (allowed: %s).',
                $transition,
                $from,
                implode(', ', $definition->from),
            );

            return TransitionResult::refused(TransitionCode::InvalidState, $transition, $error, $from, $entity);
        }

        $reason = $definition->guard?->__invoke($entity, $context);
        if ($reason !== null && trim($reason) !== '') {
            return TransitionResult::refused(TransitionCode::GuardRefused, $transition, $reason, $from, $entity);
        }

        $to = $definition->resolveTarget($entity, $context);
        if ($to === null || !isset($this->states[$to])) {
            $error = $definition->refusalMessage ?? \sprintf('Transition "%s" has no valid destination.', $transition);

            return TransitionResult::refused(TransitionCode::InvalidTarget, $transition, $error, $from, $entity);
        }

        return TransitionResult::applied($entity, $transition, $from, $to);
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
     *     transitions: list<Description>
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
