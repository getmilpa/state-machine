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
use Milpa\Data\RepositoryInterface;

/**
 * Persisting transition runner and state-aware filtered query helper bound to one
 * {@see StateMachine} and one {@see RepositoryInterface}.
 *
 * Saves the new state and domain changes together, emits an optional post-save
 * {@see TransitionEvent}, and provides filtered listing helpers (`inState`, `excludingStates`,
 * `active`, `groupedByState`) and natural-key lookup (`findUnique`, `exists`, `applyByKey`).
 *
 * @template T of EntityInterface
 */
final readonly class StateRunner
{
    /** @var Closure(T): (string|BackedEnum) */
    private Closure $stateOf;

    /** @var Closure(T, string, array<string, mixed>): T */
    private Closure $withState;

    /** @var null|Closure(TransitionEvent<T>): void */
    private ?Closure $onTransition;

    /**
     * Binds a state machine to a typed repository and state accessors.
     *
     * @param RepositoryInterface<T>                                                  $repository
     * @param callable(T): (string|BackedEnum)                                        $stateOf
     * @param (callable(T, string): T)|(callable(T, string, array<string, mixed>): T) $withState
     * @param null|callable(TransitionEvent<T>): void                                 $onTransition
     */
    public function __construct(
        private StateMachine $machine,
        private RepositoryInterface $repository,
        callable $stateOf,
        callable $withState,
        ?callable $onTransition = null,
    ) {
        $this->stateOf = Closure::fromCallable($stateOf);
        $writer = Closure::fromCallable($withState);
        $signature = new \ReflectionFunction($writer);
        $this->withState = $signature->isVariadic() || $signature->getNumberOfParameters() >= 3
            ? $writer
            : static fn ($entity, string $next, array $_context) => $writer($entity, $next);
        $this->onTransition = $onTransition === null ? null : Closure::fromCallable($onTransition);
    }

    /**
     * Returns the underlying immutable state machine definition.
     */
    public function machine(): StateMachine
    {
        return $this->machine;
    }

    /**
     * Loads the entity under `$id`, validates `$transition`, persists the immutable state update,
     * and returns a typed {@see TransitionResult}.
     *
     * @param array<string, mixed>                              $context
     * @param null|callable(T, string, array<string, mixed>): T $mutate
     *
     * @return TransitionResult<T>
     */
    public function apply(
        int|string $id,
        string $transition,
        array $context = [],
        ?callable $mutate = null,
    ): TransitionResult {
        return $this->applyToEntity(
            $this->repository->find($id),
            $transition,
            $context,
            \sprintf('Entity "%s" was not found.', (string) $id),
            $mutate,
        );
    }

    /**
     * Finds one entity by natural-key predicate, validates `$transition`, and persists the update.
     *
     * @param callable(T): bool                                 $predicate
     * @param array<string, mixed>                              $context
     * @param null|callable(T, string, array<string, mixed>): T $mutate
     *
     * @return TransitionResult<T>
     */
    public function applyByKey(
        callable $predicate,
        string $transition,
        array $context = [],
        string $notFoundMessage = 'Entity was not found.',
        ?callable $mutate = null,
    ): TransitionResult {
        return $this->applyToEntity($this->findUnique($predicate), $transition, $context, $notFoundMessage, $mutate);
    }

    /**
     * Returns all stored entities currently in any of the declared `$states` (insertion order).
     *
     * @return list<T>
     */
    public function inState(string|BackedEnum ...$states): array
    {
        if ($states === []) {
            return [];
        }
        $wanted = $this->stateSet($states);

        return $this->filterByState(static fn (string $state): bool => isset($wanted[$state]));
    }

    /**
     * Returns all stored entities whose current state is NOT in `$states` (insertion order).
     *
     * @return list<T>
     */
    public function excludingStates(string|BackedEnum ...$states): array
    {
        $excluded = $this->stateSet($states);

        return $this->filterByState(static fn (string $state): bool => !isset($excluded[$state]));
    }

    /**
     * Returns all stored entities whose current state is non-terminal.
     *
     * Adding a new terminal state to the state machine automatically excludes entities in that
     * state without editing callers of `active()`.
     *
     * @return list<T>
     */
    public function active(): array
    {
        return $this->filterByState(fn (string $state): bool => !$this->machine->isTerminal($state));
    }

    /**
     * @param array<array-key, string|BackedEnum> $states
     *
     * @return array<string, true>
     */
    private function stateSet(array $states): array
    {
        return array_fill_keys(array_map($this->machine->assertDeclaredState(...), $states), true);
    }

    /**
     * @param callable(string): bool $include
     *
     * @return list<T>
     */
    private function filterByState(callable $include): array
    {
        return array_values(array_filter(
            $this->repository->all(),
            fn ($entity): bool => $include(StateMachine::normalizeState(($this->stateOf)($entity))),
        ));
    }

    /**
     * Groups stored entities by declared state key, omitting terminal states unless requested.
     *
     * @return array<string, list<T>>
     */
    public function groupedByState(bool $includeTerminal = false): array
    {
        $groups = [];
        foreach ($includeTerminal ? $this->machine->states() : $this->machine->activeStates() as $state) {
            $groups[$state] = [];
        }

        foreach ($this->repository->all() as $entity) {
            $current = StateMachine::normalizeState(($this->stateOf)($entity));
            if (!$includeTerminal && $this->machine->isTerminal($current)) {
                continue;
            }
            $groups[$current][] = $entity;
        }

        return $groups;
    }

    /**
     * Returns the first stored entity matching `$predicate`, or `null` when none matches.
     *
     * @param callable(T): bool $predicate
     *
     * @return T|null
     */
    public function findUnique(callable $predicate): ?EntityInterface
    {
        foreach ($this->repository->all() as $entity) {
            if ($predicate($entity)) {
                return $entity;
            }
        }

        return null;
    }

    /**
     * Whether any stored entity matches `$predicate` (useful for natural-key uniqueness checks).
     *
     * @param callable(T): bool $predicate
     */
    public function exists(callable $predicate): bool
    {
        return $this->findUnique($predicate) !== null;
    }

    /**
     * @param T|null                                            $entity
     * @param array<string, mixed>                              $context
     * @param null|callable(T, string, array<string, mixed>): T $mutate
     *
     * @return TransitionResult<T>
     */
    private function applyToEntity(
        ?EntityInterface $entity,
        string $transition,
        array $context,
        string $notFoundMessage,
        ?callable $mutate,
    ): TransitionResult {
        if ($entity === null) {
            /** @var TransitionResult<T> $missing */
            $missing = TransitionResult::refused(TransitionCode::NotFound, $transition, $notFoundMessage);

            return $missing;
        }

        $current = ($this->stateOf)($entity);
        $evaluation = $this->machine->evaluate($current, $transition, $entity, $context);
        if (!$evaluation->ok || $evaluation->from === null || $evaluation->to === null) {
            return $evaluation;
        }

        $to = $evaluation->to;
        $updated = ($this->withState)($entity, $to, $context);
        $this->assertUpdate($entity, $updated, $to, 'withState');
        if ($mutate !== null) {
            $updated = $mutate($updated, $to, $context);
            $this->assertUpdate($entity, $updated, $to, 'mutate');
        }

        $savedId = $this->repository->save($updated);
        $persisted = $this->repository->find($savedId) ?? $updated;

        $this->onTransition?->__invoke(new TransitionEvent(
            entityId: $savedId,
            transition: $transition,
            from: $evaluation->from,
            to: $to,
            entity: $persisted,
            context: $context,
        ));

        return TransitionResult::applied($persisted, $transition, $evaluation->from, $to);
    }

    /** @param T $original */
    private function assertUpdate(EntityInterface $original, mixed $updated, string $to, string $step): void
    {
        if (!$updated instanceof EntityInterface || $updated::class !== $original::class) {
            throw StateMachineException::invalidUpdate($step, $original::class, $to);
        }

        /** @var T $updated */
        try {
            $state = StateMachine::normalizeState(($this->stateOf)($updated));
        } catch (StateMachineException | \TypeError | \ValueError $error) {
            throw StateMachineException::invalidUpdate($step, $original::class, $to, $error);
        }
        if ($state !== $to) {
            throw StateMachineException::invalidUpdate($step, $original::class, $to);
        }
    }
}
