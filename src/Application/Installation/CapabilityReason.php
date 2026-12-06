<?php

declare(strict_types=1);

namespace App\Application\Installation;

/**
 * Enum CapabilityReason
 *
 * Maps known observations to stable states and safe guidance
 */
enum CapabilityReason: string
{
    case AVAILABLE = 'available';
    case NOT_CONFIGURED = 'not_configured';
    case NOT_MOUNTED = 'not_mounted';
    case UNREACHABLE = 'unreachable';
    case TIMEOUT = 'timeout';
    case UNHEALTHY = 'unhealthy';
    case MIGRATION_REQUIRED = 'migration_required';
    case MIGRATION_MISMATCH = 'migration_mismatch';
    case MALFORMED_RESPONSE = 'malformed_response';
    case UNSUPPORTED = 'unsupported';
    case NOT_CHECKABLE = 'not_checkable';
    case HOST_INGRESS_NOT_CHECKABLE = 'host_ingress_not_checkable';
    case STALE = 'stale';
    case STORAGE_RESPONDING = 'anonymous_access_refused';
    case PERSISTENCE_NOT_VERIFIED = 'persistence_not_verified';
    case HTTPS_UNVERIFIED = 'https_unverified';
    case INTERNAL_UNAVAILABLE = 'internal_unavailable';

    /**
     * Returns the public observation state
     */
    public function state(): string
    {
        return match ($this) {
            self::AVAILABLE => 'healthy',
            self::MIGRATION_REQUIRED, self::MIGRATION_MISMATCH, self::UNHEALTHY => 'degraded',
            self::NOT_MOUNTED, self::UNREACHABLE, self::TIMEOUT, self::MALFORMED_RESPONSE,
            self::INTERNAL_UNAVAILABLE => 'unavailable',
            self::NOT_CONFIGURED, self::NOT_CHECKABLE, self::PERSISTENCE_NOT_VERIFIED,
            self::HOST_INGRESS_NOT_CHECKABLE, self::HTTPS_UNVERIFIED, self::STORAGE_RESPONDING => 'not_checkable',
            self::UNSUPPORTED => 'unsupported',
            self::STALE => 'stale',
        };
    }

    /**
     * Returns an explanation without incorporating supplier data
     */
    public function explanation(): string
    {
        return match ($this) {
            self::AVAILABLE => 'The declared read-only check passed.',
            self::NOT_CONFIGURED => 'No installation setting was observed for this capability.',
            self::NOT_MOUNTED => 'An approved root mount was not observed. Check the installation mount setup.',
            self::UNREACHABLE => 'The declared service could not be reached from the application.',
            self::TIMEOUT => 'The check exceeded its time limit. Check the service using its operator tools.',
            self::UNHEALTHY => 'The declared service did not return the expected check result.',
            self::MIGRATION_REQUIRED => 'Reviewed migrations are pending. Ask an operator to check database status.',
            self::MIGRATION_MISMATCH => 'The database migration history does not match this release.',
            self::MALFORMED_RESPONSE => 'The service did not return the expected diagnostic response.',
            self::UNSUPPORTED => 'This installation setting is outside the supported diagnostic scope.',
            self::NOT_CHECKABLE => 'The application does not have enough information to check this capability.',
            self::HOST_INGRESS_NOT_CHECKABLE => 'Not checkable from inside the container. Run ./bin/https check-ingress'
                .' on the host for HTTPS reachability only, not application health or installation readiness.',
            self::STALE => 'The check is too old to describe current availability. Request a fresh report.',
            self::STORAGE_RESPONDING =>
                'Anonymous S3 access refused. Readiness, signed access and durability unverified.',
            self::PERSISTENCE_NOT_VERIFIED => 'Check persistence and recovery with the operator tools.',
            self::HTTPS_UNVERIFIED => 'The app could not verify HTTPS. Check the exact origin with the ingress tools.',
            self::INTERNAL_UNAVAILABLE => 'The check did not complete. Use the response correlation ID for support.',
        };
    }
}
