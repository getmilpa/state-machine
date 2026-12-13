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

namespace Milpa\StateMachine\Tests;

use Milpa\Data\FileRepository;
use Milpa\Data\InMemoryRepository;
use Milpa\StateMachine\StateMachine;
use Milpa\StateMachine\StateMachineException;
use Milpa\StateMachine\StateRunner;
use Milpa\StateMachine\Tests\Fixtures\OrderEntity;
use Milpa\StateMachine\Tests\Fixtures\OrderStatus;
use Milpa\StateMachine\TransitionCode;
use Milpa\StateMachine\TransitionEvent;
use PHPUnit\Framework\TestCase;

final class StateRunnerTest extends TestCase
{
    private function orderMachine(): StateMachine
    {
        return StateMachine::define()
            ->state(OrderStatus::Draft)
            ->state(OrderStatus::Paid)
            ->state(OrderStatus::Shipped)
            ->terminal(OrderStatus::Cancelled)
            ->transition('pay', from: [OrderStatus::Draft], to: OrderStatus::Paid)
            ->transition('ship', from: [OrderStatus::Paid], to: OrderStatus::Shipped)
            ->transition('cancel', from: [OrderStatus::Draft], to: OrderStatus::Cancelled);
    }

    public function testApplyPersistsTransitionEmitsEventAndRefusesInvalidWithoutMutatingStorage(): void
    {
        /** @var InMemoryRepository<OrderEntity> $repo */
        $repo = new InMemoryRepository(OrderEntity::class);
        $id = $repo->save(new OrderEntity(null, 'ORD-100', OrderStatus::Draft, 5000));

        /** @var list<TransitionEvent<OrderEntity>> $events */
        $events = [];
        $runner = new StateRunner(
            machine: $this->orderMachine(),
            repository: $repo,
            stateOf: static fn (OrderEntity $o): OrderStatus => $o->status,
            withState: static fn (OrderEntity $o, string $next): OrderEntity => $o->withStatus(OrderStatus::from($next)),
            onTransition: static function (TransitionEvent $event) use (&$events): void {
                $events[] = $event;
            },
        );

        self::assertSame($this->orderMachine()->states(), $runner->machine()->states());

        // Refused transition leaves storage and event log untouched
        $refused = $runner->apply($id, 'ship');
        self::assertFalse($refused->ok);
        self::assertSame(TransitionCode::InvalidState, $refused->code);
        self::assertCount(0, $events);
        $stored = $repo->find($id);
        self::assertNotNull($stored);
        self::assertSame(OrderStatus::Draft, $stored->status);

        // Missing entity refuses with NotFound
        $missing = $runner->apply(999, 'pay');
        self::assertFalse($missing->ok);
        self::assertSame(TransitionCode::NotFound, $missing->code);
        self::assertArrayNotHasKey('from', $missing->toResponse());

        // Valid transition persists and emits TransitionEvent
        $applied = $runner->apply($id, 'pay', ['actor' => 'operator']);
        self::assertTrue($applied->ok);
        self::assertSame(TransitionCode::Applied, $applied->code);
        self::assertNotNull($applied->entity);
        self::assertSame(OrderStatus::Paid, $applied->entity->status);
        self::assertCount(1, $events);
        self::assertSame($id, $events[0]->entityId);
        self::assertSame('pay', $events[0]->transition);
        self::assertSame('draft', $events[0]->from);
        self::assertSame('paid', $events[0]->to);
        self::assertSame(['actor' => 'operator'], $events[0]->context);

        $reloaded = $repo->find($id);
        self::assertNotNull($reloaded);
        self::assertSame(OrderStatus::Paid, $reloaded->status);
    }

