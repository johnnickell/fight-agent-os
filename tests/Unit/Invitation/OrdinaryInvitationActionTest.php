<?php

declare(strict_types=1);

namespace Tests\Unit\Invitation;

use App\Adapter\Http\Action\Api\V1\Invitations\IssueOrdinaryInvitationAction;
use App\Adapter\Http\Api\Invitation\InvitationRateLimiter;
use App\Adapter\Http\Attribute\JsonBody;
use App\Adapter\Http\Responder\Api\V1\Invitations\IssueOrdinaryInvitationResponder;
use App\Application\Invitation\Failure\IncompleteInvitation;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthenticationContext;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\Command\InvitePendingUser;
use Fight\AccessControl\Domain\AccessControl\User\Exception\DuplicateEmailException;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Protects the direct ordinary dispatch and its original identity
 */
final class OrdinaryInvitationActionTest extends TestCase
{
    /**
     * Returns the original command identity and recorded status without a read
     */
    public function testRecorded(): void
    {
        $actorId = UserId::generate();
        $request = $this->request($actorId);
        $userId = null;
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::once())->method('execute')->willReturnCallback(
            static function (InvitePendingUser $command) use ($actorId, &$userId): void {
                self::assertEquals($actorId, $command->getActorId());
                self::assertSame('person@example.test', $command->getEmail()->toString());
                $userId = $command->getUserId()->toString();
            }
        );

        $response = $this->action($commandBus)->handle($request);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame([
            'status' => 'success',
            'data'   => ['user_id' => $userId, 'status' => 'recorded']
        ], json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * Retains the original ID even when no outcome can be established
     */
    public function testUncertain(): void
    {
        $originalId = null;
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::once())->method('execute')->willReturnCallback(
            static function (InvitePendingUser $command) use (&$originalId): never {
                $originalId = $command->getUserId();
                throw new StateConflict('Uncertain package outcome.');
            }
        );

        try {
            $this->action($commandBus)->handle($this->request(UserId::generate()));
            self::fail('An unknown outcome is not success.');
        } catch (IncompleteInvitation $failure) {
            self::assertNotNull($originalId);
            self::assertSame($originalId, $failure->getOutcome()->getUserId());
            self::assertSame('unknown', $failure->getOutcome()->getAssignment());
            self::assertNull($failure->getOutcome()->getDelivery());
        }
    }

    /**
     * Maps the typed claimed-email conflict without disclosing the target
     */
    public function testEmailConflict(): void
    {
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::once())->method('execute')->willThrowException(
            new StateConflict(previous: new DuplicateEmailException('Already claimed.'))
        );
        $this->expectException(StateConflict::class);

        $this->action($commandBus)->handle($this->request(UserId::generate()));
    }

    /**
     * Cannot issue without trusted authentication context
     */
    public function testRequiresAuthentication(): void
    {
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::never())->method('execute');
        $this->expectException(AuthenticationRequired::class);

        $this->action($commandBus)->handle(new ServerRequest('POST', '/api/v1/invitations'));
    }

    /**
     * Supplies validated input and trusted actor context
     */
    private function request(UserId $actorId): ServerRequest
    {
        return new ServerRequest('POST', '/api/v1/invitations')
            ->withAttribute(AuthenticationContext::class, new AuthenticationContext(
                $actorId,
                RefreshSessionId::generate(),
                1
            ))
            ->withAttribute(JsonBody::class, ['email' => 'Person@EXAMPLE.test']);
    }

    /**
     * Builds the entry with the real safe responder
     */
    private function action(CommandBus $commandBus): IssueOrdinaryInvitationAction
    {
        return new IssueOrdinaryInvitationAction(
            $this->createStub(InvitationRateLimiter::class),
            $commandBus,
            new IssueOrdinaryInvitationResponder(new JSendResponseFactory(new ResponseFactory(), new StreamFactory()))
        );
    }
}
