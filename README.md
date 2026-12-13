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
    ->state('available')
    ->state('lent')
    ->transition('lend', from: ['available'], to: 'lent', refusalMessage: 'Already lent.')
    ->transition('return', from: ['lent'], to: 'available', refusalMessage: 'Not currently lent.');

$runner = new StateRunner(
    machine: $machine,
    repository: new FileRepository('/var/data/tools.json', Tool::class),
    stateOf: static fn (Tool $t): string => $t->status,
    withState: static fn (Tool $t, string $next): Tool => $t->withStatus($next),
);

$result = $runner->apply($id, 'lend');
// $result->ok === true · $result->toResponse('tool') => ['ok' => true, 'code' => 'applied', ...]

// A second lend refuses cleanly with TransitionCode::InvalidState — storage is untouched.
$again = $runner->apply($id, 'lend');
// $again->toResponse() => ['ok' => false, 'code' => 'invalid_state', 'error' => 'Already lent.', 'from' => 'lent']

// Filtered listing — lent items never leak into available listings.
$available = $runner->inState('available');
```

## Open/Closed extension without editing prior rules

Every builder method on `StateMachine` returns a **new immutable instance**, leaving the base graph
untouched. Adding a terminal state in an extension automatically protects prior transitions and
excludes terminal entities from `active()` and `groupedByState()` with **zero changes to existing
operations**:

```php
$extended = $machine
    ->terminal('retired')
    ->transition('retire', from: ['available'], to: 'retired', refusalMessage: 'Cannot retire while lent.');

// $machine->hasState('retired') === false (original graph untouched)
// $extended->canTransition('retired', 'lend') === false (terminal state refuses all outgoing transitions)
// $extendedRunner->active() automatically omits retired tools
```

Invalid graph definitions fail closed at definition time (`StateMachineException`): empty state or
transition names, duplicate transition names, undeclared states, or outgoing transitions leaving a
terminal state are refused before any runtime call executes.

## Typed outcomes and state-aware queries

### Transition outcomes (`TransitionCode`)

| Code | Meaning | Storage mutated? |
|---|---|---|
| `applied` | Valid transition persisted via `RepositoryInterface::save()` | Yes |
| `not_found` | No entity exists for the given id or natural-key predicate | No |
| `unknown_transition` | Transition name is not declared on this `StateMachine` | No |
| `terminal_state` | Entity is already in a `terminal()` state | No |
| `invalid_state` | Current state is not in the transition's declared `from` list | No |
| `guard_refused` | The transition's guard callable returned a refusal reason | No |

### Query and lookup helpers (`StateRunner`)

| Method | What it answers |
|---|---|
| `inState(...$states)` | Stored entities currently in any of the declared states (throws on undeclared state typos) |
| `excludingStates(...$states)` | Stored entities not in any of the declared states |
| `active()` | Stored entities in any non-terminal state (OCP-safe when new terminal states are added) |
| `groupedByState(bool $includeTerminal = false)` | Entities grouped by declared state key in insertion order |
| `findUnique(callable $predicate)` / `exists(callable $predicate)` | Natural-key lookup and uniqueness checks without hand-rolled loops |
| `applyByKey(callable $predicate, string $transition)` | Natural-key lookup + atomic transition in one call |

An optional `onTransition` callback receives an immutable `TransitionEvent` **only after
persistence succeeds**, providing a clean audit or event-dispatch seam without coupling this
package to any event bus.

## What lives where

| Layer | Package | Owns |
|---|---|---|
| Persistence | [`milpa/data`](https://packagist.org/packages/milpa/data) | `EntityInterface` and `RepositoryInterface` (`File`, `Sqlite`, `Mysql`, `InMemory`) — equality-only storage, zero ORM. |
| **Zero-ORM state machine** | **`milpa/state-machine`** (this package) | Immutable declarative graphs, terminal states, guards, OCP extensions, atomic `StateRunner`, and state-aware filtered queries over `milpa/data`. |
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
