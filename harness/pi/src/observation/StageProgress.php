<?php

declare(strict_types=1);

namespace Fight\Harness\Observation;

use stdClass;

/**
 * Class StageProgress
 */
final class StageProgress
{
    private ?StageObservation $observation = null;
    private string $lifecycle = 'starting';
    private ?int $exitCode = null;
    private readonly float $started;
    private float $lastOutput;
    private array $tools = [];
    private string $final = '';
    private mixed $stopReason = null;
    private bool $settled = false;
    private bool $aborted = false;
    private string $activity = 'waiting for Pi';

    /**
     * Constructs StageProgress
     */
    public function __construct(private readonly string $role, private readonly mixed $log)
    {
        $this->started = $this->lastOutput = monotonic();
    }

    /**
     * Registers a channel for subsequent progress updates
     */
    public function observeThrough(StageObservation $observation): void
    {
        $this->observation = $observation;
    }

    /**
     * Processes queued observation traffic without waiting for a reader
     */
    public function pollObservation(): void
    {
        $this->observation?->poll();
    }

    /**
     * Releases the observation channel at the end of the stage
     */
    public function closeObservation(): void
    {
        $this->observation?->close();
    }

    /**
     * Checks whether the stage has reached its time limit
     */
    public function hasTimedOut(float $now, float $timeout): bool
    {
        return $now >= $this->started + $timeout;
    }

    /**
     * Checks for a complete event stream and a clean settled response
     */
    public function responseIsComplete(bool $hasPartialEvent): bool
    {
        return !$hasPartialEvent && $this->tools === [] && $this->settled && !$this->aborted
            && $this->stopReason === 'stop';
    }

    /**
     * Returns the last assistant text for private evidence
     */
    public function finalText(): string
    {
        return $this->final;
    }

    /**
     * Reports the monitor outcome after writing the final evidence
     */
    public function finish(int $code): void
    {
        $this->lifecycle = $code === 0 ? 'completed' : 'failed';
        $this->exitCode = $code;
        $this->emit("Process complete (exit $code); evidence still requires coordinator review");
    }

    /**
     * Writes a sanitized progress line to the available outputs
     */
    public function emit(string $message): void
    {
        $this->lastOutput = monotonic();
        $elapsed = (int) ($this->lastOutput - $this->started);
        $text = display($message, 480);
        $line = sprintf("[%s %02d:%02d] %s\n", $this->role, intdiv($elapsed, 60), $elapsed % 60, $text);
        fwrite($this->log, $line);
        fflush($this->log);
        $this->observation?->publish($text, $this->lifecycle, $this->exitCode);
        // Drop live output rather than wait for the reader or change an unknown caller mode.
        $wasBlocking = self::stdoutBlocking();
        if ($wasBlocking === null || !@stream_set_blocking(STDOUT, false)) {
            return;
        }
        try {
            @fwrite(STDOUT, $line);
        } finally {
            if ($wasBlocking) {
                @stream_set_blocking(STDOUT, true);
            }
        }
    }

    /**
     * Records lifecycle and activity from a Pi event
     */
    public function event(stdClass $event): void
    {
        $kind = $event->type ?? null;
        if (!is_string($kind)) {
            return;
        }
        switch ($kind) {
            case 'agent_start':
                $this->lifecycle = 'running';
                $this->settled = false;
                $this->stopReason = null;
                $this->activity = 'agent working';
                break;
            case 'message_start':
                if (($event->message->role ?? null) === 'assistant') {
                    $this->activity = 'waiting for agent response';
                }
                break;
            case 'message_update':
                // Never render thinking, arguments, partial source or tool results.
                $this->activity = 'agent responding';
                break;
            case 'message_end':
                $message = $event->message ?? null;
                if (($message->role ?? null) === 'assistant') {
                    $this->stopReason = $message->stopReason ?? null;
                    $parts = [];
                    foreach ($message->content ?? [] as $block) {
                        if (($block->type ?? null) === 'text') {
                            $parts[] = $block->text ?? '';
                        }
                    }
                    $this->final = implode("\n", $parts);
                    if (trim($this->final) !== '') {
                        $this->emit($this->final);
                    }
                    if (in_array($this->stopReason, ['error', 'aborted'], true)) {
                        $this->emit("Agent response {$this->stopReason}; awaiting Pi retry/settlement");
                    }
                }
                break;
            case 'tool_execution_start':
                $name = display($event->toolName ?? 'tool', 60);
                $path = '';
                if (in_array($name, ['read', 'write', 'edit'], true)) {
                    $path = $event->args->path ?? $event->args->file_path ?? '';
                }
                $label = trim($name.' '.display($path, 160));
                $this->tools[$event->toolCallId ?? ''] = [$label, monotonic()];
                $this->activity = $label;
                $this->emit("Started $label");
                break;
            case 'tool_execution_end':
                $id = $event->toolCallId ?? '';
                [$label, $started] = $this->tools[$id] ?? [display($event->toolName ?? 'tool'), monotonic()];
                unset($this->tools[$id]);
                $this->emit(sprintf(
                    '%s: %s (%.1fs)',
                    $label,
                    ($event->isError ?? false) ? 'failed' : 'finished',
                    monotonic() - $started
                ));
                $this->activity = 'agent working';
                break;
            case 'auto_retry_start':
            case 'auto_retry_end':
            case 'compaction_start':
            case 'compaction_end':
                $this->activity = str_replace('_', ' ', $kind);
                $this->emit($this->activity);
                break;
            case 'agent_settled':
                $this->settled = true;
                $this->aborted = ($event->aborted ?? null) !== false;
                $this->lifecycle = 'settled-awaiting-exit';
                $this->activity = 'Pi settled; waiting for process exit';
                $this->emit($this->activity);
                break;
        }
    }

    /**
     * Reports the current activity after a quiet interval
     */
    public function heartbeatIfDue(float $interval): void
    {
        if (monotonic() - $this->lastOutput < $interval) {
            return;
        }

        if ($this->tools !== []) {
            [$label, $started] = reset($this->tools);
            $this->emit(sprintf(
                'Still running %s (%.0fs); %d active tool(s)',
                $label,
                monotonic() - $started,
                count($this->tools)
            ));
        } else {
            $this->emit("Still running — {$this->activity}");
        }
    }

    /**
     * Reads the inherited stdout blocking mode when the host exposes it
     */
    private static function stdoutBlocking(): ?bool
    {
        $metadata = stream_get_meta_data(STDOUT);
        if ($metadata['stream_type'] === 'STDIO') {
            return $metadata['blocked'];
        }
        // PHP's socket metadata can report its own default instead of the inherited OS flag.
        if (PHP_OS_FAMILY === 'Darwin') {
            $descriptor = @fopen('/dev/fd/1', 'r+b'); // A plain stream over a duplicate of stdout.
            if ($descriptor !== false) {
                $blocked = stream_get_meta_data($descriptor)['blocked'];
                fclose($descriptor);

                return $blocked;
            }
        } elseif (PHP_OS_FAMILY === 'Linux') {
            $descriptorInformation = @file_get_contents('/proc/self/fdinfo/1');
            if (
                $descriptorInformation !== false
                && preg_match('/^flags:\s+([0-7]+)$/m', $descriptorInformation, $flags)
            ) {
                return (octdec($flags[1]) & 04000) === 0; // Linux O_NONBLOCK on the supported hosts.
            }
        }

        return null;
    }
}
