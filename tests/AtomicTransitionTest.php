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
use Milpa\Data\InMemoryRepository;
use Milpa\Data\RepositoryInterface;
use Milpa\StateMachine\StateMachine;
use Milpa\StateMachine\StateMachineException;
use Milpa\StateMachine\StateRunner;
use Milpa\StateMachine\Tests\Fixtures\OrderEntity;
use Milpa\StateMachine\Tests\Fixtures\OrderStatus;
use Milpa\StateMachine\Tests\Fixtures\Story;
use Milpa\StateMachine\TransitionCode;
use Milpa\StateMachine\TransitionEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AtomicTransitionTest extends TestCase
{
    /** @var RepositoryInterface<Story> */
    private RepositoryInterface $spy;
    private int $saveCalls = 0;
    private StateMachine $machine;

    protected function setUp(): void
    {
        $store = new InMemoryRepository(Story::class);
        $store->save(new Story(7, 'draft'));
        $spy = $this->createStub(RepositoryInterface::class);
        $spy->method('find')->willReturnCallback($store->find(...));
        $spy->method('all')->willReturnCallback($store->all(...));
        $spy->method('save')->willReturnCallback(function (EntityInterface $story) use ($store): int|string {
            ++$this->saveCalls;
            self::assertInstanceOf(Story::class, $story, 'A different entity class reached save.');

            return $store->save($story);
        });
        $this->spy = $spy;
        $this->machine = StateMachine::define()->state('draft')->state('review')->state('paused')
            ->transition('pause', ['draft', 'review'], 'paused', static fn ($item, $context) => $context['deny'] ?? null)
            ->transition(
                'resume',
                ['paused'],
                static fn (?EntityInterface $item) => $item instanceof Story ? $item->pausedFrom : null,
                allowedTargets: ['review', OrderStatus::Draft],
            );
    }

    public function testPauseAndResumeEachSaveStateAndPayloadOnce(): void
    {
        $events = [];
        $runner = new StateRunner(
            $this->machine,
            $this->spy,
            static fn (Story $s): string => $s->status,
            static fn (Story $s, string $to, array $context): Story => $to === 'paused'
                ? new Story($s->id, $to, $s->status, $context['reason'])
                : new Story($s->id, $to, score: $s->score),
            function (TransitionEvent $event) use (&$events): void {
                self::assertEquals($this->spy->find(7), $event->entity);
                $events[] = $event;
            },
        );
        $context = ['reason' => 'check references', 'score' => 93];
        $pause = $runner->apply(7, 'pause', $context, static function (Story $s, string $to, array $data) use ($context): Story {
            self::assertSame('paused', $to);
            self::assertSame($context, $data);
            self::assertSame($to, $s->status);
            self::assertSame('draft', $s->pausedFrom);
            self::assertSame($context['reason'], $s->pauseReason);

            return new Story($s->id, $to, $s->pausedFrom, $s->pauseReason, $data['score']);
        });

        self::assertTrue($pause->ok);
        self::assertSame(1, $this->saveCalls);
        self::assertEquals(new Story(7, 'paused', 'draft', 'check references', 93), $this->spy->find(7));
        self::assertSame($context, $events[0]->context);
        self::assertSame($pause->entity, $events[0]->entity);

        $resume = $runner->applyByKey(
            static fn (Story $s): bool => $s->id === 7,
            'resume',
            ['bonus' => 2],
            'No story.',
            static function (Story $s, string $to, array $context): Story {
                self::assertSame('draft', $to);
                self::assertNull($s->pausedFrom);

                return new Story($s->id, $to, score: $s->score + $context['bonus']);
            },
        );
        self::assertSame('draft', $resume->to);
        self::assertSame(2, $this->saveCalls);
        self::assertEquals(new Story(7, 'draft', score: 95), $this->spy->find(7));
        self::assertCount(2, $events);
        self::assertSame('draft', $events[1]->to);
        self::assertSame($resume->entity, $events[1]->entity);
    }

    public function testLegacyWriterGetsExactlyTwoArguments(): void
    {
        $writer = static function (Story $s, string $to): Story {
            if (\func_num_args() !== 2) {
                throw new \ArgumentCountError('Expected exactly two arguments.');
            }

            return new Story($s->id, $to);
        };
        $runner = new StateRunner($this->machine, $this->spy, static fn (Story $s) => $s->status, $writer);
        $result = $runner->apply(
            7,
            'pause',
            ['score' => 43],
            mutate: static fn (Story $s, string $to, array $data) => new Story($s->id, $to, score: $data['score']),
        );

        self::assertEquals(new Story(7, 'paused', score: 43), $result->entity);
        self::assertSame(1, $this->saveCalls);
    }

    public function testVariadicWriterReceivesContextEvenWithTwoDeclaredParameters(): void
    {
        $writer = static function (Story $s, mixed ...$args): Story {
            self::assertSame(['paused', ['reason' => 'review']], $args);

            return new Story($s->id, ' paused ', $s->status, $args[1]['reason']);
        };
        $runner = new StateRunner($this->machine, $this->spy, static fn (Story $s) => $s->status, $writer);
        self::assertTrue($runner->apply(7, 'pause', ['reason' => 'review'])->ok);
        self::assertSame(1, $this->saveCalls);
        self::assertSame('review', $this->spy->find(7)?->pauseReason);
    }

    public function testGuardAndLookupFailuresNeverCallWritersOrPersist(): void
    {
        $never = static fn (): never => self::fail('A refused transition ran a writer or event.');
        $runner = new StateRunner($this->machine, $this->spy, static fn (Story $s) => $s->status, $never, $never);
        self::assertSame(TransitionCode::GuardRefused, $runner->apply(7, 'pause', ['deny' => 'blocked'], $never)->code);
        self::assertSame(TransitionCode::NotFound, $runner->apply(0, 'pause', mutate: $never)->code);
        self::assertSame('missing', $runner->applyByKey(static fn () => false, 'pause', [], 'missing', $never)->error);
        self::assertSame(0, $this->saveCalls);
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidTargets(): iterable
    {
        yield 'absent' => [null];
        yield 'blank' => [" \t"];
        yield 'empty' => [''];
        yield 'integer' => [7];
        yield 'array' => [['paused']];
        yield 'object' => [new \stdClass()];
        yield 'undeclared' => ['lost'];
        yield 'outside allowed targets' => ['review'];
    }

    #[DataProvider('invalidTargets')]
    public function testInvalidTargetsProduceRefusalsWithoutWrites(mixed $target): void
    {
        $machine = $this->machine->transition('choose', ['draft'], static fn () => $target, allowedTargets: ['paused']);
        $never = static fn (): never => self::fail('Invalid targets cannot reach a writer or event.');
        $runner = new StateRunner($machine, $this->spy, static fn (Story $s) => $s->status, $never, $never);

        $result = $runner->apply(7, 'choose', mutate: $never);
        self::assertFalse($result->ok);
        self::assertSame(TransitionCode::InvalidTarget, $result->code);
        self::assertSame('invalid_target', $result->toResponse()['code']);
        self::assertSame('draft', $result->from);
        self::assertNull($result->to);
        self::assertEquals($this->spy->find(7), $result->entity);
        self::assertSame(0, $this->saveCalls);
    }

    private static function stateOf(EntityInterface $s): string
    {
        return $s instanceof Story ? $s->status : 'paused';
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function invalidUpdates(): iterable
    {
        foreach (['withState', 'mutate'] as $step) {
            yield $step . ' wrong state' => [$step, new Story(7, 'review')];
            yield $step . ' missing state' => [$step, new Story(7, '  ')];
            yield $step . ' different class' => [$step, new OrderEntity(7, 'other', OrderStatus::Draft)];
            yield $step . ' non-entity' => [$step, null];
        }
    }

    #[DataProvider('invalidUpdates')]
    public function testBothUpdatesAreValidatedBeforeAnySave(string $step, mixed $bad): void
    {
        $runner = new StateRunner(
            $this->machine,
            $this->spy,
            // The other class would pass a state-only check.
            self::stateOf(...),
            static fn (Story $s, string $to) => $step === 'withState' ? $bad : new Story($s->id, $to),
            static fn () => self::fail('No event may be emitted.'),
        );
        try {
            $runner->apply(7, 'pause', mutate: static function () use ($bad, $step): mixed {
                self::assertSame('mutate', $step, 'The second callback must not mask a broken first update.');

                return $bad;
            });
            self::fail('An invalid update was accepted.');
        } catch (StateMachineException $e) {
            self::assertStringContainsString($step, $e->getMessage());
            self::assertSame(0, $this->saveCalls);
            self::assertEquals(new Story(7, 'draft'), $this->spy->find(7));
        }
    }
}
