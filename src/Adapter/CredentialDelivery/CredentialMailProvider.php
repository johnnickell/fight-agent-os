<?php

declare(strict_types=1);

namespace App\Adapter\CredentialDelivery;

use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryInvocation;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use SensitiveParameter;

/**
 * Class CredentialMailProvider
 *
 * Selects fixed mail mappings without resolving code from persisted work
 */
final readonly class CredentialMailProvider implements CredentialDeliveryProvider
{
    /**
     * Constructs CredentialMailProvider
     */
    public function __construct(
        private InvitationMailProvider $invitationMailProvider,
        private PasswordResetMailProvider $passwordResetMailProvider
    ) {
    }

    /**
     * @inheritDoc
     */
    public function deliver(#[SensitiveParameter] CredentialDeliveryInvocation $invocation): CredentialDeliveryOutcome
    {
        return match ($invocation->getPurpose()) {
            'activation' => $this->invitationMailProvider->deliver($invocation),
            'password_reset' => $this->passwordResetMailProvider->deliver($invocation),
            default => CredentialDeliveryOutcome::RETRYABLE_FAILURE
        };
    }
}
