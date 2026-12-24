<?php

declare(strict_types=1);

namespace Fight\Runtime;

use Fight\Tooling\CheckoutSelection;
use JsonException;
use RuntimeException;

/**
 * Class Installation
 */
final class Installation
{
    public const VERIFICATION_HOST = 'localhost:18443';

    private readonly string $runtime;
    /** @var array{state: ?array{int,int}, locator: ?string}|null */
    private ?array $teardownIdentity = null;

    /**
     * Constructs Installation
     *
     * @phpstan-param array{path: string, branch: string}|null $registration
     */
    public function __construct(
        public readonly string $main,
        public readonly string $checkout,
        public readonly string $project,
        public readonly ?array $registration,
        public readonly bool $isolated,
        public readonly bool $teardownOnly = false,
        public readonly ?string $enrolledLocatorPin = null
    ) {
        $this->runtime = $isolated ? WorktreeLayout::state($main, $checkout, $project) : $main.'/var/runtime';
    }

    /**
     * Derives the branch-independent project name from exact checkout paths
     */
    public static function project(string $main, string $checkout): string
    {
        return CheckoutSelection::project('fight-wt-', $main, $checkout);
    }

    /**
     * Resolves a registered checkout or its exact teardown locator
     */
    public static function resolve(
        string $root,
        ?string $selector = null,
        bool $implicit = false,
        bool $removed = false,
        bool $teardown = false,
        bool $bindingRemoval = false
    ): self {
        $entries = Native::registrations($root);
        $main = $entries[0]['path'];
        WorktreeLayout::check($main);
        CheckoutSelection::main($root, $main);
        if ($selector === null && $implicit) {
            $top = Native::text(['git', 'rev-parse', '--show-toplevel'], $root);
            $selector = $top === $main ? null : $top;
        }
        if ($selector === null) {
            return new self($main, $main, 'fight-agent-os', null, false);
        }
        $candidates = $entries;
        if (($removed || $teardown) && !str_starts_with($selector, '/')) {
            $registered = array_column($entries, 'path');
            foreach (self::located($main) as $entry) {
                if (!in_array($entry['path'], $registered, true)) {
                    $candidates[] = $entry;
                }
            }
        }
        $entry = CheckoutSelection::match($candidates, $selector);
        Native::require(
            $entry !== null || (($removed || $teardown) && str_starts_with($selector, '/')),
            'No matching worktree; use its exact original absolute path: '.$selector
        );
        $checkout = $entry['path'] ?? $selector;
        Native::require($checkout !== $main, 'Main checkout is not disposable; omit --worktree to select main');
        WorktreeLayout::check($checkout);
        $candidate = new self($main, $checkout, self::project($main, $checkout), $entry, true);
        $stateIdentity = $teardown ? $candidate->currentStateIdentity() : null;
        $locator = $candidate->locator($bindingRemoval && $selector === $checkout && $entry !== null, $digest);
        $isRegistered = in_array($entry, $entries, true);
        $sourceExists = Native::exists($checkout);
        if (
            $teardown && $selector === $checkout && ($locator !== null || $isRegistered)
            && $isRegistered !== $sourceExists
        ) {
            Native::require(
                !$sourceExists || !Native::exists($checkout.'/.git'),
                'Recreated source has a Git marker; refusing teardown: '.$checkout
            );

            $installation = new self(
                $main,
                $checkout,
                $candidate->project,
                $isRegistered ? $entry : $locator,
                isolated: true,
                teardownOnly: true
            );
        } elseif ($isRegistered) {
            $candidate->verifyLinkedCheckout();
            $installation = isset($locator['pin']) ? new self(
                $main,
                $checkout,
                $candidate->project,
                $entry,
                true,
                enrolledLocatorPin: $locator['pin']
            ) : $candidate;
        } else {
            Native::require(
                $locator === null || !$sourceExists,
                'Located source is no longer registered: '.$checkout
            );
            $installation = new self($main, $checkout, $candidate->project, $locator, true);
        }
        if ($teardown) {
            Native::require(
                $installation->state() === $candidate->runtime,
                'Runtime location changed during admission'
            );
            $installation->teardownIdentity = ['state' => $stateIdentity, 'locator' => $digest];
            $installation->verifyTeardownIdentity();
        }

        return $installation;
    }

