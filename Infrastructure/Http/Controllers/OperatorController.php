<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity;
use Plugins\PlatformConsole\API\Contracts\PlatformConsoleContract;

final class OperatorController
{
    public function __construct(
        private readonly PlatformConsoleContract $console,
    ) {}

    public function me(Request $request): Response
    {
        return Response::json($this->console->operatorFor($request->identity() ?? Identity::guest())->toArray());
    }
}
