<?php

declare(strict_types=1);

/* Container-only configuration: never print private values or override invocation-specific test settings. */
$runtimeSecretsPath = '/run/secrets/application';
if (is_file($runtimeSecretsPath)) {
    try {
        $runtimeValues = json_decode(file_get_contents($runtimeSecretsPath), true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($runtimeValues)) {
            throw new RuntimeException();
        }
        foreach ($runtimeValues as $runtimeName => $runtimeValue) {
            if (
                !is_string($runtimeName)
                || !preg_match('/^[A-Z][A-Z0-9_]*$/D', $runtimeName)
                || !is_string($runtimeValue)
            ) {
                throw new RuntimeException();
            }
            if (getenv($runtimeName) === false || getenv($runtimeName) === '') {
                putenv($runtimeName.'='.$runtimeValue);
            }
        }
    } catch (Throwable) {
        throw new RuntimeException('Invalid installation secret configuration.');
    }
}
unset($runtimeSecretsPath, $runtimeValues, $runtimeName, $runtimeValue);
