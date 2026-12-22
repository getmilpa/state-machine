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

use Milpa\Data\EntityInterface;
use Milpa\StateMachine\StateMachine;
use Milpa\StateMachine\StateMachineException;
use Milpa\StateMachine\Tests\Fixtures\OrderEntity;
use Milpa\StateMachine\Tests\Fixtures\OrderStatus;
use Milpa\StateMachine\TransitionCode;
use PHPUnit\Framework\TestCase;

final class StateMachineTest extends TestCase
{
    public function testDefinesGraphWithActiveAndTerminalStatesAndBackedEnums(): void
    {
        $machine = StateMachine::define()
            ->state(OrderStatus::Draft)
            ->state(OrderStatus::Paid)
            ->state(OrderStatus::Shipped)
            ->terminal(OrderStatus::Cancelled)
            ->transition('pay', from: [OrderStatus::Draft], to: OrderStatus::Paid)
            ->transition('ship', from: [OrderStatus::Paid], to: OrderStatus::Shipped)
            ->transition('cancel', from: [OrderStatus::Draft, OrderStatus::Paid], to: OrderStatus::Cancelled);

        self::assertSame(['draft', 'paid', 'shipped', 'cancelled'], $machine->states());
        self::assertSame(['draft', 'paid', 'shipped'], $machine->activeStates());
        self::assertSame(['cancelled'], $machine->terminalStates());
        self::assertSame(['pay', 'ship', 'cancel'], $machine->transitions());
        self::assertTrue($machine->hasState(OrderStatus::Draft));
        self::assertFalse($machine->hasState('unknown'));
        self::assertTrue($machine->isTerminal(OrderStatus::Cancelled));
        self::assertFalse($machine->isTerminal(OrderStatus::Draft));
        self::assertTrue($machine->hasTransition('pay'));
        self::assertFalse($machine->hasTransition('refund'));
        self::assertSame(['pay', 'cancel'], $machine->allowedFrom(OrderStatus::Draft));
        self::assertSame([], $machine->allowedFrom(OrderStatus::Cancelled));
        self::assertSame([], $machine->allowedFrom('undeclared'));
        self::assertNotNull($machine->transitionDefinition('pay'));
        self::assertNull($machine->transitionDefinition('missing'));

        $described = $machine->describe();
        self::assertSame(['draft', 'paid', 'shipped', 'cancelled'], $described['states']);
        self::assertSame(['draft', 'paid', 'shipped'], $described['active']);
        self::assertSame(['cancelled'], $described['terminal']);
        self::assertCount(3, $described['transitions']);
        self::assertSame([
            'name' => 'pay',
            'from' => ['draft'],
            'to' => 'paid',
            'guarded' => false,
            'dynamic' => false,
        ], $described['transitions'][0]);
    }

    public function testOcpExtensionLeavesBaseGraphUntouched(): void
    {
        $base = StateMachine::define()
            ->state('available')
            ->state('lent')
            ->transition('lend', from: ['available'], to: 'lent')
            ->transition('return', from: ['lent'], to: 'available');

        $extended = $base
            ->terminal('retired')
            ->transition('retire', from: ['available'], to: 'retired', refusalMessage: 'Cannot retire while lent.');

        self::assertFalse($base->hasState('retired'));
        self::assertFalse($base->hasTransition('retire'));
        self::assertTrue($extended->isTerminal('retired'));
        self::assertTrue($extended->hasTransition('retire'));
        self::assertTrue($extended->canTransition('available', 'retire'));
        self::assertFalse($extended->canTransition('lent', 'retire'));
        self::assertFalse($extended->canTransition('retired', 'lend'));
    }

