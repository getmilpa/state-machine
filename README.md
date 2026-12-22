<p align="center">
  <a href="https://github.com/getmilpa">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/getmilpa/core/main/art/lockup/milpa-lockup-v-color-dark.svg">
      <img src="https://raw.githubusercontent.com/getmilpa/core/main/art/lockup/milpa-lockup-v-color-light.svg" alt="Milpa" width="300">
    </picture>
  </a>
</p>

# Milpa State Machine

> Zero-ORM declarative **state machine** and **state-aware filtered queries** for Milpa, built on **`milpa/data`**. Immutable state graphs, terminal states, transition guards, Open/Closed extensions, natural-key lookups, and typed refusal responses over any `RepositoryInterface` — zero Doctrine, zero migrations, PHPStan Level 8 clean.

[![CI](https://github.com/getmilpa/state-machine/actions/workflows/ci.yml/badge.svg)](https://github.com/getmilpa/state-machine/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/milpa/state-machine.svg)](https://packagist.org/packages/milpa/state-machine)
[![PHP](https://img.shields.io/badge/php-%E2%89%A5%208.3-777bb4.svg)](https://www.php.net/)
[![License](https://img.shields.io/badge/license-Apache--2.0-blue.svg)](LICENSE)
[![Docs](https://img.shields.io/badge/docs-API%20reference-blue.svg)](https://getmilpa.github.io/state-machine/)

`milpa/state-machine` extracts the stateful domain boilerplate that human developers and governed
agents otherwise re-implement from scratch in every plugin: declare your states, terminal states,
and guarded transitions **once** in an immutable `StateMachine`, then bind it to any
`RepositoryInterface<T>` (`FileRepository`, `SqliteRepository`, `MysqlRepository`, or
`InMemoryRepository`) through `StateRunner`.
**No ORM, no database schema, no silent mutations** — refused transitions never touch storage,
terminal states refuse every outgoing transition by definition, and `active()` automatically
excludes terminal entities whenever a workflow grows.

## Install

```bash
composer require milpa/state-machine
```

Because it declares `type: milpa-capability` and `extra.milpa.capability`, it also installs through
Milpa's governed path:

```bash
php bin/coa capabilities:enable state-machine
```

## Quick example

Define the graph once (using plain strings or PHP 8.3 `BackedEnum` cases), bind it to a
`milpa/data` repository, and execute transitions or state-aware listings in one call:

```php
use Milpa\Data\FileRepository;
use Milpa\StateMachine\StateMachine;
use Milpa\StateMachine\StateRunner;

$machine = StateMachine::define()
    ->state('open')
    ->state('active')
    ->transition('start', from: ['open'], to: 'active', refusalMessage: 'Already active.')
    ->transition('reset', from: ['active'], to: 'open', refusalMessage: 'Not currently active.');

$runner = new StateRunner(
    machine: $machine,
    repository: new FileRepository('/var/data/items.json', Item::class),
    stateOf: static fn (Item $item): string => $item->status,
    withState: static fn (Item $item, string $next): Item => $item->withStatus($next),
);

$result = $runner->apply($id, 'start');
// $result->ok === true · $result->toResponse('item') => ['ok' => true, 'code' => 'applied', ...]

// A second start refuses cleanly with TransitionCode::InvalidState — storage is untouched.
$again = $runner->apply($id, 'start');
// $again->toResponse() => ['ok' => false, 'code' => 'invalid_state', 'error' => 'Already active.', 'from' => 'active']

// Filtered listing — active items never leak into open listings.
$open = $runner->inState('open');
```

## Open/Closed extension without editing prior rules

Every builder method on `StateMachine` returns a **new immutable instance**, leaving the base graph
untouched. Adding a terminal state in an extension automatically protects prior transitions and
excludes terminal entities from `active()` and `groupedByState()` with **zero changes to existing
operations**:

```php
$extended = $machine
    ->terminal('closed')
    ->transition('close', from: ['open'], to: 'closed', refusalMessage: 'Cannot close while active.');

// $machine->hasState('closed') === false (original graph untouched)
// $extended->canTransition('closed', 'start') === false (terminal state refuses all outgoing transitions)
// $extendedRunner->active() automatically omits closed items
```

Invalid graph definitions fail closed at definition time (`StateMachineException`): empty state or
transition names, duplicate transition names, undeclared states, or outgoing transitions leaving a
terminal state are refused before any runtime call executes.

## Pause and resume with one save

A two-argument `withState($entity, $next)` still receives exactly two arguments. A writer with a
third parameter or a variadic tail also receives `$context`. Both `apply()` and `applyByKey()` accept
a trailing `$mutate` callback for changes specific to one call. It receives the updated entity, the
resolved state and the same context. In this example `Story` is an immutable entity and `$stories`
is its repository.

```php
use Milpa\Data\EntityInterface;
use Milpa\StateMachine\StateMachine;
use Milpa\StateMachine\StateRunner;

$workflow = StateMachine::define()->state('draft')->state('review')->state('paused')
    ->transition('pause', ['draft', 'review'], 'paused')
    ->transition(
        'resume',
        ['paused'],
        to: static fn (?EntityInterface $s, array $context) => $s instanceof Story ? $s->pausedFrom : null,
        allowedTargets: ['draft', 'review'],
    );

$runner = new StateRunner(
    $workflow,
    $stories,
    static fn (Story $s) => $s->status,
    static fn (Story $s, string $next, array $context) => $next === 'paused'
        ? new Story($s->id, $next, $s->status, $context['reason'], $s->score)
        : new Story($s->id, $next, score: $s->score),
);

$pause = $runner->apply(
    $id,
    'pause',
    ['reason' => 'Check sources', 'score' => 93],
    mutate: static fn (Story $s, string $next, array $context) =>
        new Story($s->id, $next, $s->pausedFrom, $s->pauseReason, $context['score']),
);
if ($pause->ok) {
    $resume = $runner->applyByKey(static fn (Story $s) => $s->id === $id, 'resume');
}
```

Each writer must return the original entity class in the normalized destination state. The runner
checks each result before continuing and throws `StateMachineException` on mismatch. Return a new
value with the original ID and keep callbacks free of writes. The runner calls `save()` once on
success and never on refusal. Concurrent read-compute-write cycles still need external coordination.

The resolver runs only after the origin and guard pass, including during `canTransition()`. It
receives a nullable entity and the context. Return a declared string or backed enum. An optional
`allowedTargets` list must be non-empty and contain only declared states. Fixed destinations
(including callable strings) reject any such list. `describe()` keeps a fixed `to` string and sets
`dynamic` to false. A resolver has `to: null`, `dynamic: true` and any declared `allowedTargets`.

## Typed outcomes and state-aware queries

### Transition outcomes (`TransitionCode`)

| Code | Meaning | Storage mutated? |
|---|---|---|
| `applied` | Valid destination, saved once by the runner | Only through the runner |
| `not_found` | No entity exists for the given id or natural-key predicate | No |
| `unknown_transition` | Transition name is not declared on this `StateMachine` | No |
| `terminal_state` | Entity is already in a `terminal()` state | No |
| `invalid_state` | Current state is not in the transition's declared `from` list | No |
| `guard_refused` | The transition's guard callable returned a refusal reason | No |
| `invalid_target` | A resolver returned null, an invalid type, a blank, undeclared or disallowed state | No |

### Query and lookup helpers (`StateRunner`)

| Method | What it answers |
|---|---|
| `inState(...$states)` | Stored entities currently in any of the declared states (throws on undeclared state typos) |
| `excludingStates(...$states)` | Stored entities not in any of the declared states |
| `active()` | Stored entities in any non-terminal state (OCP-safe when new terminal states are added) |
| `groupedByState(bool $includeTerminal = false)` | Entities grouped by declared state key in insertion order |
| `findUnique(callable $predicate)` / `exists(callable $predicate)` | Natural-key lookup and uniqueness checks without hand-rolled loops |
| `applyByKey(callable $predicate, string $transition)` | Natural-key lookup and transition with one save |

An optional `onTransition` callback receives an immutable `TransitionEvent` **only after
persistence succeeds**, providing a clean audit or event-dispatch seam without coupling this
package to any event bus.

## What lives where

| Layer | Package | Owns |
|---|---|---|
| Persistence | [`milpa/data`](https://packagist.org/packages/milpa/data) | `EntityInterface` and `RepositoryInterface` (`File`, `Sqlite`, `Mysql`, `InMemory`) — equality-only storage, zero ORM. |
| **Zero-ORM state machine** | **`milpa/state-machine`** (this package) | Immutable declarative graphs, terminal states, guards, OCP extensions, single-save `StateRunner`, and state-aware filtered queries over `milpa/data`. |
| ORM data-driven workflow | `milpa/workflow` | Doctrine ORM-backed database tables for dynamically configured enterprise approval workflows. |
| Your app | your plugins / operations | Domain entities, state machine declaration, and governed operations calling `StateRunner`. |

## Requirements

- PHP **≥ 8.3**
- [`milpa/data`](https://packagist.org/packages/milpa/data) **≥ 0.3 < 1.0**
- Nothing else — zero ORM, zero database driver, zero framework runtime coupling

## Documentation

**Full API reference: [getmilpa.github.io/state-machine](https://getmilpa.github.io/state-machine/)** —
generated straight from the source DocBlocks and dressed with the Milpa design system.

Bundled agent skill: [`skills/state-machine/SKILL.md`](skills/state-machine/SKILL.md).

## Contributing

Contributions are welcome — see [CONTRIBUTING.md](CONTRIBUTING.md). Please report security
issues via [SECURITY.md](SECURITY.md), and note that this project follows a
[Code of Conduct](CODE_OF_CONDUCT.md).

## License

[Apache-2.0](LICENSE) © Rodrigo Vicente - TeamX Agency.

---

Milpa is designed, built, and maintained by **[Rodrigo Vicente - TeamX Agency](https://teamx.agency/?utm_source=github&utm_medium=readme&utm_campaign=milpa&utm_content=state-machine)**.
