<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity;
use Plugins\PlatformConsole\API\Contracts\PlatformConsoleContract;

final class AuditController
{
    public function __construct(
        private readonly PlatformConsoleContract $console,
    ) {}

    public function index(Request $request): Response
    {
        return Response::json(array_map(static fn ($a) => $a->toArray(), $this->console->auditTrail($this->who($request), (int) $request->query('limit', 100))));
    }

    private function who(Request $request): Identity
    {
        return $request->identity() ?? Identity::guest();
    }
}
