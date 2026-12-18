<?php

declare(strict_types=1);

namespace Fight\Tooling;

use Fight\Runtime\Native;
use RuntimeException;

/**
 * Class DockerRetirement
 *
 * Retires an owner-qualified inventory and counts observed absence, not successful exit codes
 */
final class DockerRetirement
{
    /**
     * Removes only the selected Docker resources, with a fresh owner comparison before each effect
     *
     * @phpstan-param array<string,array{kind:string,id:string}> $original
     * @phpstan-param callable():array<string,array{kind:string,id:string}> $verify
     * @return array{array<string,int>,list<string>}
     */
    public static function remove(string $root, array $original, callable $verify): array
    {
        $failures = [];
        $removed = ['containers' => 0, 'volumes' => 0, 'networks' => 0, 'image_tags' => 0];
        foreach ($original as $key => $resource) {
            if (!self::present($verify, $key)) {
                continue;
            }
            ['kind' => $kind, 'id' => $id] = $resource;
            try {
                if ($kind === 'containers') {
                    Native::run(['docker', 'stop', '--timeout', '20', $id], $root);
                    if (self::present($verify, $key)) {
                        Native::run(['docker', 'rm', '--volumes', $id], $root);
                    }
                } else {
                    $noun = match ($kind) {
                        'volumes' => 'volume',
                        'networks' => 'network',
                        'image_tags' => 'image',
                        default => throw new RuntimeException('Unsupported Docker retirement kind: '.$kind)
                    };
                    Native::run(['docker', $noun, 'rm', $id], $root);
                }
            } catch (RuntimeException $error) {
                $failures[] = $error->getMessage();
            }
            if (self::present($verify, $key)) {
                $failures[] = 'Docker resource still present after retirement: '.$key;
            } else {
                ++$removed[$kind];
            }
        }

        return [$removed, $failures];
    }

    /**
     * Checks fresh native inventory instead of reusing the preceding observation
     *
     * @phpstan-param callable():array<string,array{kind:string,id:string}> $verify
     * @phpstan-impure
     */
    private static function present(callable $verify, string $key): bool
    {
        return isset($verify()[$key]);
    }
}
