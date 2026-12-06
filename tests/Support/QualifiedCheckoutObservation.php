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
    public string $rootLocator = 'root:sample';
    public string $siblingPath = 'sibling';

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
        $paths = ['checkout', $this->siblingPath, 'clone'];
        if ($rootLocator !== $this->rootLocator || !in_array($relativePath, $paths, true)) {
            return null;
        }
        $mount = '/private-mount-'.substr($rootLocator, 5);
        $primary = $relativePath !== $this->siblingPath;
        $checkout = $relativePath === 'clone' ? 'clone' : 'checkout';
        $common = $mount.'/'.$checkout.'/.git';
        $object = $primary ? ($this->replacePrimary ? 'replacement' : $relativePath) : 'sibling';

        $evidence = new CheckoutEvidence(
            $rootLocator,
            $mount,
            $mount.'/'.$relativePath,
            $common,
            $primary ? $common : $common.'/worktrees/sibling',
            'private-mount-observation',
            'private-object-'.$object,
            false,
            $checkout === 'clone' ? [] : [$mount.'/'.($primary ? $this->siblingPath : 'checkout')],
            [],
            [['name' => 'origin', 'kind' => 'url', 'locator' => 'https://example.test/sample.git']],
            $primary ? 'branch' : 'detached',
            new CheckoutContinuity(
                '/private-host/'.$checkout.'/.git',
                '/private-host/'.$relativePath,
                hash('sha256', $rootLocator.':'.$checkout),
                hash('sha256', $object)
            ),
            $primary ? 'main' : null
        );
        if ($this->beforeReturn !== null) {
            ($this->beforeReturn)();
        }

        return $evidence;
    }
}
