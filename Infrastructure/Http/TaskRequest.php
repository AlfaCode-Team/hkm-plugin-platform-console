<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Infrastructure\Http;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use Plugins\PlatformConsole\API\DTO\CreateTaskCommand;
use Plugins\PlatformConsole\API\DTO\PhaseInput;
use Plugins\PlatformConsole\Domain\Tasks\TaskType;

/**
 * Reads a task out of a request body. Shape only: every rule is the service's.
 * A missing or non-scalar field becomes an empty string or zero, and the service
 * then refuses it with a French message, rather than an exception here.
 */
final class TaskRequest
{
    public static function command(Request $request): CreateTaskCommand
    {
        $type = TaskType::tryFrom((string) $request->input('task_type', 'normal')) ?? TaskType::Normal;
        $deadline = $request->input('deadline_ts');

        $phases = [];
        foreach ((array) $request->input('phases', []) as $phase) {
            if (! is_array($phase)) {
                continue;
            }
            $phases[] = new PhaseInput(
                id: (int) ($phase['id'] ?? 0),
                title: (string) ($phase['title'] ?? ''),
                description: (string) ($phase['description'] ?? ''),
            );
        }

        return new CreateTaskCommand(
            title: (string) $request->input('title', ''),
            description: (string) $request->input('description', ''),
            type: $type,
            deadlineAt: is_numeric($deadline) ? (int) $deadline : null,
            phases: $phases,
        );
    }
}
