<?php

declare(strict_types=1);

namespace Fight\Harness\Observation;

use RuntimeException;

/**
 * Class SocketStageObservation
 */
final class SocketStageObservation implements StageObservation
{
    private readonly mixed $server;
    private readonly array $file;
    private array $clients = [];
    private array $snapshot;

    /**
     * Constructs SocketStageObservation
     */
    public function __construct(private readonly string $path, array $identity, float $heartbeat)
    {
        $parent = realpath(dirname($path));
        if (!str_starts_with($path, '/') || $parent === false || !str_starts_with($parent.'/', getcwd().'/var/')) {
            throw new RuntimeException('Observation socket must be under this checkout’s var directory');
        }
        $parentMetadata = stat($parent);
        if (
            $parentMetadata['uid'] !== posix_getuid() || ($parentMetadata['mode'] & 0077) !== 0
            || file_exists($path) || is_link($path)
        ) {
            throw new RuntimeException('Observation socket needs an unused path in an owner-only directory');
        }
        $maximum = PHP_OS_FAMILY === 'Darwin' ? 103 : 107;
        if (strlen($path) > $maximum) {
            throw new RuntimeException('Observation socket path is too long');
        }
        $context = stream_context_create(['socket' => ['backlog' => 4]]);
        $server = @stream_socket_server(
            'unix://'.$path,
            $errno,
            $error,
            STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
            $context
        );
        if ($server === false) {
            throw new RuntimeException('Observation socket unavailable');
        }
        $this->server = $server;
        $this->file = lstat($path);
        if (!@chmod($path, 0600)) {
            $this->close();
            throw new RuntimeException('Observation socket permissions unavailable');
        }
        stream_set_blocking($server, false);
        $this->snapshot = [
            'version'          => 'fight-child-observation-v1',
            'identity'         => $identity,
            'sequence'         => 0,
            'lifecycle'        => 'starting',
            'exitCode'         => null,
            'heartbeatSeconds' => $heartbeat,
            'text'             => 'Waiting for Pi',
            'kind'             => 'snapshot'
        ];
    }

    /**
     * @inheritDoc
     */
    public function publish(string $text, string $lifecycle, ?int $code): void
    {
        $this->snapshot = array_replace(
            $this->snapshot,
            compact('text', 'lifecycle'),
            ['sequence' => $this->snapshot['sequence'] + 1, 'exitCode' => $code, 'kind' => 'progress']
        );
        $record = stageRecord($this->snapshot);
        foreach ($this->clients as $id => [$client, $pending]) {
            if (strlen($pending) + strlen($record) > 65536) {
                $this->drop($id);
            } else {
                $this->clients[$id][1] .= $record;
            }
        }
        $this->poll();
    }

    /**
     * @inheritDoc
     */
    public function poll(): void
    {
        for ($index = 0; $index < 4 && ($client = @stream_socket_accept($this->server, 0)) !== false; $index++) {
            if (count($this->clients) >= 4 || !stream_set_blocking($client, false)) {
                fclose($client);
                continue;
            }
            $snapshot = stageRecord(array_replace($this->snapshot, ['kind' => 'snapshot']));
            $this->clients[(int) $client] = [$client, $snapshot];
        }
        foreach ($this->clients as $id => [$client, $pending]) {
            if (@fread($client, 1) !== '' || feof($client)) {
                $this->drop($id);
                continue;
            }
            if ($pending !== '') {
                $written = @fwrite($client, $pending);
                if ($written === false) {
                    $this->drop($id);
                } else {
                    $this->clients[$id][1] = substr($pending, $written);
                }
            }
        }
    }

    /**
     * @inheritDoc
     */
    public function close(): void
    {
        if (isset($this->snapshot)) {
            $this->poll();
        }
        foreach (array_keys($this->clients) as $id) {
            $this->drop($id);
        }
        fclose($this->server);
        clearstatcache(true, $this->path);
        $current = @lstat($this->path);
        if ($current && $current['ino'] === $this->file['ino'] && $current['dev'] === $this->file['dev']) {
            @unlink($this->path);
        }
    }

    /**
     * Removes a reader and closes its connection
     */
    private function drop(int $id): void
    {
        fclose($this->clients[$id][0]);
        unset($this->clients[$id]);
    }
}
