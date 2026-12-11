<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Projects;

use App\Adapter\Http\Attribute\JsonBody;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\SourceChangeReason;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\WorktreeId;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthenticationContext;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Routing\RouteContext;
use stdClass;

/**
 * Class ProjectInput
 *
 * Maps closed transport values without granting authority
 */
final readonly class ProjectInput
{
    /**
     * Returns middleware-verified invocation authentication
     */
    public static function authentication(ServerRequestInterface $request): AuthenticationContext
    {
        $authentication = $request->getAttribute(AuthenticationContext::class);
        if (!$authentication instanceof AuthenticationContext) {
            throw new AuthenticationRequired();
        }

        return $authentication;
    }

    /**
     * Maps a canonical non-nil Workspace identity
     */
    public static function workspace(ServerRequestInterface $request): WorkspaceId
    {
        return WorkspaceId::fromString(self::identity($request, 'workspace_id'));
    }

    /**
     * Maps a canonical non-nil Project identity
     */
    public static function project(ServerRequestInterface $request): ProjectId
    {
        return ProjectId::fromString(self::identity($request, 'project_id'));
    }

    /**
     * Maps a canonical non-nil enrolled Host identity
     */
    public static function host(string $id): HostId
    {
        return HostId::fromString(self::canonicalId($id));
    }

    /**
     * Maps a canonical Worktree identifier
     */
    public static function worktree(string $id): WorktreeId
    {
        return WorktreeId::fromString(self::canonicalId($id));
    }

    /**
     * Maps explicit bounded source evidence
     *
     * @param array<string, mixed> $input
     */
    public static function sources(array $input): ProjectSources
    {
        $primary = $input['primary_source'] ?? null;
        $equivalent = $input['equivalent_sources'] ?? [];
        if (
            ($primary !== null && !$primary instanceof stdClass) || !is_array($equivalent)
            || !array_is_list($equivalent) || count($equivalent) > 7
        ) {
            throw new ProjectInputRejected();
        }
        $sources = [];
        foreach ($equivalent as $source) {
            if (!$source instanceof stdClass) {
                throw new ProjectInputRejected();
            }
            $sources[] = SourceDescriptor::fromInput((array) $source);
        }

        return new ProjectSources($primary === null ? null : SourceDescriptor::fromInput((array) $primary), $sources);
    }

    /**
     * Reads the closed body already validated by the API pipeline
     *
     * @return array<string, mixed>
     */
    public static function transitionBody(ServerRequestInterface $request): array
    {
        /** @var array<string, mixed> $input */
        $input = $request->getAttribute(JsonBody::class);

        return $input;
    }

    /**
     * Maps a strictly bounded positive expected revision
     */
    public static function revision(mixed $value): int
    {
        if (!is_int($value) || $value < 1 || $value > 2147483647) {
            throw new ProjectInputRejected();
        }

        return $value;
    }

    /**
     * Maps the supported change reasons without retaining arbitrary text
     */
    public static function sourceChangeReason(mixed $value): SourceChangeReason
    {
        return (is_string($value) ? SourceChangeReason::tryFrom($value) : null) ?? throw new ProjectInputRejected();
    }

    /**
     * Maps replacement source evidence, keeping upstream separate from equivalence
     *
     * @param array<string, mixed> $input
     */
    public static function sourceChange(array $input): ProjectSources
    {
        $sources = self::sources($input);
        $upstream = $input['upstream_source'] ?? null;
        if (!array_key_exists('primary_source', $input) || ($upstream !== null && !$upstream instanceof stdClass)) {
            throw new ProjectInputRejected();
        }

        return new ProjectSources(
            $sources->getPrimary(),
            $sources->getEquivalent(),
            $upstream === null ? null : SourceDescriptor::fromInput((array) $upstream)
        );
    }

    /**
     * Rejects aliases and noncanonical route identifiers
     */
    private static function identity(ServerRequestInterface $request, string $name): string
    {
        return self::canonicalId((string) RouteContext::fromRequest($request)->getRoute()?->getArgument($name));
    }

    /**
     * Validates exact identifier bytes before typed construction
     */
    private static function canonicalId(string $id): string
    {
        if (!preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D', $id)) {
            throw new ProjectInputRejected();
        }

        return $id;
    }
}
