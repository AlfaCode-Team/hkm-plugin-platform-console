# hkm-plugin-platform-console

The super-administrator console of the Elimu system, ported to the AlfacodeTeam
PhpServicePlatform kernel: operator seats, the task board, the audit trail and the
broadcast log.

| | |
|---|---|
| Solves | `platform.console` |
| Namespace | `Plugins\PlatformConsole\` |
| Contract | `Plugins\PlatformConsole\API\Contracts\PlatformConsoleContract` |
| Tables | five, all CENTRAL (`database/migrations/`); none in any tenant template |
| Requires | `database.management`, and a project-bound `CentralConnectionSource` |

## What it does

- **Sign-in** for a super administrator, against a hashed credential, audited before the
  session is issued.
- **Task board**: create, edit, the five-step workflow (start, pause, resume, complete,
  reopen), phases, withdrawal. RISK is derived from the deadline, not stored.
- **Broadcast log**: an announcement is recorded before it is fanned out, and its delivery
  counts are recorded after.
- **Audit trail**: every action is recorded before it takes effect.

Every call re-reads the caller's seat. A role in the token is never enough.

## Layout

```
API/            the published contract, the refusal type, the commands and the views
Application/    ConsoleService (the decisions) and the central-source port
Domain/         the workflow, the seat, the audit names and the broadcast draft (no imports outside Domain/)
Infrastructure/ repositories over the central connection, the controllers, the refusing default
database/       migrations/ (central only); tenant-template/ is empty by design
docs/PORT.md    the port: classification, decisions, legacy findings, limitations
```

## Running the suites

```
cd hkm-plugin-platform-console
/opt/homebrew/bin/php /Users/user/Documents/HKMCODE/PHP/vendor/bin/phpunit --testsuite unit
/opt/homebrew/bin/php /Users/user/Documents/HKMCODE/PHP/vendor/bin/phpunit --testsuite integration
```

The integration suite needs the kernel's autoloader (for `alfacode-team/ground`). The
legacy-claims suite needs the legacy tree (`PROJECTS/ElimuSystem`) and is skipped
without it; a skip is not a pass.

## The project must supply

- `CentralConnectionSource` bound to the central database. Unbound, every call is 503.
- The kernel's `HashingPort`. Without it the module does not start.
- The sign-in page, its rate limit and the session. The module returns a view; it issues nothing.
- The fan-out to parents between `openBroadcast()` and `settleBroadcast()`.

See `docs/PORT.md` §10.

## Status

Ported as code, migrations and tests. **Not run against a real HTTP request or a MySQL
database.** See `docs/PORT.md` §12.
