<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\Workspace\Checkout\CheckoutObserver;
use App\Domain\Workspace\Checkout\CheckoutContinuity;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Host\HostId;
use Closure;

/**
 * Class QualifiedCheckoutObservation
 *
 * Injects claimed continuity without implying that a live mount supplies it
 */
final class QualifiedCheckoutObservation implements CheckoutObserver
{
    public bool $replacePrimary = false;
    public bool $replaceCommon = false;
    public string $rootLocator = 'root:sample';
    public string $siblingPath = 'sibling';
    public string $primaryPath = 'checkout';
    public ?string $sourceLocator = 'https://example.test/sample.git';
    public ?string $secondSource = null;
    public bool $hasMarker = false;
    public string $activation = 'initial';

    /**
     * Constructs QualifiedCheckoutObservation
     *
     * Optionally pauses an already observed request before its mutation
     *
     * @param (Closure(): void)|null $beforeReturn
     */
    public function __construct(private readonly ?Closure $beforeReturn = null)
    {
    }

    /**
     * @inheritDoc
     */
    public function observe(HostId $hostId, string $rootLocator, string $relativePath): ?CheckoutEvidence
    {
        $paths = [$this->primaryPath, $this->siblingPath, 'clone'];
        if ($rootLocator !== $this->rootLocator || !in_array($relativePath, $paths, true)) {
            return null;
        }
        $mount = '/private-mount-'.substr($rootLocator, 5);
        $primary = $relativePath !== $this->siblingPath;
        $checkout = $relativePath === 'clone' ? 'clone' : $this->primaryPath;
        $common = $mount.'/'.$checkout.'/.git';
        $commonObject = $checkout === 'clone' ? 'clone' : ($this->replaceCommon ? 'replacement' : 'checkout');
        $object = match (true) {
            !$primary => 'sibling',
            $this->replacePrimary => 'replacement',
            $checkout === 'clone' => 'clone',
            default => 'checkout'
        };
        $gitDirectory = $primary ? $common : $common.'/worktrees/sibling';

        $remotes = [];
        foreach (['origin' => $this->sourceLocator, 'upstream' => $this->secondSource] as $name => $locator) {
            if ($locator !== null) {
                $remotes[] = ['name' => $name, 'kind' => 'url', 'locator' => $locator];
            }
        }
        $evidence = new CheckoutEvidence(
            $rootLocator,
            $mount,
            $mount.'/'.$relativePath,
            $common,
            $gitDirectory,
            'private-mount-observation-'.$this->activation,
            'private-object-'.$object,
            $this->hasMarker,
            $checkout === 'clone' ? [] : [$mount.'/'.($primary ? $this->siblingPath : $this->primaryPath)],
            [],
            $remotes,
            $primary ? 'branch' : 'detached',
            new CheckoutContinuity(
                '/private-host/'.$checkout.'/.git',
                '/private-host/'.$relativePath,
                hash('sha256', $rootLocator.':'.$this->activation.':'.$commonObject),
                hash('sha256', $object.':'.$gitDirectory),
                hash('sha256', $object),
                hash('sha256', $commonObject)
            ),
            $primary ? 'main' : null
        );
        if ($this->beforeReturn !== null) {
            ($this->beforeReturn)();
        }

        return $evidence;
    }
}
