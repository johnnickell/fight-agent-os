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
        if ($rootLocator !== $this->rootLocator || !in_array($relativePath, ['checkout', 'sibling', 'clone'], true)) {
            return null;
        }
        $mount = '/private-mount-'.substr($rootLocator, 5);
        $primary = $relativePath !== 'sibling';
        $checkout = $relativePath === 'clone' ? 'clone' : 'checkout';
        $common = $mount.'/'.$checkout.'/.git';
        $object = $this->replacePrimary && $primary ? 'replacement' : $relativePath;

        $evidence = new CheckoutEvidence(
            $rootLocator,
            $mount,
            $mount.'/'.$relativePath,
            $common,
            $primary ? $common : $common.'/worktrees/sibling',
            'private-mount-observation',
            'private-object-'.$object,
            false,
            $checkout === 'clone' ? [] : [$mount.'/'.($primary ? 'sibling' : 'checkout')],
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
