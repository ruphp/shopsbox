<?php

declare(strict_types=1);

namespace App\Tests\System\Application\Service;

use App\System\Application\Service\OwnerHelpEvent;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OwnerHelpEventTest extends TestCase
{
    public static function event(): array
    {
        return ['version' => 2, 'pathname' => '/owner', 'eventId' => '11111111-1111-4111-8111-111111111111', 'event' => 'tour_started', 'objectId' => 4, 'stepId' => 5, 'revision' => str_repeat('a', 64), 'expectedStateVersion' => 0];
    }

    public function testTypedMinimalEventsContainNoActorOrFormValues(): void
    {
        $event = self::event();
        self::assertSame($event, (new OwnerHelpEvent())->parse(json_encode($event, JSON_THROW_ON_ERROR)));
        $event['event'] = 'article_opened'; $event['stepId'] = $event['revision'] = $event['expectedStateVersion'] = null;
        self::assertSame($event, (new OwnerHelpEvent())->parse(json_encode($event, JSON_THROW_ON_ERROR)));
    }

    #[DataProvider('invalidEvents')]
    public function testInjectedIdentityAndMalformedStateAreRejected(array $event): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new OwnerHelpEvent())->parse(json_encode($event, JSON_THROW_ON_ERROR));
    }

    public static function invalidEvents(): iterable
    {
        foreach (['userId', 'storeId', 'publicKey', 'profile', 'html', 'csrf'] as $key) { $event = self::event(); $event[$key] = 'private'; yield [$event]; }
        foreach (['event' => 'tour_skipped', 'eventId' => 'not-uuid', 'pathname' => '/owner?token=x', 'expectedStateVersion' => -1, 'objectId' => '4', 'revision' => str_repeat('A', 64), 'stepId' => null] as $key => $value) { $event = self::event(); $event[$key] = $value; yield [$event]; }
        $event = self::event(); $event['event'] = 'article_opened'; yield [$event];
        $event = self::event(); $event['expectedStateVersion'] = null; yield [$event];
    }
}
