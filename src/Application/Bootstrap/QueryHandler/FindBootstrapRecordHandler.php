<?php

declare(strict_types=1);

namespace App\Application\Bootstrap\QueryHandler;

use App\Application\Bootstrap\BootstrapEvidenceLookup;
use App\Application\Bootstrap\View\BootstrapRecordView;
use App\Domain\Bootstrap\Query\FindBootstrapRecord;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;

/**
 * Class FindBootstrapRecordHandler
 *
 * Reconciles a retained User ID with permanent bootstrap evidence
 */
final readonly class FindBootstrapRecordHandler implements QueryHandler
{
    /**
     * Constructs FindBootstrapRecordHandler
     */
    public function __construct(private BootstrapEvidenceLookup $bootstrapEvidenceLookup)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return FindBootstrapRecord::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): ?BootstrapRecordView
    {
        /** @var FindBootstrapRecord $query */
        $query = $queryMessage->payload();
        $userId = $query->getUserId();
        $delivery = $this->bootstrapEvidenceLookup->findOriginalDelivery($userId);

        return $delivery === null ? null : new BootstrapRecordView($userId, $delivery);
    }
}
