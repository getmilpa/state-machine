---
name: milpa-state-machine
description: Use milpa/state-machine for zero-ORM declarative state transitions, terminal states, guards, OCP extensions, and filtered state queries over milpa/data repositories.
---

# Using `milpa/state-machine`

When a plugin manages entities that move between states, define the graph **once** in a shared factory or plugin service instead of repeating state checks across operations.

## 1. Define the immutable state machine once

```php
use Milpa\StateMachine\StateMachine;

$machine = StateMachine::define()
    ->state('open')
    ->state('active')
    ->transition('start', from: ['open'], to: 'active', refusalMessage: 'Item is not open.')
    ->transition('reset', from: ['active'], to: 'open', refusalMessage: 'Item is not active.');
```

## 2. Extend via OCP without editing prior transitions

`StateMachine` is `readonly` and immutable. Adding a terminal state in an extension leaves existing transitions intact and excludes terminal items from `active()`:

```php
$extended = $machine
    ->terminal('closed')
    ->transition('close', from: ['open'], to: 'closed', refusalMessage: 'Only open items can be closed.');
```

## 3. Execute transitions and filtered queries with `StateRunner`

```php
use Milpa\StateMachine\StateRunner;

$runner = new StateRunner(
    machine: $extended,
    repository: $this->repository,
    stateOf: static fn (Item $item): string => $item->status,
    withState: static fn (Item $item, string $next): Item => $item->withStatus($next),
);

// Mutating operation:
$result = $runner->apply($id, 'start');
if (!$result->ok) {
    return $result->toResponse();
}

// Listing operations:
$open = $runner->inState('open');
$active = $runner->active();
```

## 4. Persist domain changes with the transition

Keep the two-argument writer or use `withState($entity, $next, $context)` for shared updates.
For one call, pass `mutate: fn ($updated, $next, $context) => $updated->withScore($context['score'])`
to `apply()` or `applyByKey()`. Return the same class in state `$next` from both callbacks. The runner
checks each result before its single `save()` and raises `StateMachineException` on a mismatch.

For `pause`, store the old state in `pausedFrom` in that writer. Declare `resume` from `paused` with
`to: fn ($entity, $context) => $entity?->pausedFrom` and `allowedTargets: ['draft', 'review']`.
Declare every target first. Only resolvers accept this optional non-empty list. A null, malformed,
undeclared or disallowed result returns `invalid_target` without saving. Keep the resolver pure
because `canTransition()` calls it after the guard too.
