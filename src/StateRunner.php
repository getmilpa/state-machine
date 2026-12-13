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
 * Runs transitions atomically without modifying storage on refusal, emits an optional post-save
 * {@see TransitionEvent}, and provides filtered listing helpers (`inState`, `excludingStates`,
 * `active`, `groupedByState`) and natural-key lookup (`findUnique`, `exists`, `applyByKey`).
 *
 * @template T of EntityInterface
 */
final readonly class StateRunner
{
    /**
     * @var Closure(T): (string|BackedEnum)
     */
    private Closure $stateOf;

    /**
     * @var Closure(T, string): T
     */
    private Closure $withState;

    /**
     * @var null|Closure(TransitionEvent<T>): void
     */
    private ?Closure $onTransition;

    /**
     * Binds a state machine to a typed repository and state accessors.
     *
     * @param RepositoryInterface<T>                  $repository
     * @param callable(T): (string|BackedEnum)        $stateOf
     * @param callable(T, string): T                  $withState
     * @param null|callable(TransitionEvent<T>): void $onTransition
     */
    public function __construct(
        private StateMachine $machine,
        private RepositoryInterface $repository,
        callable $stateOf,
        callable $withState,
        ?callable $onTransition = null,
    ) {
        $this->stateOf = Closure::fromCallable($stateOf);
        $this->withState = Closure::fromCallable($withState);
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
     * @param array<string, mixed> $context
     *
     * @return TransitionResult<T>
     */
    public function apply(int|string $id, string $transition, array $context = []): TransitionResult
    {
        $entity = $this->repository->find($id);
        if ($entity === null) {
            /** @var TransitionResult<T> $missing */
            $missing = TransitionResult::refused(
                code: TransitionCode::NotFound,
                transition: $transition,
                error: \sprintf('Entity "%s" was not found.', (string) $id),
            );

            return $missing;
        }

        return $this->applyToEntity($entity, $transition, $context);
    }

    /**
     * Finds one entity by natural-key predicate, validates `$transition`, and persists the update.
     *
     * @param callable(T): bool    $predicate
     * @param array<string, mixed> $context
     *
     * @return TransitionResult<T>
     */
    public function applyByKey(
        callable $predicate,
        string $transition,
        array $context = [],
        string $notFoundMessage = 'Entity was not found.',
    ): TransitionResult {
        $entity = $this->findUnique($predicate);
        if ($entity === null) {
            /** @var TransitionResult<T> $missing */
            $missing = TransitionResult::refused(
                code: TransitionCode::NotFound,
                transition: $transition,
                error: $notFoundMessage,
            );

            return $missing;
        }

        return $this->applyToEntity($entity, $transition, $context);
    }

    /**
     * Returns all stored entities currently in any of the declared `$states` (insertion order).
     *
     * @return list<T>
     */
    public function inState(string|BackedEnum ...$states): array
    {
        $wanted = [];
        foreach ($states as $state) {
            $wanted[$this->machine->assertDeclaredState($state)] = true;
        }
        if ($wanted === []) {
            return [];
        }

        $result = [];
        foreach ($this->repository->all() as $entity) {
            $current = StateMachine::normalizeState(($this->stateOf)($entity));
            if (isset($wanted[$current])) {
                $result[] = $entity;
            }
        }

        return $result;
    }

    /**
     * Returns all stored entities whose current state is NOT in `$states` (insertion order).
     *
     * @return list<T>
     */
    public function excludingStates(string|BackedEnum ...$states): array
    {
        $excluded = [];
        foreach ($states as $state) {
            $excluded[$this->machine->assertDeclaredState($state)] = true;
        }

        $result = [];
        foreach ($this->repository->all() as $entity) {
            $current = StateMachine::normalizeState(($this->stateOf)($entity));
            if (!isset($excluded[$current])) {
                $result[] = $entity;
            }
        }

        return $result;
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
        $result = [];
        foreach ($this->repository->all() as $entity) {
            $current = StateMachine::normalizeState(($this->stateOf)($entity));
            if (!$this->machine->isTerminal($current)) {
                $result[] = $entity;
            }
        }

        return $result;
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
     * @param T                    $entity
     * @param array<string, mixed> $context
     *
     * @return TransitionResult<T>
     */
    private function applyToEntity(
        EntityInterface $entity,
        string $transition,
        array $context,
    ): TransitionResult {
        $current = ($this->stateOf)($entity);
        $evaluation = $this->machine->evaluate($current, $transition, $entity, $context);
        if (!$evaluation->ok || $evaluation->from === null || $evaluation->to === null) {
            return $evaluation;
        }

        $updated = ($this->withState)($entity, $evaluation->to);
        $savedId = $this->repository->save($updated);
        $persisted = $this->repository->find($savedId) ?? $updated;

        if ($this->onTransition !== null) {
            ($this->onTransition)(new TransitionEvent(
                entityId: $savedId,
                transition: $transition,
                from: $evaluation->from,
                to: $evaluation->to,
                entity: $persisted,
                context: $context,
            ));
        }

        return TransitionResult::applied(
            entity: $persisted,
            transition: $transition,
            from: $evaluation->from,
            to: $evaluation->to,
        );
    }
}
