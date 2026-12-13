<?php

declare(strict_types=1);

namespace App\Adapter\CredentialDelivery;

use App\Adapter\Mail\MailDelivery;
use App\Adapter\Mail\MailMessage;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryInvocation;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Query\CredentialDeliveryAbsent;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Query\CredentialDeliveryStatusView;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Query\FindCredentialDeliveryStatus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Templating\TemplateEngine;
use SensitiveParameter;
use Throwable;

/**
 * Class InvitationMailProvider
 *
 * Maps the package invitation capability to generic mail without owning delivery state
 */
final readonly class InvitationMailProvider implements CredentialDeliveryProvider
{
    /**
     * Constructs InvitationMailProvider
     */
    public function __construct(
        private CanonicalCredentialLink $link,
        private TemplateEngine $templateEngine,
        private MailDelivery $mail,
        private QueryBus $queryBus
    ) {
    }

    /**
     * @inheritDoc
     */
    public function deliver(#[SensitiveParameter] CredentialDeliveryInvocation $invocation): CredentialDeliveryOutcome
    {
        // Never send an activation link for another purpose.
        if (
            $invocation->getPurpose() !== 'activation'
            || $invocation->getActivationOrigin() !== ActivationOrigin::PRIVATE_INVITATION
        ) {
            return CredentialDeliveryOutcome::RETRYABLE_FAILURE;
        }

        try {
            /** @var CredentialDeliveryStatusView|CredentialDeliveryAbsent $routing */
            $routing = $this->queryBus->fetch(new FindCredentialDeliveryStatus(
                $invocation->getPurpose(),
                $invocation->getIdempotencyId()
            ));
            if (
                $routing instanceof CredentialDeliveryAbsent
                || $routing->getPurpose() !== $invocation->getPurpose()
                || $routing->getDeliveryId() !== $invocation->getIdempotencyId()
            ) {
                return CredentialDeliveryOutcome::RETRYABLE_FAILURE;
            }

            // Only the immutable routing identity is consumed; status cannot authorize activation.
            $context = ['activationUrl' => $this->link->forCredential(
                $invocation->getCredential(),
                $routing->getUserId()
            )];
            $message = new MailMessage(
                $invocation->getIdempotencyId(),
                $invocation->getEmail(),
                'Your Fight Agent OS invitation',
                $this->templateEngine->render('mail/invitation.txt.twig', $context),
                $this->templateEngine->render('mail/invitation.html.twig', $context)
            );

            return $this->mail->deliver($message);
        } catch (Throwable) {
            // Do not retain, chain, log or render an exception that may contain a complete message.
            return CredentialDeliveryOutcome::RETRYABLE_FAILURE;
        }
    }
}
