<?php

declare(strict_types=1);

namespace App\Adapter\Console;

use App\Domain\Authorization\MembershipState;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Class ConsoleUserOutput
 *
 * Renders only safe inspected state and bounded corrective guidance
 */
final class ConsoleUserOutput
{
    /**
     * Returns known membership separately from unconfirmed audit and execution outcome
     */
    public static function failure(
        OutputInterface $output,
        MembershipState $outcome,
        string $operatorId,
        string $roleId,
        string $fallback,
        bool $suggestCorrection = true
    ): void {
        $text = $fallback;
        $knownUserId = $outcome->knownUserId();
        if ($knownUserId !== null) {
            $correction = './bin/console user:role:add --internal --operator='.$operatorId;
            $correction .= ' --user='.$knownUserId->toString().' --role='.$roleId;
            $text = json_encode([
                'status'     => 'partial_or_uncertain',
                'user_id'    => $knownUserId->toString(),
                'role_id'    => $roleId,
                'assignment' => $outcome->assignment(),
                'audit'      => $outcome->audit(),
                ...($suggestCorrection ? [
                    'correction' => $correction
                ] : [])
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        }
        $output->writeln($text, OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET);
    }
}