    /**
     * Lists validated state locators, optionally discovering additional claims outside known slots
     *
     * @phpstan-param list<string>|null $checkouts
     * @phpstan-param (callable(string, string): bool)|null $claims
     * @return list<array{path:string,branch:string}>
     */
    public static function located(string $main, ?array $checkouts = null, ?callable $claims = null): array
    {
        $projects = $checkouts === null ? null : array_map(
            static fn (string $checkout): string => self::project($main, $checkout),
            array_values(array_unique($checkouts))
        );
        $paths = array_fill_keys(WorktreeLayout::locators($main, $projects), true);
        if ($claims !== null) {
            $paths += array_fill_keys(WorktreeLayout::locators($main, discover: true), false);
        }
        $result = [];
        foreach ($paths as $path => $exact) {
            try {
                $data = json_decode(self::locatorBytes($path), true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException | RuntimeException $error) {
                if ($exact) {
                    throw $error;
                }
                // An unreadable locator outside the known slots cannot identify a task.
                continue;
            }
            if (!$exact) {
                $source = is_string($data['path'] ?? null) ? $data['path'] : '';
                $branch = is_string($data['branch'] ?? null) ? $data['branch'] : '';
                if ($claims === null || !$claims($source, $branch)) {
                    continue;
                }
            }
            $entry = self::locatorEntry($data, $path);
            $checkout = $entry['path'];
            $installation = new self($main, $checkout, self::project($main, $checkout), null, true);
            Native::require(
                $installation->state().'/locator.json' === $path
                && (!$exact || $checkouts === null || in_array($checkout, $checkouts, true)),
                'Invalid teardown locator: '.$path
            );
            $locator = $installation->locator();
            Native::require($locator !== null, 'Runtime locator disappeared: '.$path);
            $result[] = $locator;
        }

        return $result;
    }

    /**
     * Builds the environment without ambient Compose or task settings
     *
     * @return array<string,string>
     */
    public static function environment(bool $isolated = false): array
    {
        $environment = getenv();
        $environment['FIGHT_AGENT_OS_DEFAULT_USER'] = posix_getuid().':'.posix_getgid();
        foreach (array_keys($environment) as $key) {
            if (
                str_starts_with($key, 'COMPOSE_')
                || ($isolated && ($key === 'FIGHT_RUNTIME_SECRETS_DIR'
                    || preg_match('/^(APP_|POSTGRES_|FIGHT_TASK_)/', $key)))
            ) {
                unset($environment[$key]);
            }
        }

        return $environment;
    }

    /**
     * Renders a Compose service override with explicit port resets
     *
     * @phpstan-param array<string,array<string,mixed>> $services
     */
    public static function override(array $services, bool $replaceVolumes = false): string
    {
        $lines = ['services:'];
        foreach ($services as $name => $settings) {
            array_push($lines, '  '.$name.':', '    ports: !reset []');
            foreach ($settings as $key => $value) {
                $lines[] = '    '.$key.': '.($replaceVolumes && $key === 'volumes' ? '!override ' : '').Native::json(
                    $value,
                    JSON_UNESCAPED_UNICODE
                );
            }
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * Builds an explicit Compose bind mount declaration
     *
     * @return array{type: string, source: string, target: string, read_only?: true}
     */
    public static function bind(string $source, string $destination, bool $readOnly = false): array
    {
        $mount = ['type' => 'bind', 'source' => $source, 'target' => $destination];
        if ($readOnly) {
            $mount['read_only'] = true;
        }

        return $mount;
    }

    /**
     * Checks that the live linked checkout points back to its registered path
     */
    public function verifyLinkedCheckout(): void
    {
        $marker = $this->checkout.'/.git';
        Native::require(is_file($marker) && !is_link($marker), 'Linked checkout marker missing or aliased');
        $gitDirectory = Native::text(['git', 'rev-parse', '--absolute-git-dir'], $this->checkout);
        $common = Native::text(['git', 'rev-parse', '--path-format=absolute', '--git-common-dir'], $this->main);
        Native::require(dirname($gitDirectory) === $common.'/worktrees', 'Checkout belongs to a different repository');
        WorktreeLayout::check($gitDirectory);
        $backlink = rtrim(Native::read($gitDirectory.'/gitdir'), "\n");
        Native::require(
            realpath(str_starts_with($backlink, '/') ? $backlink : $gitDirectory.'/'.$backlink) === $marker
            && Native::text(['git', 'rev-parse', '--show-toplevel'], $this->checkout) === $this->checkout,
            'Git registration points to a different checkout'
        );
    }

    /**
     * Checks the current exact registration separately from a surviving teardown locator
     */
    public function hasRegisteredSource(): bool
    {
        return in_array($this->checkout, array_column(Native::registrations($this->main), 'path'), true)
            && Native::exists($this->checkout);
    }

    /**
     * Returns physical identities for the original Git and runtime allocation
     *
     * @return array<string,mixed>
     */
    public function recoveryIdentity(bool $allowMissingSource = false): array
    {
        $common = Native::text(['git', 'rev-parse', '--path-format=absolute', '--git-common-dir'], $this->main);
        WorktreeLayout::check($common);
        WorktreeLayout::check($this->checkout);
        $source = null;
        if ($this->hasRegisteredSource()) {
            $this->verifyLinkedCheckout();
            $git = Native::text(['git', 'rev-parse', '--absolute-git-dir'], $this->checkout);
            $source = [
                WorktreeLayout::directoryIdentity($this->checkout, 'Recovery source'),
                $git,
                WorktreeLayout::directoryIdentity($git, 'Recovery Git worktree')
            ];
        } else {
            Native::require($allowMissingSource, 'Recovery requires the original registered checkout');
            WorktreeLayout::requireSourceAbsent($this->checkout);
        }

        return [
            'main'     => [$this->main, WorktreeLayout::directoryIdentity($this->main, 'Recovery repository')],
            'git'      => [$common, WorktreeLayout::directoryIdentity($common, 'Recovery Git repository')],
            'checkout' => $this->checkout,
            'source'   => $source,
            'runtime'  => [$this->state(), $this->currentStateIdentity()],
            'project'  => $this->project
        ];
    }

    /**
     * Checks whether original generated locator evidence is available
     */
    public function hasLocator(): bool
    {
        return $this->locator() !== null;
    }

    /**
     * Identifies a locator created by native application or standalone build recovery
     */
    public function hasRecoveryLocator(): bool
    {
        $path = $this->state().'/locator.json';

        return Native::exists($path)
            && (json_decode(self::locatorBytes($path), true, flags: JSON_THROW_ON_ERROR)['recovery'] ?? false) === true;
    }

    /**
     * Identifies a locator-backed installation without registered-allocation evidence
     *
     * @phpstan-impure
     */
    public function hasLegacyLocator(bool $pinned = false): bool
    {
        $locator = $this->locator(legacyPin: $legacyPin);

        return $locator !== null && ($legacyPin === true || (!$pinned && $legacyPin === false))
            && !Native::exists($this->state().'/allocation.json');
    }

    /**
     * Resolves the installation state path without accepting aliases
     */
    public function state(): string
    {
        WorktreeLayout::check($this->runtime);
        Native::require(
            !$this->isolated || $this->runtime === WorktreeLayout::state($this->main, $this->checkout, $this->project),
            'Runtime location changed: '.$this->runtime
        );

        return $this->runtime;
    }

    /**
     * Returns the Compose cache path, preserving historical mounts
     */
    public function cache(): string
    {
        $state = $this->state();

        if ($state === $this->main.'/var/worktrees/'.$this->project) {
            return $this->main.'/.runs/compose/'.$this->project;
        }

        return $state.'/compose';
    }

    /**
     * Checks host space and daemon availability before expensive operations
     */
    public function admitStorage(): void
    {
        $limits = [];
        foreach (['FIGHT_STORAGE_RESERVE_BYTES' => 20, 'FIGHT_STORAGE_ALLOCATION_BYTES' => 4] as $key => $default) {
            $raw = getenv($key);
            $limit = $raw === false ? $default * 1024 ** 3 : filter_var($raw, FILTER_VALIDATE_INT);
            Native::require($limit !== false && $limit >= 0, 'Invalid nonnegative storage allowance: '.$key);
            $limits[] = $limit;
        }
        $free = @disk_free_space($this->checkout);
        Native::require(
            $free !== false && $free >= array_sum($limits),
            'Insufficient host space; use explicit owned cleanup, never global prune'
        );
        Native::text(['docker', 'info', '--format', '{{.ID}}'], $this->checkout);
    }

    /**
     * Builds the explicit native Compose command prefix
     *
     * @return list<string>
     */
    public function compose(bool $shared = false, bool $allocation = true): array
    {
        $composeArguments = [
            'docker',
            'compose',
            '--project-directory',
            $this->checkout,
            '--project-name',
            $this->project,
            '--file',
            $this->checkout.'/compose.yaml'
        ];
        if ($this->isolated) {
            $state = $this->state();
            foreach (['task.env', 'override.yaml', 'ingress.yaml', 'allocation.json'] as $name) {
                Native::require(!is_link($state.'/'.$name), 'Aliased worktree Compose configuration refused');
            }
            array_push($composeArguments, '--env-file', $state.'/task.env', '--file', $state.'/override.yaml');
            if (is_file($state.'/ingress.yaml')) {
                array_push($composeArguments, '--file', $state.'/ingress.yaml');
            }
            if ($allocation && is_file($state.'/allocation.json')) {
                array_push($composeArguments, '--file', $state.'/allocation.json');
            }
        } else {
            $environmentPath = $this->checkout.'/.env';
            array_push($composeArguments, '--env-file', file_exists($environmentPath) ? $environmentPath : '/dev/null');
            if ($shared) {
                array_push($composeArguments, '--file', $this->main.'/var/local-ingress/main/ingress.yaml');
            }
        }

        return $composeArguments;
    }

    /**
     * Checks the generated Compose allocation and lists its owned declarations
     *
     * @return array{builds:list<string>,networks:list<string>,volumes:list<string>}
     */
    public function recoveryDeclarations(string $allocation): array
    {
        $file = $this->state().'/allocation.json';
        Native::require(!is_link($file) && is_file($file), 'Run bin/runtime setup to restore the allocation model');
        $model = json_decode(Native::read($file), true, flags: JSON_THROW_ON_ERROR);
        Native::require(!empty($model['services']), 'Missing recovery service labels; run bin/runtime setup');
        $owned = ['builds' => [], 'networks' => [], 'volumes' => []];
        foreach (['services', 'networks', 'volumes'] as $group) {
            foreach ($model[$group] ?? [] as $name => $resource) {
                Native::require(
                    is_string($name) && ($resource['labels'][Recovery::LABEL] ?? null) === $allocation,
                    'Generated Compose allocation changed; rerun bin/runtime setup for the original checkout'
                );
                if ($group !== 'services') {
                    $owned[$group][] = $name;
                } elseif (isset($resource['build'])) {
                    Native::require(
                        ($resource['build']['labels'][Recovery::LABEL] ?? null) === $allocation,
                        'Generated Compose build allocation changed; rerun bin/runtime setup for the original checkout'
                    );
                    $owned['builds'][] = $name;
                }
            }
        }

        return $owned;
    }

    /**
     * Maps reserved worktree output to its native per-project mounts
     */
    public function outputPath(string $path): string
    {
        if (!$this->isolated) {
            return $path;
        }
        foreach (
            [
            '/var'   => $this->state().'/output',
            '/.runs' => $this->cache()
            ] as $location => $target
        ) {
            $original = $this->checkout.$location;
            if (Native::beneath($path, $original)) {
                return $target.substr($path, strlen($original));
            }
        }

        return $path;
    }

    /**
     * Resolves the saved verification origin without converting the runtime
     */
    public function verificationHost(bool $privateOnly): string
    {
        Native::require($this->isolated, 'Verification requires a registered linked worktree');
        $this->verifyLinkedCheckout();
        $state = $this->state();
        $settings = $this->preparedSettings();
        $host = self::VERIFICATION_HOST;
        $expected = 'Restore the original task.env or use a separate isolated checkout; settings were preserved';
        if ($settings === null) {
            Native::require(
                !Native::exists($state.'/override.yaml') && !Native::exists($state.'/allocation.json'),
                'Saved task.env is missing from a prepared runtime; restore its original settings before verification'
            );
        } else {
            $browser = self::originSettings($settings, 'APP_BROWSER_ORIGIN');
            Native::require(
                count($browser) === 1 && preg_match(
                    "~^APP_BROWSER_ORIGIN='https://([a-z0-9.:-]+)'$~D",
                    $browser[0],
                    $match
                ) === 1,
                'Saved APP_BROWSER_ORIGIN is missing, duplicated or unsupported. '.$expected
            );
            $host = $match[1];
            foreach (['APP_ACTIVATION_ORIGIN', 'APP_PASSWORD_RESET_ORIGIN'] as $key) {
                Native::require(
                    self::originSettings($settings, $key) === [$key."='https://".$host."'"],
                    'Saved '.$key.' does not match APP_BROWSER_ORIGIN. '.$expected
                );
            }
        }
        $id = DomainBinding::native($this)[2];
        if ($host === self::VERIFICATION_HOST) {
            Native::require(
                $id === null && $this->enrolledLocatorPin === null
                && !Native::exists($state.'/ingress.yaml') && !$this->hasLegacyLocator(),
                'Saved domain or legacy state conflicts with private verification. '.$expected
            );

            return $host;
        }
        Native::require(!$privateOnly, 'Saved origin is not private; use --verification to check compatible state');
        $fallback = $host === $this->project.'.localhost';
        Native::require(
            $fallback || DomainBinding::namespace($host) !== null,
            'Saved origin is not a supported worktree origin. '.$expected
        );
        try {
            $binding = DomainBinding::current($this, required: !$fallback);
        } catch (JsonException | RuntimeException $error) {
            throw new RuntimeException(
                'Restore the original registry or checkout identity, then retry --verification: '.$error->getMessage(),
                previous: $error
            );
        }
        if ($fallback) {
            $compatible = $binding === null && $id === null && $this->enrolledLocatorPin === null;
        } else {
            $compatible = $binding !== null && $binding['host'] === $host;
        }
        Native::require(
            $compatible,
            'Saved origin conflicts with its binding. Restore the original registration. '.$expected
        );

        return $host;
    }

    /**
     * Checks that ordinary startup will not reuse private verification settings
     */
    public function requireOrdinaryPreparation(): void
    {
        if ($this->isolated) {
            $privateOrigin = "APP_BROWSER_ORIGIN='https://".self::VERIFICATION_HOST."'";
            Native::require(
                !in_array($privateOrigin, $this->preparedSettings() ?? [], true),
                'Private verification settings found; explicitly resume private setup or use a separate shared preview'
            );
        }
    }

    /**
     * Initializes isolated settings, mount targets and the teardown model
     */
    public function prepare(string $host, bool $initialize = false): void
    {
        $state = $this->state();
        Native::mkdir($state);
        Recovery::register($this, function (?string $allocation) use ($state, $host, $initialize): void {
            $this->prepareConfiguration($state, $host, $initialize, $allocation);
        });
    }

    /**
     * Records the minimal locator needed after source has disappeared
     *
     * @phpstan-param array<string,mixed>|null $composeBinding
     */
    public function writeLocator(
        bool $recovery = false,
        ?string $composeDaemon = null,
        ?array $composeBinding = null
    ): void {
        Native::require($this->registration !== null, 'Runtime locator requires an exact registered checkout');
        if ($this->locator() !== null) {
            return;
        }
        Native::mkdir($this->state());
        Native::writePrivate(
            $this->state().'/locator.json',
            $this->locatorContent(
                $this->registration['branch'],
                $this->stateIdentity(),
                $recovery,
                $composeDaemon,
                $composeBinding
            ),
            exclusive: true
        );
    }

    /**
     * Verifies the original Docker engine for a directly managed Compose allocation
     */
    public function verifyComposeDaemon(): bool
    {
        $data = $this->isolated && $this->hasLocator() ? json_decode(
            self::locatorBytes($this->state().'/locator.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        ) : [];
        $daemon = $data['compose_daemon'] ?? null;
        Native::require(
            $daemon === null || (is_string($daemon) && $daemon !== ''
                && $daemon === Native::text(['docker', 'info', '--format', '{{.ID}}'], $this->main)),
            'Original Docker engine does not match the checkout locator: '.$this->checkout
        );

        return $daemon !== null;
    }

    /**
     * Verifies the selected ingress binding against the isolated Compose allocation
     *
     * @phpstan-param array<string,mixed>|null $binding
     */
    public function verifyComposeBinding(?array $binding): void
    {
        if ($this->isolated && $this->hasLocator()) {
            $data = json_decode(self::locatorBytes($this->state().'/locator.json'), true, flags: JSON_THROW_ON_ERROR);
            $expected = $data['compose_binding'] ?? null;
            Native::require(
                $expected === null || $expected === self::composeBinding($binding)
                    || ($binding !== null && in_array($expected, self::legacyComposeBindings($binding), true)),
                'Original HTTPS binding no longer matches the selected Compose allocation'
            );
        }
    }

    /**
     * Records the admitted delivery branch for retry and pins teardown identity
     */
    public function initializeTeardownLocator(bool $delivered = false): void
    {
        $digest = $this->verifyTeardownIdentity();
        $state = $this->state();
        $path = $state.'/locator.json';
        $locator = null;
        if ($digest !== null) {
            if (!$delivered) {
                return;
            }
            $locator = self::locatorEntry(
                json_decode(self::locatorBytes($path), true, flags: JSON_THROW_ON_ERROR),
                $path
            );
            if ($locator['branch'] === ($this->registration['branch'] ?? null)) {
                return;
            }
        }
        Native::require(
            $this->registration !== null && in_array($this->registration, Native::registrations($this->main), true),
            'Teardown locator update requires the original registered checkout'
        );
        $this->verifyLinkedCheckout();
        if (!Native::exists($state)) {
            Native::mkdir(dirname($state));
            Native::require(@mkdir($state, 0700), 'Runtime directory appeared during first locator creation');
            $this->teardownIdentity = ['state' => $this->stateIdentity(), 'locator' => null];
        }
        $this->verifyTeardownIdentity();
        $identity = $this->teardownIdentity['state'] ?? null;
        Native::require($identity !== null, 'Missing teardown locator directory');
        $branch = $this->registration['branch'];
        if ($locator === null) {
            $content = $this->locatorContent($branch, $identity);
        } else {
            $locator['branch'] = $branch;
            $content = Native::json($locator, JSON_PRETTY_PRINT)."\n";
        }
        Native::writePrivate($path, $content, exclusive: $digest === null);
        $this->teardownIdentity = ['state' => $identity, 'locator' => hash('sha256', $content)];
        $this->verifyTeardownIdentity();
    }

    /**
     * Verifies the physical runtime and the exact bytes admitted for teardown
     */
    public function verifyTeardownIdentity(): ?string
    {
        Native::require($this->teardownIdentity !== null, 'Scoped teardown identity was not admitted');
        $path = $this->state().'/locator.json';
        $identity = $this->teardownIdentity;
        Native::require($this->currentStateIdentity() === $identity['state'], 'Original runtime directory changed');
        $digest = Native::exists($path) ? hash('sha256', self::locatorBytes($path)) : null;
        Native::require($digest === $identity['locator'], 'Original teardown locator changed');
        Native::require($this->currentStateIdentity() === $identity['state'], 'Original runtime directory changed');

        return $digest;
    }

    /**
     * Reads a regular locator without accepting aliases
     */
    private static function locatorBytes(string $path): string
    {
        Native::require(
            !is_link($path) && is_file($path) && Native::canonical($path) === $path,
            'Runtime locator alias or non-file refused: '.$path
        );

        return Native::read($path);
    }

    /**
     * Identifies the selected registry binding, independent of optional tool routes
     *
     * @phpstan-param array<string,mixed>|null $binding
     */
    private static function composeBinding(?array $binding): string
    {
        return hash('sha256', Native::json($binding === null ? null : [
            $binding['id'], $binding['instance'], $binding['host']
        ]));
    }

    /**
     * Lists the old no-app or single-app pins for an unchanged checkout binding
     *
     * @phpstan-param array<string,mixed> $binding
     * @return list<string>
     */
    private static function legacyComposeBindings(array $binding): array
    {
        $identity = [$binding['id'], $binding['instance'], $binding['host']];
        $pins = [hash('sha256', Native::json([...$identity, null]))];
        $slug = array_key_first($binding['named_apps']);
        if ($slug !== null) {
            $pins[] = hash('sha256', Native::json([...$identity, [
                'slug' => (string) $slug, 'host' => $binding['named_apps'][$slug]
            ]]));
        }

        return $pins;
    }

    /**
     * Qualifies the locator's required identity fields
     *
     * @return array{
     *     path:string,branch:string,project?:mixed,main?:mixed,runtime?:mixed,identity?:mixed,
     *     enrolled?:mixed,recovery?:mixed,compose_daemon?:mixed
     * }
     */
    private static function locatorEntry(mixed $data, string $path): array
    {
        Native::require(
            is_string($data['path'] ?? null) && is_string($data['branch'] ?? null),
            'Invalid teardown locator: '.$path
        );

        return $data;
    }

    /**
     * Finds all declarations of the requested generated origin
     *
     * @phpstan-param list<string> $settings
     * @return list<string>
     */
    private static function originSettings(array $settings, string $key): array
    {
        return array_values(array_filter($settings, static fn (string $line): bool => preg_match(
            '~^\h*(?:export\h+)?'.$key.'\h*(?:[=:]|$)~D',
            $line
        ) === 1));
    }

    /**
     * Reads only local generated settings and refuses aliases
     *
     * @return list<string>|null
     */
    private function preparedSettings(): ?array
    {
        $path = $this->state().'/task.env';
        if (!Native::exists($path)) {
            return null;
        }
        Native::require(is_file($path) && !is_link($path), 'Invalid private environment path');

        return Native::lines(trim(Native::read($path)));
    }

    /**
     * Writes generated configuration while the original allocation is selected
     */
    private function prepareConfiguration(string $state, string $host, bool $initialize, ?string $allocation): void
    {
        $this->writeLocator($allocation !== null);
        $private = $state.'/task.env';
        Native::require(!is_link($private), 'Private environment alias refused');
        if (!file_exists($private)) {
            Native::require($initialize, 'Run bin/runtime setup explicitly before preparing this installation');
            Secrets::worktree($state, $host);
        }
        foreach (['.runs', 'var', 'packages/react/dist'] as $relative) {
            $mount = $this->checkout.'/'.$relative;
            Native::require(
                Native::canonical($mount) === $mount && !is_link($mount),
                'Worktree mount target alias refused'
            );
            Native::mkdir($mount);
        }
        $output = $state.'/output';
        $evidence = $this->cache();
        foreach (
            [
            $output,
            $output.'/client/build',
            $output.'/client/shared-react',
            $output.'/openapi',
            $output.'/validations',
            $evidence
            ] as $path
        ) {
            Native::require(Native::canonical($path) === $path, 'Runtime output alias refused');
            Native::mkdir($path);
        }
        $common = Native::text(['git', 'rev-parse', '--path-format=absolute', '--git-common-dir'], $this->checkout);
        $mounts = [
            self::bind($output, '/app/var'),
            self::bind($evidence, '/app/.runs'),
            self::bind($common, $common, true) + ['bind' => ['create_host_path' => false]]
        ];
        $services = [
            'web'         => [
                'image'   => $this->project.'-web',
                'volumes' => [
                    ...$mounts,
                    self::bind($output.'/client/shared-react', '/app/packages/react/dist')
                ]
            ],
            'composer'    => ['image' => $this->project.'-web', 'volumes' => $mounts],
            'https_php'   => [
                'image'   => $this->project.'-https_php',
                'volumes' => array_map(
                    static fn (string $path): array => self::bind($output.'/'.$path, '/app/var/'.$path, true),
                    ['client/build', 'openapi', 'validations']
                )
            ],
            'https'       => ['volumes' => [self::bind($output.'/client/build', '/app/var/client/build', true)]],
            'mailcatcher' => []
        ];
        foreach ($services as &$settings) {
            $settings['labels'] = ['io.fight.checkout' => $this->checkout, 'io.fight.runtime' => 'worktree'];
        }
        unset($settings);
        Native::writePrivate($state.'/override.yaml', self::override($services));
        $model = Native::query([
            ...$this->compose(allocation: false),
            '--profile',
            '*',
            'config',
            '--format',
            'json'
        ], $this->checkout, self::environment(true));
        if ($allocation !== null) {
            Native::writePrivate(
                $state.'/allocation.json',
                Native::json(Recovery::labels($this, $model, $allocation))."\n"
            );
        }
        Native::writePrivate($state.'/down.json', Native::json([
            'services' => (object) [],
            'volumes'  => (object) ($model['volumes'] ?? []),
            'networks' => (object) ($model['networks'] ?? [])
        ])."\n");
    }

    /**
     * Encodes the locator for one qualified runtime directory
     *
     * @phpstan-param array{int,int} $identity
     * @phpstan-param array<string,mixed>|null $composeBinding
     */
    private function locatorContent(
        string $branch,
        array $identity,
        bool $recovery = false,
        ?string $composeDaemon = null,
        ?array $composeBinding = null
    ): string {
        $data = [
            'path'     => $this->checkout,
            'branch'   => $branch,
            'project'  => $this->project,
            'main'     => $this->main,
            'runtime'  => $this->runtime,
            'identity' => $identity
        ];
        if ($recovery) {
            $data['recovery'] = true;
        }
        if ($composeDaemon !== null) {
            $data['compose_daemon'] = $composeDaemon;
            $data['compose_binding'] = self::composeBinding($composeBinding);
        }

        return Native::json($data, JSON_PRETTY_PRINT)."\n";
    }

    /**
     * Validates either the existing legacy locator or a pinned runtime locator
     *
     * @return array{path:string,branch:string,pin?:string}|null
     */
    private function locator(bool $bindingRemoval = false, ?string &$digest = null, ?bool &$legacyPin = null): ?array
    {
        $file = $this->state().'/locator.json';
        $digest = null;
        $legacyPin = null;
        if (!Native::exists($file)) {
            return null;
        }
        $content = self::locatorBytes($file);
        $digest = hash('sha256', $content);
        $data = self::locatorEntry(json_decode($content, true, flags: JSON_THROW_ON_ERROR), $file);
        Native::require(
            $data['path'] === $this->checkout && $this->checkout !== $this->main
            && ($data['project'] ?? null) === $this->project,
            'Invalid teardown locator: '.$file
        );
        Native::require(str_starts_with($this->checkout, '/'), 'Runtime locator requires absolute source: '.$file);
        WorktreeLayout::check($this->checkout);
        $legacy = $this->runtime === $this->main.'/var/worktrees/'.$this->project;
        $entry = ['path' => $data['path'], 'branch' => $data['branch']];
        // An enrolled consumer can retire its exact binding without authorizing runtime teardown.
        if (
            $bindingRemoval && $legacy && count($data) === 4 && ($data['enrolled'] ?? null) === true
            && $data['branch'] !== '' && $data['branch'] === ($this->registration['branch'] ?? null)
        ) {
            return $entry + ['pin' => hash('sha256', Native::json([$data, $this->stateIdentity()]))];
        }
        if (count($data) !== 3 || !$legacy) {
            Native::require(
                ($data['main'] ?? null) === $this->main && ($data['runtime'] ?? null) === $this->runtime
                && ($data['identity'] ?? null) === $this->stateIdentity(),
                'Replaced or moved runtime state: '.$this->runtime
            );
        }
        if (!isset($data['compose_daemon']) && !array_key_exists('recovery', $data)) {
            $legacyPin = count($data) !== 3 || !$legacy;
        }

        return $entry;
    }

    /**
     * Identifies the runtime directory independently of its name
     *
     * @return array{int,int}
     */
    private function stateIdentity(): array
    {
        $identity = $this->currentStateIdentity();
        Native::require($identity !== null, 'Missing runtime directory: '.$this->runtime);

        return $identity;
    }

    /**
     * Reads the physical identity of the selected runtime directory, if present
     *
     * @return array{int,int}|null
     */
    private function currentStateIdentity(): ?array
    {
        return WorktreeLayout::directoryIdentity($this->state(), 'Runtime path');
    }
}
