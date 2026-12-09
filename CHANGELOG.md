# Changelog

All notable changes to `hkm-plugin-platform-console`.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.2.0] — 2026-12-09
### Added

- **Operator seats.** `a_elimu_super_admins` over the central connection: the seat is read on
  every call, the credential is a bcrypt hash checked with the kernel's `HashingPort`.
  `authenticate()`, `operatorFor()`.
- **The task board.** `a_elimu_sa_tasks` and `a_elimu_sa_task_phases`: `listTasks()`,
  `createTask()`, `updateTask()`, `transitionTask()` (start, pause, resume, complete, reopen),
  `setPhaseStatus()`, `withdrawTask()`.
- **The broadcast log.** `super_admin_broadcasts`: `openBroadcast()`, `settleBroadcast()`,
  `broadcastHistory()`.
- **The audit trail.** `a_elimu_sa_audit_log`, written before every action takes effect:
  `auditTrail()`.
- **Routes** under `/api/console` (filter `auth`, face `admin`): 11 routes, listed in
  `module.json`. No sign-in route.
- **`ConsoleRefused`** implements the kernel's `HttpStatusAware`: every refusal answers with its
  own status.
- **Tests.** 165 tests: 46 unit, 119 integration, including a privilege suite with one test per
  method, a wiring suite that proves the central connection, a schema-fidelity suite in both
  directions, guardrails over comment-stripped source, a data-quality suite with a negative control,
  and a legacy-claims suite that checks 128 citations against their lines in both directions.

### Changed — behaviour that differs from the legacy, deliberately

- **The seat is re-read on every call.** The legacy checked only that a session key existed
  (`public/admin_dash/ajax/_tasks_common.php:38`), so a deactivated administrator kept access until
  the session ended.
- **The audit row is written before the change, and an audit row that cannot be written refuses the
  change.** The legacy wrote it after (`public/admin_dash/ajax/save_task.php:172`) and swallowed its
  errors (`public/admin_dash/ajax/_tasks_common.php:75-77`).
- **Withdrawal replaces deletion.** `delete_task.php` removed the task, its phases and its completion
  report (`public/admin_dash/ajax/delete_task.php:33-34`). `withdrawTask()` keeps all three, and
  requires a reason of 10 to 500 characters.
- **RISK is derived, not stored.** The legacy wrote `status = 'risk'` from a sweep on every request
  (`public/admin_dash/ajax/_tasks_common.php:94-113`). A read here writes nothing. The stored status
  column no longer accepts `risk`.
- **Compare-and-set on every state-dependent write.** A `revision` column is new. The legacy's
  read-then-write transitions had no check (`public/admin_dash/ajax/update_task_status.php:58-82`);
  a concurrent write now yields 409.
- **Timestamps are epoch integers.** The legacy `DATETIME` columns are read through
  `UNIX_TIMESTAMP()` (`public/admin_dash/ajax/_tasks_common.php:115-121`). Here they are integers.
- **A too-long completion report is refused, not truncated.** The legacy clamped it
  (`public/admin_dash/ajax/save_task.php:51`). Silently truncating a written record is not kept.
- **A failed sign-in does not record the typed e-mail.** The legacy recorded it
  (`public/admin_dash/ajax/auth.php:77`). The row now holds the seat id and a reason.
- **An unknown e-mail and a wrong password return the same refusal, and cost the same hash work.**
- **`sent_by_id` is an unsigned integer.** The legacy stored the seat id in a VARCHAR(64).
- **`a_elimu_sa_audit_log` gained `actor`.** The legacy's `admin_id` cannot hold a refused caller.
- **Validation refusals write no audit row.** A malformed request is not an action.
- **A broadcast to zero parents is refused before it is recorded**
  (`public/admin_dash/ajax/notify_send.php:39`).

### Not reproduced

- The super-administrator remember-me token (`public/admin_dash/ajax/auth.php:120`). It was never
  checked (school-access F-REMEMBER).
- The second super-administrator store (`public/login_setups.php:95`) and its school-side sign-in.
- The seed of default super-administrator accounts that runs on every page load
  (`public/admin_dash/_bootstrap.php:200`). The port creates no seats.
- The parent account deletion (`public/student/requests/parent_requests.php:173`). Not this module's
  table, and unowned (`docs/PORT.md` §8).
- The fan-out of a broadcast to parents. It writes tenant rows, through `school.notifications`.
- The `admin_watch_state` cursor, `app_secrets` and the school-level `tasks` and `task_teachers`
  (`docs/PORT.md` §1).
- Any route for the sign-in.

### Known limitations

- Not run over HTTP, and not run against MySQL. The suites use a real SQLite database.
- A patient guesser can attempt the sign-in without limit. The project owns the rate limit.
- The audit row records intent, not outcome.
- A phase removed by an edit is deleted, as the legacy did.
- Denied callers are audited without a rate limit.
- The kernel's `TransactionManager::commit()` defect is worked around here (`ConsoleService::abandon()`),
  not fixed.
- No IP address reaches the write actions.
- The sign-in stores no rehash on a change of cost.

### Verification

- `unit`: 46 tests. Pure rules: the workflow, risk derivation, the board order, the broadcast draft,
  the refusal statuses, the migration parity.
- `integration`: 119 tests over a real migrated SQLite database built from the five migrations.
- Falsifiability: 78 mutants injected one at a time (22 of them security reversions) against the full suite; 75 killed, 1 equivalent (W06), 1 no-op control, 1 patch against dead code removed. See `docs/PORT.md` §12.
