<?php

declare(strict_types=1);

namespace App\Application\Workspace\Host\QueryHandler;

use App\Application\Workspace\Host\View\HostView;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Host\Query\FindInitialHost;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class FindInitialHostHandler
 */
final readonly class FindInitialHostHandler implements QueryHandler
{
    /**
     * Constructs FindInitialHostHandler
     */
    public function __construct(private HostRepository $hostRepository)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return FindInitialHost::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): ?HostView
    {
        /** @var FindInitialHost $query */
        $query = $queryMessage->payload();
        if ($queryMessage->payloadType()->toClassName() !== FindInitialHost::class) {
            throw new InvalidArgumentException('Unexpected Host query.');
        }
        $host = $this->hostRepository->findInitial();

        return $host === null ? null : new HostView(
            $host->getId(),
            $host->getWorkspaceId(),
            $host->getEnrolledAt(),
            $host->getRevision()
        );
    }
}
