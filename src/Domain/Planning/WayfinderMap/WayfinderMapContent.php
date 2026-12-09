<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderMap;

/**
 * Class WayfinderMapContent
 *
 * Retains the normalized narrative separately from the semantic event envelope
 */
final readonly class WayfinderMapContent
{
    public string $destination;
    public string $doneCondition;

    /**
     * Constructs WayfinderMapContent
     *
     * Rejects blank, oversized or malformed narrative sections
     */
    public function __construct(string $destination, string $doneCondition)
    {
        $this->destination = self::normalize($destination);
        $this->doneCondition = self::normalize($doneCondition);
    }

    /**
     * Computes the digest of the version-one canonical payload bytes
     */
    public function digest(): string
    {
        return hash('sha256', json_encode(
            ['destination' => $this->destination, 'done_condition' => $this->doneCondition],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));
    }

    /**
     * Normalizes line endings and outer whitespace without removing Markdown
     */
    private static function normalize(string $section): string
    {
        if (strlen($section) > 16000 || preg_match('//u', $section) !== 1) {
            throw new WayfinderMapInputRejected('Invalid Wayfinder map content.');
        }

        $section = trim(str_replace(["\r\n", "\r"], "\n", $section), " \t\n");
        if ($section === '' || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $section) === 1) {
            throw new WayfinderMapInputRejected('Invalid Wayfinder map content.');
        }

        return $section;
    }
}
