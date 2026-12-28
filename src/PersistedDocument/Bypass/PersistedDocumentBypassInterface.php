<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument\Bypass;

use Symfony\Component\HttpFoundation\Request;

interface PersistedDocumentBypassInterface
{
    /**
     * Whether the caller may send any document although only registered ones are accepted.
     *
     * Called once per HTTP request, only when the mode is "enforce".
     */
    public function isTrusted(Request $request, string $schemaName): bool;
}
