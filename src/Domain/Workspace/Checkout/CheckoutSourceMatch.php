<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\SourceDescriptor;

/**
 * Enum CheckoutSourceMatch
 *
 * Describes advisory claims for the human's selected Project, not link authority
 */
enum CheckoutSourceMatch: string
{
    case SELECTED_PROJECT = 'selected_project_source_match';
    case SOURCE_FREE_SELECTION = 'source_free_explicit_selection';
    case FORK_UPSTREAM = 'fork_upstream_requires_resolution';
    case NO_MATCH = 'no_approved_source_match';
    case OTHER_PROJECT = 'other_project_source_requires_resolution';

    /**
     * Determines the match without consulting persistence
     *
     * @phpstan-param list<SourceDescriptor> $sources
     */
    public static function decide(Project $project, array $sources, bool $hasOtherOwner): self
    {
        if ($sources === [] && !$project->hasSourceClaims()) {
            return self::SOURCE_FREE_SELECTION;
        }
        foreach ($sources as $source) {
            if ($project->matchesUpstream($source)) {
                return self::FORK_UPSTREAM;
            }
        }
        if ($hasOtherOwner) {
            return self::OTHER_PROJECT;
        }
        foreach ($sources as $source) {
            if ($project->claimsSource($source)) {
                return self::SELECTED_PROJECT;
            }
        }

        return self::NO_MATCH;
    }

    /**
     * Identifies which observations still need a claim lookup
     *
     * @phpstan-param list<SourceDescriptor> $sources
     *
     * @return list<SourceDescriptor>
     */
    public static function unclaimedSources(Project $project, array $sources): array
    {
        foreach ($sources as $source) {
            if ($project->matchesUpstream($source)) {
                return [];
            }
        }

        return array_values(array_filter(
            $sources,
            static fn(SourceDescriptor $source): bool => !$project->claimsSource($source)
        ));
    }

    /**
     * Checks whether an explanation permits a physical proposal for the selected Project
     */
    public static function allowsLink(string $reason): bool
    {
        return self::tryFrom($reason)?->allowsLinkSelection() ?? false;
    }

    /**
     * Checks whether a source match permits a physical proposal
     */
    public function allowsLinkSelection(): bool
    {
        return $this === self::SELECTED_PROJECT || $this === self::SOURCE_FREE_SELECTION;
    }
}
