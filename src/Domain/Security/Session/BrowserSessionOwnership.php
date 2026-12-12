<?php

declare(strict_types=1);

namespace App\Domain\Security\Session;

use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use SensitiveParameter;

/**
 * Interface BrowserSessionOwnership
 *
 * Identifies a browser session for cookie cleanup without granting reset authority
 */
interface BrowserSessionOwnership
{
    /**
     * Matches current or previously used material to the specified user
     */
    public function matchesBrowserSession(#[SensitiveParameter] RefreshCredential $credential, UserId $userId): bool;
}
