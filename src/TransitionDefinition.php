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
 * Immutable declaration of one named transition between declared states.
 *
 * @phpstan-type Description array{name: string, from: list<string>, to: string|null, guarded: bool, dynamic: bool, allowedTargets?: list<string>}
 */
final readonly class TransitionDefinition
{
    /**
     * A fixed destination is known at declaration time. A resolver reads the guarded entity and context.
     *
     * @param list<string>                                                                       $from
     * @param null|Closure(EntityInterface|null, array<string, mixed>): (string|null)            $guard
     * @param null|Closure(EntityInterface|null, array<string, mixed>): (string|BackedEnum|null) $toResolver
     * @param list<string>|null                                                                  $allowedTargets
     */
    public function __construct(
        public string $name,
        public array $from,
        public ?string $to,
        public ?Closure $guard = null,
        public ?string $refusalMessage = null,
        public ?Closure $toResolver = null,
        public ?array $allowedTargets = null,
    ) {
        if (($to === null) === ($toResolver === null)) {
            throw new StateMachineException('A transition needs exactly one destination or resolver.');
        }
        if ($to !== null && $allowedTargets !== null) {
            throw new StateMachineException('Only a dynamic transition accepts allowedTargets.');
        }
    }

    /** Whether the destination depends on the entity or context. */
    public function isDynamic(): bool
    {
        return $this->toResolver !== null;
    }

    /**
     * Resolve a normalized candidate. The machine still checks membership in its own graph.
     *
     * @internal
     *
     * @param array<string, mixed> $context
     */
    public function resolveTarget(?EntityInterface $entity, array $context): ?string
    {
        if ($this->toResolver === null) {
            return $this->to;
        }
        $target = self::candidate(($this->toResolver)($entity, $context));
        if ($this->allowedTargets !== null && !\in_array($target, $this->allowedTargets, true)) {
            return null;
        }

        return $target;
    }

    private static function candidate(mixed $value): ?string
    {
        if (!\is_string($value) && !$value instanceof BackedEnum) {
            return null;
        }

        try {
            return StateMachine::normalizeState($value);
        } catch (StateMachineException) {
            return null;
        }
    }

    /**
     * Serializes the transition structure without runtime closures for inspection or UI rendering.
     *
     * @return Description
     */
    public function describe(): array
    {
        return [
            'name' => $this->name,
            'from' => $this->from,
            'to' => $this->to,
            'guarded' => $this->guard !== null,
            'dynamic' => $this->isDynamic(),
            ...($this->allowedTargets === null ? [] : ['allowedTargets' => $this->allowedTargets]),
        ];
    }
}
