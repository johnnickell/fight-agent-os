<?php

declare(strict_types=1);

namespace Fight\Runtime;

/**
 * Class IngressClient
 *
 * Discovers the explicit supplier and resolves consumer checkout selections
 */
final class IngressClient
{
    /**
     * Resolves the optional user-owned discovery file without following aliases
     */
    public static function pointer(): string
    {
        $base = getenv('XDG_CONFIG_HOME');
        if ($base === false) {
            $base = (getenv('HOME') ?: '').'/.config';
        }
        $path = $base.'/fight/local-ingress.json';
        Native::require(
            str_starts_with($base, '/') && Native::canonical($path) === $path && !is_link($path),
            'Discovery requires a canonical absolute configuration path'
        );

        return $path;
    }

    /**
     * Writes only the optional discovery pointer
     */
    public static function install(string $source, string $supplier): void
    {
        $path = self::pointer();
        $value = ['supplier' => $source];
        Native::require(
            !file_exists($path) || json_decode(Native::read($path), true, flags: JSON_THROW_ON_ERROR) === $value,
            'Another local supplier is configured; inspect and explicitly remove that pointer before replacement'
        );
        Native::writePrivate($path, Native::json($value, JSON_PRETTY_PRINT)."\n");
        echo 'Local supplier discovery: '.$path."\nRegistry: ".DomainBinding::registry($supplier)."\n";
    }

    /**
     * Resolves an exact project root and selects a registered checkout
     */
    public static function target(
        string $root,
        ?string $selector = null,
        bool $preview = false,
        bool $bindingRemoval = false
    ): Installation {
        Native::require(
            str_starts_with($root, '/') && realpath($root) === $root && is_dir($root),
            'Select an exact canonical project root'
        );
        $installation = Installation::resolve($root, $selector, bindingRemoval: $bindingRemoval);
        Native::require($installation->main === $root, 'Project root must be the canonical checkout');
        if ($installation->isolated) {
            if ($preview || str_starts_with($selector ?? '', '/')) {
                Native::require($selector === $installation->checkout, 'Use the exact registered consumer checkout');
            }
            $installation->verifyLinkedCheckout();

            return $installation;
        }
        if ($preview || is_file($root.'/etc/local-tooling.json')) {
            $project = self::profile($root)['project'] ?? null;
            Native::require(
                is_string($project) && preg_match('/^[a-z0-9][a-z0-9-]*$/D', $project) === 1,
                'Invalid local tooling project'
            );

            return new Installation($root, $root, $project, null, false);
        }

        return $installation;
    }

    /**
     * Reads the selected project's local tooling profile
     *
     * @return array<string, mixed>
     */
    public static function profile(string $checkout): array
    {
        $file = $checkout.'/etc/local-tooling.json';
        Native::require(
            is_file($file) && !is_link($file) && Native::canonical($file) === $file,
            'Selected checkout has no regular local tooling profile'
        );
        $result = json_decode(Native::read($file), true, flags: JSON_THROW_ON_ERROR);
        Native::require(is_array($result), 'Invalid local tooling profile');

        return $result;
    }
}
