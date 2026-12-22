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
use Milpa\StateMachine\Tests\Fixtures\OrderStatus;
use Milpa\StateMachine\Tests\Fixtures\Story;
use Milpa\StateMachine\TransitionCode;
use Milpa\StateMachine\TransitionDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DynamicTargetTest extends TestCase
{
    public function testOnlyAnEligibleGuardedTransitionResolvesAndItResolvesOnce(): void
    {
        $log = [];
        $item = new Story(7, 'paused', 'draft');
        $base = StateMachine::define()->state('paused')->state('draft')->terminal('cancelled');
        $machine = $base->transition(
            'resume',
            ['paused'],
            static function (?EntityInterface $entity, array $context) use (&$log, $item): OrderStatus {
                $log[] = 'resolve';
                self::assertSame($item, $entity);
                self::assertSame(['resume' => true], $context);

                return OrderStatus::Draft;
            },
            static function (?EntityInterface $entity, array $context) use (&$log): ?string {
                $log[] = 'guard';

                return isset($context['resume']) ? null : 'Still paused.';
            },
            allowedTargets: [OrderStatus::Draft, ' draft ', OrderStatus::Cancelled],
        );
        self::assertFalse($base->hasTransition('resume'));
        self::assertSame(TransitionCode::UnknownTransition, $machine->evaluate('paused', 'missing')->code);
        self::assertSame(TransitionCode::TerminalState, $machine->evaluate('cancelled', 'resume')->code);
        self::assertSame(TransitionCode::InvalidState, $machine->evaluate('draft', 'resume')->code);
        self::assertSame([], $log);
        self::assertSame(TransitionCode::GuardRefused, $machine->evaluate('paused', 'resume')->code);
        self::assertSame(['guard'], $log);

        $definition = $machine->transitionDefinition('resume');
        self::assertNotNull($definition);
        self::assertTrue($definition->isDynamic());
        self::assertNull($definition->to);
        self::assertSame([
            'name' => 'resume',
            'from' => ['paused'],
            'to' => null,
            'guarded' => true,
            'dynamic' => true,
            'allowedTargets' => ['draft', 'cancelled'],
        ], $machine->describe()['transitions'][0]);
        self::assertSame($machine->describe(), json_decode(json_encode($machine->describe(), \JSON_THROW_ON_ERROR), true));
        $result = $machine->evaluate('paused', 'resume', $item, ['resume' => true]);
        self::assertSame(['guard', 'guard', 'resolve'], $log);
        self::assertSame(TransitionCode::Applied, $result->code);
        self::assertSame('draft', $result->to);
    }

    public function testUnrestrictedResolverStillNeedsADeclaredTargetEvenWithoutAnEntity(): void
    {
        $machine = StateMachine::define()->state('paused')->terminal('done')
            ->transition('choose', ['paused'], static fn (?EntityInterface $e, array $c) => $c['to'] ?? null, refusalMessage: 'No destination.');
        self::assertArrayNotHasKey('allowedTargets', $machine->describe()['transitions'][0]);
        self::assertFalse($machine->canTransition('paused', 'choose'));
        $invalid = $machine->evaluate('paused', 'choose', context: ['to' => 'missing']);
        self::assertSame(TransitionCode::InvalidTarget, $invalid->code);
        self::assertSame('No destination.', $invalid->error);
        self::assertSame('done', $machine->evaluate('paused', 'choose', context: ['to' => ' done '])->to);
        self::assertSame('missing', $machine->state('missing')->evaluate('paused', 'choose', context: ['to' => 'missing'])->to);
    }

    public function testCallableStringsKeepTheirStaticMeaning(): void
    {
        $machine = StateMachine::define()->state('open')->state('trim')->transition('finish', ['open'], 'trim');
        $definition = $machine->transitionDefinition('finish');
        self::assertNotNull($definition);
        self::assertFalse($definition->isDynamic());
        self::assertSame('trim', $definition->describe()['to']);
        self::assertSame('trim', $machine->evaluate('open', 'finish')->to);
    }

    /** @return iterable<string, array{array<array-key, mixed>}> */
    public static function invalidLists(): iterable
    {
        yield 'empty list' => [[]];
        yield 'map' => [['state' => 'open']];
        yield 'empty name' => [[' ']];
        yield 'undeclared second state' => [['open', 'missing']];
        yield 'invalid type' => [[true]];
    }

    #[DataProvider('invalidLists')]
    public function testTargetsAreCheckedAtDeclaration(mixed $targets): void
    {
        $this->expectException(StateMachineException::class);
        StateMachine::define()->state('open')->transition('go', ['open'], static fn () => 'open', allowedTargets: $targets);
    }

    public function testFixedDestinationsRejectEvenAMatchingList(): void
    {
        $this->expectException(StateMachineException::class);
        $this->expectExceptionMessage('Only a dynamic transition');
        StateMachine::define()->state('open')->transition('go', ['open'], 'open', allowedTargets: ['open']);
    }

    public function testADeclarationCannotOmitBothDestinationAndResolver(): void
    {
        $this->expectException(StateMachineException::class);
        new TransitionDefinition('go', ['open'], null);
    }

    public function testADeclarationCannotHaveTwoDestinations(): void
    {
        $this->expectException(StateMachineException::class);
        new TransitionDefinition('go', ['open'], 'open', toResolver: static fn () => 'open');
    }
}
