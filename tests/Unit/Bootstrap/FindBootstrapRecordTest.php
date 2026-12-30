<?php

declare(strict_types=1);

namespace Tests\Unit\Bootstrap;

use App\Application\Bootstrap\BootstrapEvidenceLookup;
use App\Application\Bootstrap\QueryHandler\FindBootstrapRecordHandler;
use App\Application\Bootstrap\View\BootstrapRecordView;
use App\Domain\Bootstrap\Query\FindBootstrapRecord;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class FindBootstrapRecordTest
 */
final class FindBootstrapRecordTest extends TestCase
{
    /**
     * Looks up the preserved original delivery by the retained User ID without current User state
     */
    #[DataProvider('recordStates')]
    public function testReturnsTheMatchingHistoricalRecord(bool $hasRecord): void
    {
        $user = UserId::generate();
        $delivery = $hasRecord ? ActivationDeliveryId::generate() : null;
        $input = ['user_id' => $user->toString()];
        $query = FindBootstrapRecord::fromArray($input);
        self::assertSame($input, $query->toArray());
        $evidenceLookup = $this->createMock(BootstrapEvidenceLookup::class);
        $evidenceLookup->expects(self::once())->method('findOriginalDelivery')->with($user)->willReturn($delivery);
        $record = new FindBootstrapRecordHandler($evidenceLookup)->handle(QueryMessage::create($query));

        if ($delivery === null) {
            self::assertNull($record);

            return;
        }
        self::assertInstanceOf(BootstrapRecordView::class, $record);
        self::assertTrue($record->getUserId()->equals($user));
        self::assertTrue($record->getOriginalDeliveryId()->equals($delivery));
    }

    /**
     * Supplies historical evidence states
     *
     * @return iterable<array{bool}>
     */
    public static function recordStates(): iterable
    {
        yield [false];
        yield [true];
    }

    /**
     * Requires the retained User ID in serialized query input
     */
    public function testRejectsMissingSerializedUserId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FindBootstrapRecord::fromArray([]);
    }
}
