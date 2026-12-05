<?php

declare(strict_types=1);

namespace App\Adapter\Console;

use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Class CheckoutLinkPhaseCommand
 *
 * Exchanges one private phase frame on foreground standard streams
 */
#[AsCommand(name: 'checkout-link:phase', description: 'Exchange one checkout-link phase over stdin', hidden: true)]
final class CheckoutLinkPhaseCommand extends Command
{
    /**
     * Constructs CheckoutLinkPhaseCommand
     */
    public function __construct(private readonly CheckoutLinkPhaseExchange $exchange)
    {
        parent::__construct();
    }

    /**
     * @inheritDoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $challenge = bin2hex(random_bytes(32));
        $operation = CheckoutLinkOperationId::generate();
        $started = hrtime(true);
        $output->writeln(json_encode([
            'challenge' => $challenge, 'observation_operation_id' => $operation->toString()
        ], JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
        try {
            $stream = ($input instanceof StreamableInputInterface ? $input->getStream() : null) ?? STDIN;
            $line = fgets($stream, 32769);
            $response = ['status' => 'refused'];
            if (is_string($line) && str_ends_with($line, "\n") && hrtime(true) - $started < 60_000_000_000) {
                $response = $this->exchange->respond($challenge, $line, $operation);
            }
        } catch (Throwable) {
            $response = ['status' => 'refused'];
        }
        $output->writeln(json_encode($response, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);

        return in_array($response['status'], ['prepared', 'pending', 'complete'], true) ? self::SUCCESS : self::FAILURE;
    }
}
