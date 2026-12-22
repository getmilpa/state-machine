# Changelog

All notable changes to `milpa/state-machine` are documented in this file.

## [0.1.0](https://github.com/getmilpa/state-machine/compare/v0.2.0...v0.1.0) (2026-12-22)


### Features

* scaffold milpa/state-machine zero-ORM capability package ([f623501](https://github.com/getmilpa/state-machine/commit/f623501cb93d046a6b2dbb400d6ccd00d99a10f2))
* **state:** resolve dynamic targets and save domain changes once ([#12](https://github.com/getmilpa/state-machine/issues/12)) ([e4ef119](https://github.com/getmilpa/state-machine/commit/e4ef11929bd40e9b03218bbb77f87da2b2e93957))


### Bug Fixes

* **manifest:** disambiguate capability briefing against overlapping family packages ([#7](https://github.com/getmilpa/state-machine/issues/7)) ([1b72623](https://github.com/getmilpa/state-machine/commit/1b72623e8ee8a45d788694f57718e8ad233f6d2d))
* neutralize skill and readme examples and export-ignore tests ([#5](https://github.com/getmilpa/state-machine/issues/5)) ([bd67a80](https://github.com/getmilpa/state-machine/commit/bd67a807590d73aa75c26540b42a9bcb4725abfa))
* turn capability briefing into a zero-round-trip micro-contract ([#2](https://github.com/getmilpa/state-machine/issues/2)) ([2abd4f2](https://github.com/getmilpa/state-machine/commit/2abd4f265f4b68e7b7f9a2afc220ad9e91bbbb53))


### Miscellaneous Chores

* bootstrap the first release at 0.1.0 ([d67faf5](https://github.com/getmilpa/state-machine/commit/d67faf57c6470e053e520694cab05c699ac24fff))

## [0.2.0](https://github.com/getmilpa/state-machine/compare/v0.1.4...v0.2.0) (2026-12-22)


### Features

* **state:** resolve dynamic targets and save domain changes once ([#12](https://github.com/getmilpa/state-machine/issues/12)) ([e4ef119](https://github.com/getmilpa/state-machine/commit/e4ef11929bd40e9b03218bbb77f87da2b2e93957))

## [0.1.4](https://github.com/getmilpa/state-machine/compare/v0.1.3...v0.1.4) (2026-12-19)

### Bug Fixes

* Run the release guard directly when Release Please creates a release and exclude the publishing run from the wait.
* Reject incomplete checks or active workflows when the release guard times out.

## [0.1.3](https://github.com/getmilpa/state-machine/compare/v0.1.2...v0.1.3) (2026-12-16)


### Bug Fixes

* **manifest:** disambiguate capability briefing against overlapping family packages ([#7](https://github.com/getmilpa/state-machine/issues/7)) ([1b72623](https://github.com/getmilpa/state-machine/commit/1b72623e8ee8a45d788694f57718e8ad233f6d2d))

## [0.1.2](https://github.com/getmilpa/state-machine/compare/v0.1.1...v0.1.2) (2026-12-14)


### Bug Fixes

* neutralize skill and readme examples and export-ignore tests ([#5](https://github.com/getmilpa/state-machine/issues/5)) ([bd67a80](https://github.com/getmilpa/state-machine/commit/bd67a807590d73aa75c26540b42a9bcb4725abfa))

## [0.1.1](https://github.com/getmilpa/state-machine/compare/v0.1.0...v0.1.1) (2026-12-14)


### Bug Fixes

* turn capability briefing into a zero-round-trip micro-contract ([#2](https://github.com/getmilpa/state-machine/issues/2)) ([2abd4f2](https://github.com/getmilpa/state-machine/commit/2abd4f265f4b68e7b7f9a2afc220ad9e91bbbb53))

## 0.1.0 (2026-12-13)


### Features

* scaffold milpa/state-machine zero-ORM capability package ([f623501](https://github.com/getmilpa/state-machine/commit/f623501cb93d046a6b2dbb400d6ccd00d99a10f2))


### Miscellaneous Chores

* bootstrap the first release at 0.1.0 ([d67faf5](https://github.com/getmilpa/state-machine/commit/d67faf57c6470e053e520694cab05c699ac24fff))

## [Unreleased]

### Added

- Initial zero-ORM declarative state machine (`StateMachine`, `TransitionDefinition`, `TransitionCode`, `TransitionResult`, `TransitionEvent`, `StateMachineException`) and persisting/querying runner (`StateRunner`) over `milpa/data` (`RepositoryInterface`).
- Support for string and `BackedEnum` states, terminal states (automatically excluded from `StateRunner::active()` and `groupedByState()`), transition guards, natural-key lookups (`findUnique`, `exists`, `applyByKey`), and post-save `TransitionEvent` hooks.
- `type: milpa-capability` and `extra.milpa.capability` contract (`id: state-machine`, `provides: [domain.state-machine]`) plus bundled `skills/state-machine/SKILL.md` for governed agents.
