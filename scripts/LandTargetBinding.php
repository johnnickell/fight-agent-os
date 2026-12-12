<?php

declare(strict_types=1);

namespace Fight\Delivery;

use DomainException;
use Fight\Runtime\Native;

/**
 * Reads bounded Git and GitHub metadata without exposing subprocess diagnostics
 *
 * @param string[] $command
 *
 * @phpstan-param list<string> $command
 */
function metadata(array $command, string $root, int $timeout, bool $useInlineConfig = false): string
{
    if (!$useInlineConfig) {
        $command = ['env', '-u', 'GIT_CONFIG_COUNT', '-u', 'GIT_CONFIG_PARAMETERS', ...$command];
    }
    [$exit, $stdout] = Native::process($command, $root, capture: true, timeout: $timeout);
    Native::require($exit === 0 && strlen($stdout) <= 16384, 'Missing or oversized binding metadata');

    return $stdout;
}

/**
 * Resolves the exact selected checkout, live GitHub repository and optional subject PR
 *
 * @return array<string, string>
 */
function bind(string $selectedRoot, string $policy, string $prUrl, string $head): array
{
    $root = $selectedRoot === '' ? false : realpath($selectedRoot);
    if ($root === false || !is_dir($root)) {
        throw new DomainException('select the exact Git checkout root');
    }

    $top = metadata(['git', 'rev-parse', '--show-toplevel'], $root, 5);
    if ($top !== $root."\n") {
        throw new DomainException('select the exact Git checkout root');
    }
    // Resolve Git URL rewrites only for the single origin selected by the checkout itself.
    $readOrigin = ['git', 'config', '--null', '--get-all', 'remote.origin.url'];
    $stored = metadata($readOrigin, $root, 5);
    if (
        $stored === "\0" || substr_count($stored, "\0") !== 1
        || metadata($readOrigin, $root, 5, useInlineConfig: true) !== $stored
    ) {
        throw new DomainException('resolve exact target GitHub origin');
    }
    $origin = metadata(['git', 'remote', 'get-url', '--all', 'origin'], $root, 5, useInlineConfig: true);
    $slug = '[A-Za-z0-9_][A-Za-z0-9_.-]*';
    $originPattern = '~\A(?:git@github\.com:|https://github\.com/)('.$slug.'/'.$slug.'?)(?:\.git)?\n\z~';
    if (preg_match($originPattern, $origin, $match) !== 1) {
        throw new DomainException('resolve exact target GitHub origin');
    }

    $repository = $match[1];
    $target = 'github.com/'.$repository;
    $repositoryUrl = 'https://'.$target;
    $repositoryMetadata = json_decode(metadata(
        ['gh', 'repo', 'view', $target, '--json', 'nameWithOwner,url,defaultBranchRef'],
        $root,
        15
    ), flags: JSON_THROW_ON_ERROR);
    if (
        ($repositoryMetadata->nameWithOwner ?? null) !== $repository
        || ($repositoryMetadata->url ?? null) !== $repositoryUrl
    ) {
        throw new DomainException('live repository identity mismatch; recover the exact target repository');
    }
    $base = $repositoryMetadata->defaultBranchRef->name ?? null;
    if (!is_string($base) || preg_match('~\A[A-Za-z0-9][A-Za-z0-9._/-]*\z~', $base) !== 1) {
        throw new DomainException('live default branch unavailable; recover repository metadata');
    }
    metadata(['git', 'check-ref-format', 'refs/heads/'.$base], $root, 5);
    if ($base !== $policy) {
        throw new DomainException(
            'live default conflicts with target policy; the policy owner must resolve it before publication'
        );
    }

    $result = [
        'host'           => 'github.com',
        'repository'     => $repository,
        'repository_url' => $repositoryUrl,
        'base'           => $base,
        'policy'         => $policy,
        'observed_at'    => gmdate('Y-m-d\TH:i:s\Z')
    ];
    if ($prUrl === '') {
        return $result;
    }

    if (preg_match('~\Ahttps://github\.com/'.preg_quote($repository, '~').'/pull/[1-9][0-9]*\z~', $prUrl) !== 1) {
        throw new DomainException('existing PR does not identify target repository; recover the exact subject PR');
    }
    $pullRequest = json_decode(metadata(
        ['gh', 'pr', 'view', $prUrl, '--repo', $target, '--json', 'url,state,baseRefName,headRefName,headRefOid'],
        $root,
        15
    ), flags: JSON_THROW_ON_ERROR);
    $oid = $pullRequest->headRefOid ?? null;
    if (
        ($pullRequest->url ?? null) !== $prUrl
        || ($pullRequest->state ?? null) !== 'OPEN'
        || ($pullRequest->baseRefName ?? null) !== $base
        || $head === '' || ($pullRequest->headRefName ?? null) !== $head
        || !is_string($oid) || preg_match('~\A[0-9a-f]{40}\z~', $oid) !== 1
    ) {
        throw new DomainException('existing PR state/base/head conflict; resolve exact subject before publication');
    }

    return $result + ['pr' => $prUrl, 'head' => $head, 'head_oid' => $oid];
}
