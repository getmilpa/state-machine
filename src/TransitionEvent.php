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

use Milpa\Data\EntityInterface;

/**
 * Immutable record emitted after {@see StateRunner} persists a valid state transition.
 *
 * @template T of EntityInterface
 */
final readonly class TransitionEvent
{
    /**
     * Builds an immutable post-persistence transition event.
     *
     * @param T                    $entity
     * @param array<string, mixed> $context
     */
    public function __construct(
        public int|string $entityId,
        public string $transition,
        public string $from,
        public string $to,
        public EntityInterface $entity,
        public array $context = [],
    ) {
    }
}
