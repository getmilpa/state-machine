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

/**
 * Sample immutable entity implementing {@see EntityInterface} for state-machine tests.
 */
final readonly class OrderEntity implements EntityInterface
{
    public function __construct(
        public int|string|null $id,
        public string $code,
        public OrderStatus $status,
        public int $amountCents = 0,
    ) {
    }

    public function id(): int|string|null
    {
        return $this->id;
    }

    public function withStatus(OrderStatus $status): self
    {
        return new self(
            id: $this->id,
            code: $this->code,
            status: $status,
            amountCents: $this->amountCents,
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status->value,
            'amount_cents' => $this->amountCents,
        ];
    }

    public static function fromArray(array $row): static
    {
        $rawId = $row['id'] ?? null;
        $id = \is_int($rawId) || \is_string($rawId) ? $rawId : null;
        $code = \is_string($row['code'] ?? null) ? $row['code'] : '';
        $rawStatus = \is_string($row['status'] ?? null) ? $row['status'] : OrderStatus::Draft->value;
        $amount = \is_int($row['amount_cents'] ?? null) ? $row['amount_cents'] : 0;

        return new self(
            id: $id,
            code: $code,
            status: OrderStatus::from($rawStatus),
            amountCents: $amount,
        );
    }
}
