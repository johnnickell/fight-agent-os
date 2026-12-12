<?php

declare(strict_types=1);

namespace Fight\Harness\Observation;

use RuntimeException;

/**
 * Class PassiveStageObservation
 */
final class PassiveStageObservation implements StageObservation
{
    private readonly mixed $process;
    private readonly mixed $input;
    private string $pending;
    private int $sequence = 0;

    /**
     * Constructs PassiveStageObservation
     */
    public function __construct(array $identity, float $heartbeat, int $started)
    {
        $this->pending = stageRecord(compact('identity', 'heartbeat', 'started'));
        $this->process = @proc_open(
            [PHP_BINARY, __DIR__.'/stage-discovery.php'],
            [['pipe', 'r'], STDOUT, STDERR],
            $pipes
        );
        if (!is_resource($this->process)) {
            throw new RuntimeException('Optional observation adapter unavailable');
        }
        $this->input = $pipes[0];
        stream_set_blocking($this->input, false);
        $this->poll();
    }

    /**
     * @inheritDoc
     */
    public function publish(string $text, string $lifecycle, ?int $code): void
    {
        $record = stageRecord([
            'sequence'  => ++$this->sequence,
            'text'      => $text,
            'lifecycle' => $lifecycle,
            'exitCode'  => $code
        ]);
        if (strlen($this->pending) + strlen($record) <= 65536) {
            $this->pending .= $record;
        }
        $this->poll();
    }

    /**
     * @inheritDoc
     */
    public function poll(): void
    {
        if ($this->pending === '') {
            return;
        }
        $written = @fwrite($this->input, $this->pending);
        $this->pending = $written === false ? '' : substr($this->pending, $written);
    }

    /**
     * @inheritDoc
     */
    public function close(): void
    {
        $this->poll();
        fclose($this->input);
        // EOF lets the observation owner remove its witness. Never wait indefinitely.
        $deadline = hrtime(true) + 3_500_000_000;
        while (proc_get_status($this->process)['running']) {
            if (hrtime(true) >= $deadline) {
                proc_terminate($this->process, 9);
                break;
            }
            usleep(10_000);
        }
        proc_close($this->process);
    }
}