    public function testEvaluateRefusesUnknownTerminalInvalidAndGuardedTransitions(): void
    {
        $machine = StateMachine::define()
            ->state(OrderStatus::Draft)
            ->state(OrderStatus::Paid)
            ->terminal(OrderStatus::Cancelled)
            ->transition(
                name: 'pay',
                from: [OrderStatus::Draft],
                to: OrderStatus::Paid,
                guard: static function (?EntityInterface $entity, array $context): ?string {
                    if ($entity instanceof OrderEntity && $entity->amountCents <= 0) {
                        return 'Order amount must be positive.';
                    }
                    if (($context['authorized'] ?? true) === false) {
                        return 'Payment authorization required.';
                    }

                    return null;
                },
            )
            ->transition('cancel', from: [OrderStatus::Draft], to: OrderStatus::Cancelled, refusalMessage: 'Only draft orders can be cancelled.');

        $unknown = $machine->evaluate(OrderStatus::Draft, 'ship');
        self::assertFalse($unknown->ok);
        self::assertSame(TransitionCode::UnknownTransition, $unknown->code);
        self::assertSame([
            'ok' => false,
            'code' => 'unknown_transition',
            'error' => 'Transition "ship" is not defined on this state machine.',
            'from' => 'draft',
        ], $unknown->toResponse());

        $terminal = $machine->evaluate(OrderStatus::Cancelled, 'pay');
        self::assertFalse($terminal->ok);
        self::assertSame(TransitionCode::TerminalState, $terminal->code);

        $invalid = $machine->evaluate(OrderStatus::Paid, 'cancel');
        self::assertFalse($invalid->ok);
        self::assertSame(TransitionCode::InvalidState, $invalid->code);
        self::assertSame('Only draft orders can be cancelled.', $invalid->error);

        $zeroOrder = new OrderEntity(1, 'ORD-1', OrderStatus::Draft, 0);
        $guardEntity = $machine->evaluate(OrderStatus::Draft, 'pay', $zeroOrder);
        self::assertFalse($guardEntity->ok);
        self::assertSame(TransitionCode::GuardRefused, $guardEntity->code);
        self::assertSame('Order amount must be positive.', $guardEntity->error);

        $validOrder = new OrderEntity(2, 'ORD-2', OrderStatus::Draft, 2500);
        $guardContext = $machine->evaluate(OrderStatus::Draft, 'pay', $validOrder, ['authorized' => false]);
        self::assertFalse($guardContext->ok);
        self::assertSame(TransitionCode::GuardRefused, $guardContext->code);
        self::assertSame('Payment authorization required.', $guardContext->error);

        $ok = $machine->evaluate(OrderStatus::Draft, 'pay', $validOrder);
        self::assertTrue($ok->ok);
        self::assertSame(TransitionCode::Applied, $ok->code);
        self::assertSame('draft', $ok->from);
        self::assertSame('paid', $ok->to);
        self::assertSame('ORD-2', $ok->toResponse('order')['order']['code']);
    }

    public function testDuplicateOriginsAreDeduplicatedAndInvalidDefinitionsThrow(): void
    {
        $machine = StateMachine::define()
            ->state('open')
            ->state('closed')
            ->transition('close', from: ['open', 'open'], to: 'closed');

        $def = $machine->transitionDefinition('close');
        self::assertNotNull($def);
        self::assertSame(['open'], $def->from);
    }

    public function testThrowsOnEmptyStateName(): void
    {
        $this->expectException(StateMachineException::class);
        StateMachine::define()->state('   ');
    }

    public function testThrowsOnEmptyTransitionName(): void
    {
        $this->expectException(StateMachineException::class);
        StateMachine::define()->state('a')->transition(' ', from: ['a'], to: 'a');
    }

    public function testThrowsOnDuplicateTransitionName(): void
    {
        $this->expectException(StateMachineException::class);
        StateMachine::define()
            ->state('a')
            ->state('b')
            ->transition('go', from: ['a'], to: 'b')
            ->transition('go', from: ['b'], to: 'a');
    }

    public function testThrowsOnEmptyOrigins(): void
    {
        $this->expectException(StateMachineException::class);
        StateMachine::define()->state('a')->transition('go', from: [], to: 'a');
    }

    public function testThrowsOnUndeclaredOriginState(): void
    {
        $this->expectException(StateMachineException::class);
        StateMachine::define()->state('a')->transition('go', from: ['ghost'], to: 'a');
    }

    public function testThrowsOnUndeclaredDestinationState(): void
    {
        $this->expectException(StateMachineException::class);
        StateMachine::define()->state('a')->transition('go', from: ['a'], to: 'ghost');
    }

    public function testThrowsOnOutgoingTransitionFromTerminalState(): void
    {
        $this->expectException(StateMachineException::class);
        StateMachine::define()
            ->state('a')
            ->terminal('done')
            ->transition('reopen', from: ['done'], to: 'a');
    }

    public function testThrowsWhenMarkingStateWithOutgoingTransitionsTerminal(): void
    {
        $this->expectException(StateMachineException::class);
        StateMachine::define()
            ->state('a')
            ->state('b')
            ->transition('go', from: ['a'], to: 'b')
            ->terminal('a');
    }
}
