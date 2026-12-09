<?php

declare(strict_types=1);

namespace App\Domain\Planning;

use InvalidArgumentException;

/**
 * Class PlanningNarrative
 *
 * Defines the canonical bytes and validation of a bounded Markdown-capable narrative section
 */
final class PlanningNarrative
{
    /**
     * Normalizes line endings and outer whitespace without removing Markdown
     */
    public static function normalize(string $section): string
    {
        if (strlen($section) > 16000 || preg_match('//u', $section) !== 1) {
            throw new InvalidArgumentException('Invalid Planning narrative.');
        }

        $section = trim(str_replace(["\r\n", "\r"], "\n", $section), " \t\n");
        if ($section === '' || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $section) === 1) {
            throw new InvalidArgumentException('Invalid Planning narrative.');
        }

        return $section;
    }
}
