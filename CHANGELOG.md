# Changelog

All notable changes to `milpa/state-machine` are documented in this file.

## [Unreleased]

### Added

- Initial zero-ORM declarative state machine (`StateMachine`, `TransitionDefinition`, `TransitionCode`, `TransitionResult`, `TransitionEvent`, `StateMachineException`) and persisting/querying runner (`StateRunner`) over `milpa/data` (`RepositoryInterface`).
- Support for string and `BackedEnum` states, terminal states (automatically excluded from `StateRunner::active()` and `groupedByState()`), transition guards, natural-key lookups (`findUnique`, `exists`, `applyByKey`), and post-save `TransitionEvent` hooks.
- `type: milpa-capability` and `extra.milpa.capability` contract (`id: state-machine`, `provides: [domain.state-machine]`) plus bundled `skills/state-machine/SKILL.md` for governed agents.
