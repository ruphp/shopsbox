<?php

declare(strict_types=1);

namespace App\Tests\System\Application\Service;

use App\System\Application\Service\OwnerHelpProgress;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OwnerHelpProgressTest extends TestCase
{
    public const USER = '11111111-1111-4111-8111-111111111111';
    public const STORE = '22222222-2222-4222-8222-222222222222';

    public static function identity(): array
    {
        return ['userId' => self::USER, 'storeId' => self::STORE];
    }

    public static function snapshot(): array
    {
        $parser = new OwnerHelpProgress(); $catalog = OwnerHelpCatalogTest::payload();
        return ['version' => 2, 'pathname' => '/owner', 'contextKey' => $parser->contextKey(14, self::identity()),
            'tours' => [['id' => 4, 'revision' => $parser->revision($catalog['tours'][0]), 'stepId' => null, 'completed' => false, 'stateVersion' => 0, 'updatedAt' => null]],
            'articles' => [['id' => 2, 'lastViewedAt' => null]],
        ];
    }

    public function testDeterministicContextAndRevisionAndExactSnapshot(): void
    {
        $parser = new OwnerHelpProgress(); $catalog = OwnerHelpCatalogTest::payload(); $snapshot = self::snapshot();
        self::assertSame(hash('sha256', json_encode([14, 'shopsbox-owner', self::USER, self::STORE], JSON_THROW_ON_ERROR)), $snapshot['contextKey']);
        self::assertSame(hash('sha256', '[{"id":5,"selector":"[data-help=\\"overview.heading\\"]","position":2}]'), $snapshot['tours'][0]['revision']);
        self::assertSame($snapshot, $parser->parse(json_encode($snapshot, JSON_THROW_ON_ERROR), '/owner', $snapshot['contextKey'], $catalog));
        $snapshot['tours'][0]['stepId'] = 5; $snapshot['tours'][0]['completed'] = true; $snapshot['tours'][0]['stateVersion'] = 2; $snapshot['tours'][0]['updatedAt'] = '2026-12-04T12:00:00Z';
        $response = ['version' => 2, 'eventId' => self::USER, 'progress' => $snapshot];
        self::assertSame($response, $parser->eventResponse(json_encode($response, JSON_THROW_ON_ERROR), self::USER, '/owner', $snapshot['contextKey'], $catalog));
        self::assertNotSame($snapshot['contextKey'], $parser->contextKey(14, ['userId' => self::STORE, 'storeId' => self::STORE]));
        self::assertNotSame($snapshot['contextKey'], $parser->contextKey(14, ['userId' => self::USER, 'storeId' => self::USER]));
    }

    #[DataProvider('invalidSnapshots')]
    public function testOtherActorsForeignObjectsAndMalformedSnapshotsAreRejected(array $snapshot): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new OwnerHelpProgress())->parse(json_encode($snapshot, JSON_THROW_ON_ERROR), '/owner', self::snapshot()['contextKey'], OwnerHelpCatalogTest::payload());
    }

    public static function invalidSnapshots(): iterable
    {
        $p = self::snapshot(); $p['contextKey'] = str_repeat('a', 64); yield [$p];
        $p = self::snapshot(); $p['userId'] = self::USER; yield [$p];
        $p = self::snapshot(); $p['pathname'] = '/owner/products'; yield [$p];
        $p = self::snapshot(); $p['tours'][0]['id'] = 99; yield [$p];
        $p = self::snapshot(); $p['tours'][0]['revision'] = str_repeat('a', 64); yield [$p];
        $p = self::snapshot(); $p['tours'][0]['stepId'] = 99; yield [$p];
        $p = self::snapshot(); $p['tours'][0]['completed'] = true; yield [$p];
        $p = self::snapshot(); $p['tours'][0]['stateVersion'] = -1; yield [$p];
        $p = self::snapshot(); $p['articles'][0]['lastViewedAt'] = '2026-02-31T00:00:00Z'; yield [$p];
        $p = self::snapshot(); $p['articles'][0]['id'] = 99; yield [$p];
        $p = self::snapshot(); $p['articles'][] = $p['articles'][0]; yield [$p];
    }
}
