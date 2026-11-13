<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity;
use Plugins\PlatformConsole\API\Contracts\PlatformConsoleContract;
use Plugins\PlatformConsole\Domain\Tasks\PhaseStatus;
use Plugins\PlatformConsole\Domain\Tasks\TaskAction;
use Plugins\PlatformConsole\Infrastructure\Http\TaskRequest;

/** Three lines a method: the body is read, the contract is called, the view is returned. */
final class TaskController
{
    public function __construct(
        private readonly PlatformConsoleContract $console,
    ) {}

    public function index(Request $request): Response
    {
        return Response::json(array_map(static fn ($t) => $t->toArray(), $this->console->listTasks($this->who($request))));
    }

    public function store(Request $request): Response
    {
        return Response::json($this->console->createTask($this->who($request), TaskRequest::command($request))->toArray(), 201);
    }

    public function update(Request $request, string $id): Response
    {
        return Response::json($this->console->updateTask($this->who($request), (int) $id, TaskRequest::command($request))->toArray());
    }

    public function transition(Request $request, string $id, string $action): Response
    {
        return Response::json($this->console->transitionTask($this->who($request), (int) $id, TaskAction::from($action), (string) $request->input('report', ''))->toArray());
    }

    public function phase(Request $request, string $id): Response
    {
        return Response::json($this->console->setPhaseStatus($this->who($request), (int) $id, PhaseStatus::tryFrom((string) $request->input('status', '')))->toArray());
    }

    public function withdraw(Request $request, string $id): Response
    {
        $this->console->withdrawTask($this->who($request), (int) $id, (string) $request->input('reason', ''));

        return Response::empty(204);
    }

    /** The identity the kernel attached, or a guest, which the service refuses with 401. */
    private function who(Request $request): Identity
    {
        return $request->identity() ?? Identity::guest();
    }
}
