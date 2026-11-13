<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity;
use Plugins\PlatformConsole\API\Contracts\PlatformConsoleContract;
use Plugins\PlatformConsole\Domain\Broadcast\BroadcastDraft;
use Plugins\PlatformConsole\Domain\Broadcast\DeliveryCounts;

/**
 * The announcement is recorded here; the fan-out to parents happens in the
 * PROJECT, between `open` and `settle`, through school.notifications. A project
 * that never calls `settle` leaves the row with zero counts, which is the honest
 * answer for an announcement whose delivery was not reported.
 */
final class BroadcastController
{
    public function __construct(
        private readonly PlatformConsoleContract $console,
    ) {}

    public function index(Request $request): Response
    {
        return Response::json(array_map(static fn ($b) => $b->toArray(), $this->console->broadcastHistory($this->who($request))));
    }

    public function open(Request $request): Response
    {
        $draft = BroadcastDraft::of((string) $request->input('title', ''), (string) $request->input('body', ''), (string) $request->input('audience_kind', ''), (string) $request->input('audience_label', ''), (string) $request->input('audience_json', '[]'), (int) $request->input('parents', 0));

        return Response::json(['id' => $this->console->openBroadcast($this->who($request), $draft)], 201);
    }

    public function settle(Request $request, string $id): Response
    {
        $counts = DeliveryCounts::of((int) $request->input('devices', 0), (int) $request->input('pushed', 0), (int) $request->input('failed', 0));
        $this->console->settleBroadcast($this->who($request), (int) $id, $counts);

        return Response::empty(204);
    }

    private function who(Request $request): Identity
    {
        return $request->identity() ?? Identity::guest();
    }
}
