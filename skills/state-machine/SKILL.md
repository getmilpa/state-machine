---
name: milpa-state-machine
description: Use milpa/state-machine for zero-ORM declarative state transitions, terminal states, guards, OCP extensions, and filtered state queries over milpa/data repositories.
---

# Using `milpa/state-machine`

When a domain plugin manages entities that move between states (loans, orders, tickets, shipments, bookings), define the graph **once** in a shared factory or plugin service instead of duplicating `if ($entity->status !== ...)` checks across operations.

## 1. Define the immutable state machine once

```php
use Milpa\StateMachine\StateMachine;

$machine = StateMachine::define()
    ->state('available')
    ->state('lent')
    ->transition('lend', from: ['available'], to: 'lent', refusalMessage: 'Item is not available to lend.')
    ->transition('return', from: ['lent'], to: 'available', refusalMessage: 'Item is not currently lent.');
```

## 2. Extend via OCP without editing prior transitions

`StateMachine` is `readonly` and immutable. Adding a terminal state in an extension never alters existing transitions and automatically hides terminal items from `active()`:

```php
$extended = $machine
    ->terminal('retired')
    ->transition('retire', from: ['available'], to: 'retired', refusalMessage: 'Only available items can be retired.');
```

## 3. Execute transitions and filtered queries with `StateRunner`

```php
use Milpa\StateMachine\StateRunner;

$runner = new StateRunner(
    machine: $extended,
    repository: $this->repository,
    stateOf: static fn (Tool $t): string => $t->status,
    withState: static fn (Tool $t, string $next): Tool => $t->withStatus($next),
);

// Mutating operation:
$result = $runner->apply($id, 'lend');
if (!$result->ok) {
    return $result->toResponse();
}

// Listing operations:
$available = $runner->inState('available'); // never includes lent or retired
$active = $runner->active();                // automatically excludes all terminal states
```
