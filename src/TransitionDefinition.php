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

use Closure;
use Milpa\Data\EntityInterface;

/**
 * Immutable declaration of one named transition between declared states.
 */
final readonly class TransitionDefinition
{
    /**
     * Builds an immutable transition declaration.
     *
     * @param list<string>                                                            $from
     * @param null|Closure(EntityInterface|null, array<string, mixed>): (string|null) $guard
     */
    public function __construct(
        public string $name,
        public array $from,
        public string $to,
        public ?Closure $guard = null,
        public ?string $refusalMessage = null,
    ) {
    }

    /**
     * Serializes the transition structure without runtime closures for inspection or UI rendering.
     *
     * @return array{name: string, from: list<string>, to: string, guarded: bool}
     */
    public function describe(): array
    {
        return [
            'name' => $this->name,
            'from' => $this->from,
            'to' => $this->to,
            'guarded' => $this->guard !== null,
        ];
    }
}
