<?php

declare(strict_types=1);

namespace Tooling\Planning;

use Fight\Runtime\Native;
use InvalidArgumentException;
use RuntimeException;

/**
 * Class PlanningArchive
 *
 * Archives explicitly selected Planning records and repairs their Markdown references
 */
final class PlanningArchive
{
    private const RECORDS = ['tasks' => 'TASK', 'tickets' => 'TICKET', 'epics' => 'EPIC'];
    private const CHILDREN = ['tickets' => ['tasks', 'ticket'], 'epics' => ['tickets', 'epic']];
    private const TERMINAL = ['done', 'wontfix'];
    private const LINK = '~(!?\[[^\]]*\]\()([^\s)]+)(\))~u';

    private readonly string $planning;

    /**
     * Constructs PlanningArchive
     */
    public function __construct(private readonly string $root)
    {
        $this->planning = $root.'/planning';
    }

    /**
     * Runs the archive and applies it only when explicitly requested
     *
     * @param string $kind Archive record kind
     * @param string[] $identifiers Selected record IDs or Wayfinder map name
     * @param boolean $apply Allow archive writes
     *
     * @phpstan-param list<string> $identifiers
     */
    public function run(string $kind, array $identifiers, bool $apply): int
    {
        $moves = match (true) {
            isset(self::RECORDS[$kind]) => $this->archiveRecords($kind, $identifiers),
            $kind === 'wayfinder'       => $this->archiveWayfinder($identifiers),
            default                    => throw new InvalidArgumentException('unknown archive kind: '.$kind)
        };
        foreach ($moves as $destination) {
            if (file_exists($destination)) {
                throw new InvalidArgumentException('an archive destination already exists');
            }
        }

        $action = $apply ? 'Archive' : 'Would archive';
        foreach ($moves as $source => $destination) {
            echo "$action: ".$this->relative($source).' -> '.$this->relative($destination)."\n";
        }
        if (!$apply) {
            echo "Dry run only. Re-run with --apply after reviewing these moves.\n";

            return 0;
        }

        // Preflight the same PHP entry point that will refresh the views, without requiring current views.
        $refresh = [PHP_BINARY, '-n', $this->root.'/scripts/planning_portfolio.php'];
        [$exitCode, , $error] = Native::process([...$refresh, '--help'], $this->root, capture: true);
        fwrite(STDERR, $error);
        if ($exitCode !== 0) {
            return $exitCode;
        }
        $git = ['git', '-c', 'safe.directory='.$this->root];
        [$exitCode, $checkout] = Native::process(
            [...$git, 'rev-parse', '--show-toplevel'],
            $this->root,
            capture: true
        );
        Native::require($exitCode === 0 && rtrim($checkout, "\n") === $this->root, 'Cannot read checkout Git metadata');

        foreach ($moves as $source => $destination) {
            $directory = dirname($destination);
            Native::require(
                is_dir($directory) || @mkdir($directory, 0777, true),
                'Cannot create '.$this->relative($directory)
            );
            Native::require(
                @rename($source, $destination),
                'Cannot move '.$this->relative($source).' to '.$this->relative($destination)
            );
        }
        $this->rewriteLinks($moves, $git);
        [$exitCode] = Native::process([...$refresh, '--write'], $this->root);

        return $exitCode;
    }

    /**
     * Gets terminal TASKs, TICKETs or EPICs and checks their live children
     *
     * @param string $kind Archive record kind
     * @param string[] $identifiers Selected record IDs
     *
     * @phpstan-param list<string> $identifiers
     * @return array<string, string>
     */
    private function archiveRecords(string $kind, array $identifiers): array
    {
        $current = $this->records($kind);
        $selected = [];
        foreach ($identifiers as $identifier) {
            $selected[] = $current[$identifier] ?? throw new InvalidArgumentException("'$identifier'");
        }
        foreach ($selected as [$path, $fields]) {
            $this->requireTerminal($path, $fields);
        }
        if (isset(self::CHILDREN[$kind])) {
            [$childKind, $parentField] = self::CHILDREN[$kind];
            $children = [];
            foreach ($this->records($childKind) as [$path, $fields]) {
                $children[$fields[$parentField] ?? ''][] = [$path, $fields];
            }
            foreach ($identifiers as $identifier) {
                foreach ($children[$identifier] ?? [] as [$path, $fields]) {
                    $this->requireTerminal($path, $fields);
                }
            }
        }

        $moves = [];
        foreach ($selected as [$path]) {
            $moves[$path] = $this->planning.'/'.$kind.'/archive/'.basename($path);
        }

        return $moves;
    }

