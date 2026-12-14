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
