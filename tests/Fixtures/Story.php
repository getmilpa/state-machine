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

namespace Milpa\StateMachine\Tests\Fixtures;

use Milpa\Data\EntityInterface;

/** An immutable record whose pause metadata must survive a repository round trip. */
final readonly class Story implements EntityInterface
{
    public function __construct(
        public int $id,
        public string $status,
        public ?string $pausedFrom = null,
        public ?string $pauseReason = null,
        public int $score = 0,
    ) {
    }

    public function id(): int
    {
        return $this->id;
    }

    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public static function fromArray(array $row): static
    {
        return new self($row['id'], $row['status'], $row['pausedFrom'], $row['pauseReason'], $row['score']);
    }
}