    /**
     * Gets live records by their frontmatter identifier
     *
     * @return array<string, array{string, array<string, string>}>
     */
    private function records(string $kind): array
    {
        $directory = $this->planning.'/'.$kind;
        if (!is_dir($directory)) {
            return [];
        }
        $records = [];
        $suffix = '-'.self::RECORDS[$kind].'.md';
        foreach (scandir($directory, SCANDIR_SORT_NONE) ?: [] as $name) {
            if (!str_ends_with($name, $suffix)) {
                continue;
            }
            $path = $directory.'/'.$name;
            $text = $this->readMarkdown($path);
            if (!str_starts_with($text, "---\n")) {
                continue;
            }
            $parts = explode('---', $text, 3);
            if (count($parts) !== 3) {
                throw new InvalidArgumentException($this->relative($path).' has unclosed frontmatter');
            }
            $fields = [];
            foreach (explode("\n", $parts[1]) as $line) {
                $entry = explode(':', $line, 2);
                if (count($entry) === 2) {
                    $fields[trim($entry[0])] = trim($entry[1]);
                }
            }
            if (($fields['id'] ?? '') !== '') {
                $records[$fields['id']] = [$path, $fields];
            }
        }

        return $records;
    }

    /**
     * Validates that a record is terminal
     *
     * @param string $path Record path
     * @param array<string, string> $fields Record frontmatter
     */
    private function requireTerminal(string $path, array $fields): void
    {
        if (!in_array($fields['status'] ?? '', self::TERMINAL, true)) {
            throw new InvalidArgumentException($this->relative($path).' is not terminal');
        }
    }

    /**
     * Gets a closed map, its closed decision tickets and any matching research
     *
     * @param string[] $identifiers Selected Wayfinder map name
     *
     * @phpstan-param list<string> $identifiers
     * @return array<string, string>
     */
    private function archiveWayfinder(array $identifiers): array
    {
        if (count($identifiers) !== 1) {
            throw new InvalidArgumentException('archive wayfinder accepts exactly one map name');
        }
        [$name] = $identifiers;
        $wayfinder = $this->planning.'/wayfinder';
        $path = $wayfinder.'/'.$name.(str_ends_with($name, '.md') ? '' : '.md');
        if (!is_file($path)) {
            throw new InvalidArgumentException('unknown Wayfinder map: '.$name);
        }
        $text = $this->readMarkdown($path);
        $label = $this->relative($path);
        if (!$this->isClosed($text)) {
            throw new InvalidArgumentException($label.' is not Closed');
        }
        if (!preg_match('~^## Frontier\s*\n+None\.~m', $text)) {
            throw new InvalidArgumentException($label.' still has a Wayfinder frontier');
        }
        preg_match_all('~\]\(tickets/(WF-\d{3}[^)#]+\.md)\)~', $text, $matches);
        if ($matches[1] === []) {
            throw new InvalidArgumentException($label.' has no linked decision tickets');
        }
        foreach ($matches[1] as $name) {
            $ticket = $wayfinder.'/tickets/'.$name;
            if (!is_file($ticket) || !$this->isClosed($this->readMarkdown($ticket))) {
                throw new InvalidArgumentException($label.' has unresolved decision tickets');
            }
        }
        if (!preg_match('~\]\(\.\./(?:epics|tickets|tasks)/~', $text)) {
            throw new InvalidArgumentException($label.' lacks a linked implementation handoff');
        }

        $moves = [$path => $wayfinder.'/archive/maps/'.basename($path)];
        foreach ($matches[1] as $name) {
            $moves[$wayfinder.'/tickets/'.$name] = $wayfinder.'/tickets/archive/'.basename($name);
            $research = basename($name, '.md').'-research.md';
            if (is_file($wayfinder.'/research/'.$research)) {
                $moves[$wayfinder.'/research/'.$research] = $wayfinder.'/research/archive/'.$research;
            }
        }

        return $moves;
    }

    /**
     * Checks a Wayfinder status label without regard to case
     */
    private function isClosed(string $text): bool
    {
        return preg_match('~^\*\*Status:\*\*\s*(.+?)\s*$~m', $text, $match) === 1
            && strcasecmp(trim($match[1]), 'closed') === 0;
    }