    public function testFilteredQueriesActiveExcludesTerminalAndNaturalKeyHelpersWorkAcrossFileRepository(): void
    {
        $tmpDir = sys_get_temp_dir() . '/milpa-sm-' . bin2hex(random_bytes(4));
        mkdir($tmpDir, 0o777, true);
        $file = $tmpDir . '/orders.json';

        try {
            /** @var FileRepository<OrderEntity> $repo */
            $repo = new FileRepository($file, OrderEntity::class);
            $repo->save(new OrderEntity(null, 'A-1', OrderStatus::Draft, 100));
            $repo->save(new OrderEntity(null, 'A-2', OrderStatus::Paid, 200));
            $repo->save(new OrderEntity(null, 'A-3', OrderStatus::Draft, 300));

            $runner = new StateRunner(
                machine: $this->orderMachine(),
                repository: $repo,
                stateOf: static fn (OrderEntity $o): OrderStatus => $o->status,
                withState: static fn (OrderEntity $o, string $next): OrderEntity => $o->withStatus(OrderStatus::from($next)),
            );

            self::assertTrue($runner->exists(static fn (OrderEntity $o): bool => $o->code === 'A-3'));
            self::assertFalse($runner->exists(static fn (OrderEntity $o): bool => $o->code === 'A-99'));

            $byKey = $runner->applyByKey(
                predicate: static fn (OrderEntity $o): bool => $o->code === 'A-3',
                transition: 'cancel',
            );
            self::assertTrue($byKey->ok);
            self::assertSame('cancelled', $byKey->to);

            $missingKey = $runner->applyByKey(
                predicate: static fn (OrderEntity $o): bool => $o->code === 'NOPE',
                transition: 'cancel',
                notFoundMessage: 'Order NOPE not found.',
            );
            self::assertFalse($missingKey->ok);
            self::assertSame(TransitionCode::NotFound, $missingKey->code);
            self::assertSame('Order NOPE not found.', $missingKey->error);

            // Fresh FileRepository instance proves real on-disk persistence
            /** @var FileRepository<OrderEntity> $freshRepo */
            $freshRepo = new FileRepository($file, OrderEntity::class);
            $freshRunner = new StateRunner(
                machine: $this->orderMachine(),
                repository: $freshRepo,
                stateOf: static fn (OrderEntity $o): OrderStatus => $o->status,
                withState: static fn (OrderEntity $o, string $next): OrderEntity => $o->withStatus(OrderStatus::from($next)),
            );

            $drafts = $freshRunner->inState(OrderStatus::Draft);
            self::assertCount(1, $drafts);
            self::assertSame('A-1', $drafts[0]->code);
            self::assertSame([], $freshRunner->inState());

            $nonDraft = $freshRunner->excludingStates(OrderStatus::Draft);
            self::assertCount(2, $nonDraft);
            self::assertSame(['A-2', 'A-3'], array_map(static fn (OrderEntity $o): string => $o->code, $nonDraft));

            // active() automatically hides terminal Cancelled order A-3
            $active = $freshRunner->active();
            self::assertCount(2, $active);
            self::assertSame(['A-1', 'A-2'], array_map(static fn (OrderEntity $o): string => $o->code, $active));

            $groupedActive = $freshRunner->groupedByState();
            self::assertSame(['draft', 'paid', 'shipped'], array_keys($groupedActive));
            self::assertCount(1, $groupedActive['draft']);
            self::assertCount(1, $groupedActive['paid']);
            self::assertCount(0, $groupedActive['shipped']);

            $groupedAll = $freshRunner->groupedByState(includeTerminal: true);
            self::assertSame(['draft', 'paid', 'shipped', 'cancelled'], array_keys($groupedAll));
            self::assertCount(1, $groupedAll['cancelled']);
        } finally {
            @unlink($file);
            @rmdir($tmpDir);
        }
    }

    public function testInStateRefusesUndeclaredState(): void
    {
        /** @var InMemoryRepository<OrderEntity> $repo */
        $repo = new InMemoryRepository(OrderEntity::class);
        $runner = new StateRunner(
            machine: $this->orderMachine(),
            repository: $repo,
            stateOf: static fn (OrderEntity $o): OrderStatus => $o->status,
            withState: static fn (OrderEntity $o, string $next): OrderEntity => $o->withStatus(OrderStatus::from($next)),
        );

        $this->expectException(StateMachineException::class);
        $runner->inState('typo_state');
    }
}
