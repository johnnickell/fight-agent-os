<?php

declare(strict_types=1);

namespace Fight\Tooling;

use Throwable;

/**
 * Class RetirementStatus
 *
 * Keeps native retirement observations separate when a later effect is held
 */
final class RetirementStatus
{
    /**
     * Reports each independently verifiable state without turning a failed probe into absence
     *
     * @phpstan-param array<string,callable():string> $probes
     * @return array<string,string>
     */
    public static function observe(array $probes): array
    {
        $result = [];
        foreach ($probes as $name => $probe) {
            try {
                $result[$name] = $probe();
            } catch (Throwable) {
                $result[$name] = 'unknown';
            }
        }

        return $result;
    }
}