    /**
     * Updates links from tracked and unignored Markdown after relocating records
     *
     * @param array<string, string> $moves Source paths and their destinations
     * @param string[] $git Git command and checkout options
     *
     * @phpstan-param list<string> $git
     */
    private function rewriteLinks(array $moves, array $git): void
    {
        [$exitCode, $inventory] = Native::process(
            [...$git, 'ls-files', '--cached', '--others', '--exclude-standard', '-z'],
            $this->root,
            capture: true
        );
        Native::require($exitCode === 0, 'Cannot list checkout Markdown');
        $normalized = [];
        foreach ($moves as $from => $to) {
            $normalized[Native::canonical($from)] = Native::canonical($to);
        }
        $sources = array_flip($normalized);
        $documents = [];
        foreach (explode("\0", $inventory) as $name) {
            $path = $this->root.'/'.$name;
            if (str_ends_with($name, '.md') && is_file($path)) {
                $documents[Native::canonical($path)] = $this->readMarkdown($path, afterMove: true);
            }
        }
        foreach ($documents as $path => $text) {
            $oldSource = $sources[$path] ?? $path;
            $replace = function (array $match) use ($oldSource, $path, $normalized): string {
                [$target, $anchor] = array_pad(explode('#', $match[2], 2), 2, null);
                if ($target === '' || preg_match('~^(?:/|https?:|mailto:)~', $target)) {
                    return $match[0];
                }
                $oldTarget = Native::canonical(dirname($oldSource).'/'.$target);
                $newTarget = $normalized[$oldTarget] ?? $oldTarget;
                if ($oldSource === $path && $oldTarget === $newTarget) {
                    return $match[0];
                }
                $relative = $this->relativeLink(dirname($path), $newTarget);

                return $match[1].$relative.($anchor === null ? '' : '#'.$anchor).$match[3];
            };
            $rewritten = preg_replace_callback(self::LINK, $replace, $text);
            if ($rewritten === null) {
                throw new RuntimeException('Cannot rewrite Markdown links in '.$this->relative($path));
            }
            if ($rewritten !== $text) {
                $this->replaceMarkdown($path, $rewritten);
            }
        }
    }

    /**
     * Replaces one complete Markdown file without writing into the original
     *
     * @param string $path Markdown path
     * @param string $text Complete replacement contents
     */
    private function replaceMarkdown(string $path, string $text): void
    {
        $message = 'Cannot write '.$this->relative($path);
        $mode = !is_link($path) && is_writable($path) ? fileperms($path) : false;
        $temporary = dirname($path).'/.planning-'.bin2hex(random_bytes(16)).'.tmp';
        $stream = $mode === false ? false : @fopen($temporary, 'xb');
        if ($stream === false) {
            throw new RuntimeException($message);
        }

        $replaced = false;
        try {
            try {
                $bytes = @chmod($temporary, $mode & 0777) ? @fwrite($stream, $text) : false;
            } finally {
                $closed = @fclose($stream);
            }
            $replaced = $bytes === strlen($text) && $closed && @rename($temporary, $path);
            if (!$replaced) {
                throw new RuntimeException($message);
            }
        } finally {
            if (!$replaced) {
                unlink($temporary);
            }
        }
    }

    /**
     * Builds a relative link from a directory to a canonical destination
     */
    private function relativeLink(string $directory, string $destination): string
    {
        $from = explode('/', ltrim($directory, '/'));
        $to = explode('/', ltrim($destination, '/'));
        while ($from !== [] && $to !== [] && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }
        $path = str_repeat('../', count($from)).implode('/', $to);

        return rtrim($path, '/') ?: '.';
    }

    /**
     * Reads Markdown with the archive tool's universal newline handling
     */
    private function readMarkdown(string $path, bool $afterMove = false): string
    {
        $text = Native::read($path);
        if (preg_match('//u', $text) !== 1) {
            $message = $this->relative($path).' contains invalid UTF-8';
            if ($afterMove) {
                throw new RuntimeException($message);
            }
            throw new InvalidArgumentException($message);
        }

        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    /**
     * Removes the checkout prefix from an archive path
     */
    private function relative(string $path): string
    {
        return substr($path, strlen($this->root) + 1);
    }
}
