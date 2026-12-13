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
 * Immutable outcome of evaluating or applying a state transition.
 *
 * @template-covariant T of EntityInterface
 */
final readonly class TransitionResult
{
    /**
     * Builds a transition result value object.
     *
     * @param T|null $entity
     */
    private function __construct(
        public bool $ok,
        public TransitionCode $code,
        public string $transition,
        public ?EntityInterface $entity = null,
        public ?string $from = null,
        public ?string $to = null,
        public ?string $error = null,
    ) {
    }

    /**
     * Builds an approved or persisted transition result.
     *
     * @template U of EntityInterface
     *
     * @param U|null $entity
     *
     * @return self<U>
     */
    public static function applied(
        ?EntityInterface $entity,
        string $transition,
        string $from,
        string $to,
    ): self {
        return new self(
            ok: true,
            code: TransitionCode::Applied,
            transition: $transition,
            entity: $entity,
            from: $from,
            to: $to,
        );
    }

    /**
     * Builds a refused transition result carrying a typed code and human-readable reason.
     *
     * @template U of EntityInterface
     *
     * @param U|null $entity
     *
     * @return self<U>
     */
    public static function refused(
        TransitionCode $code,
        string $transition,
        string $error,
        ?string $from = null,
        ?EntityInterface $entity = null,
    ): self {
        return new self(
            ok: false,
            code: $code,
            transition: $transition,
            entity: $entity,
            from: $from,
            error: $error,
        );
    }

    /**
     * Projects the result into a standard Milpa operation response array (`ok`, `code`, and either
     * transition details or `error`).
     *
     * @return array<string, mixed>
     */
    public function toResponse(?string $entityKey = null): array
    {
        if (!$this->ok) {
            $payload = [
                'ok' => false,
                'code' => $this->code->value,
                'error' => $this->error ?? 'Transition refused.',
            ];
            if ($this->from !== null) {
                $payload['from'] = $this->from;
            }

            return $payload;
        }

        $payload = [
            'ok' => true,
            'code' => $this->code->value,
            'transition' => $this->transition,
            'from' => $this->from,
            'to' => $this->to,
        ];
        if ($entityKey !== null && $this->entity !== null) {
            $payload[$entityKey] = $this->entity->toArray();
        }

        return $payload;
    }
}
