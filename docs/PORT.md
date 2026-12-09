# Porting the super-administrator console — `platform.console`

The account of what the legacy's platform console did, what this plugin ports,
what it refuses to port, what the project has to supply, and every decision that
needed a reason.

**Status: ported as code, migrations and tests. Not run against a real HTTP
request, and not run against a MySQL database.** The legacy cannot be run here
either: its schema is built at runtime by `CREATE TABLE IF NOT EXISTS` in
`public/admin_dash/_bootstrap.php`, and there is no dump. Every legacy claim below
is a `file:line` citation, and each one is asserted by
`tests/Integration/LegacyClaimsTest.php` against the line it names.

| | |
|---|---|
| Solves | `platform.console` |
| Folder / namespace | `hkm-plugin-platform-console` / `Plugins\PlatformConsole\` |
| Legacy source (read) | `public/admin_dash/` (all of it), `public/admin_dash/ajax/*` (all 27 endpoints), `public/api/services/{AdminWatcher,NotificationDispatcher,firebase_credentials}.php`, `tools/store_firebase_key.php`, the school-side readers of the eleven tables (see §1) |
| Tables owned | **five**, all CENTRAL: `a_elimu_super_admins`, `a_elimu_sa_audit_log`, `a_elimu_sa_tasks`, `a_elimu_sa_task_phases`, `super_admin_broadcasts` |
| Requires | `database.management` |
| Exposes | `PlatformConsoleContract` — 12 methods; 11 routes (under `/api/console`, `auth` filter, `admin` face); 0 jobs; 0 events; 0 env vars |
| Central connection | `CentralConnectionSource` — **the project must bind it** (§10); unbound, every call is 503 |

---

## 1. Classification: CENTRAL or TENANT, with evidence

This system is database-per-tenant, and this subsystem is the exception: a super
administrator sits above every school. So every one of the eleven legacy tables
was classified before a line of this port was written. The rule applied:

- A table is **CENTRAL** when its rows describe no one school: no school column,
  a super-administrator as creator, or a platform-wide fact.
- A table is **TENANT** when its rows belong to one school, or its only reader or
  writer is a school-side request.

| # | Legacy table | Class | Ported here? | Owner | Evidence |
|---|---|---|---|---|---|
| 1 | `a_elimu_sa_tasks` | **CENTRAL** | **yes** | this plugin | No school column in its DDL (`public/admin_dash/_bootstrap.php:77-107`). Created by a super administrator (`public/admin_dash/ajax/save_task.php:113`) and read only with that creator's name (`public/admin_dash/ajax/_tasks_common.php:191`). Its only readers are the console endpoints. |
| 2 | `a_elimu_sa_task_phases` | **CENTRAL** | **yes** | this plugin | Child of #1 (`public/admin_dash/_bootstrap.php:111-123`). The school-calendar port (`hkm-plugin-school-calendar/docs/PORT.md`, §1) independently assigns it to the super-administrator board. |
| 3 | `a_elimu_super_admins` | **CENTRAL** | **yes** | this plugin | The seats. Its DDL has no school column (`public/admin_dash/_bootstrap.php:22-40`) and its only login reader is the console login (`public/admin_dash/ajax/auth.php:67-68`). |
| 4 | `a_elimu_sa_audit_log` | **CENTRAL** | **yes** | this plugin | Platform actions (`public/admin_dash/ajax/_tasks_common.php:64-78`, `public/admin_dash/ajax/update_school_status.php`). Its DDL has no school column (`public/admin_dash/_bootstrap.php:60-72`). |
| 5 | `super_admin_broadcasts` | **CENTRAL** | **yes**, the log only | this plugin | No `school_id`; its only writer takes the sender from the super-administrator session (`public/admin_dash/ajax/notify_send.php:45`, `public/admin_dash/ajax/notify_send.php:49`). `school-notifications` declined it for this reason (its PORT.md §2). The fan-out to parents is **not** this plugin's (§9). |
| 6 | `admin_watch_state` | TENANT | no | **none in code** | A cursor per watched table, written from every tenant request's shutdown (`public/api/services/AdminWatcher.php:86`, `public/api/_bootstrap.php:108`). Its sources are school tables (`public/api/services/AdminWatcher.php:108`). `hkm-plugin-push/docs/PORT.md:16` lists it among push's tables, but push's migrations create no such table (its only migration creates `push_devices` and `push_outbox`). Unowned in code. |
| 7 | `tasks` | TENANT | no | **none** | The school-level teacher notice. Written from a school session with `school_id` (`public/save_task.php:7`) and linked by `school_id` (`public/save_task.php:41`). Not the super-administrator board. No plugin claims it. |
| 8 | `task_teachers` | TENANT | no | **none** | The link of #7, keyed by `school_id` (`public/save_task.php:41`). |
| 9 | `super_admin` (singular) | TENANT, by location | no | **none** | A SECOND super-administrator credential store, read on the school host by the school login (`public/login_setups.php:95`) and by the mobile API (`public/api_login.php:48`). No writer in the tree. The port's answer is to retire it in favour of #3, which the project must decide (§7, F-SECOND-STORE). |
| 10 | `app_secrets` | CENTRAL by nature | no | **none** | One platform-wide row holding a Firebase service account, sealed (`tools/store_firebase_key.php:15`). `school-messaging/docs/PORT.md` names it and says it "was not opened" (its §7). A credential store is a module of its own. See §6, F-WRAP-KEY. |
| 11 | `deleted_accounts` | TENANT | no | **none** | A parent's deletion snapshot with `school_id` (`public/student/requests/parent_requests.php:150`), written in the same transaction as the school's own `DELETE FROM families` (`public/student/requests/parent_requests.php:173`), and read per school by the notification pipeline (`public/admin_notification_unified.php:226`). `school-portal/docs/PORT.md` §7.8 says its port does not reproduce the deletion. Unowned. See §8. |

### 1.1 Does a central table belong in Tenancy's `CENTRAL_TABLES`?

**Yes, if the project adopts the list.** `hkm-plugin-tenancy/Infrastructure/Guard/CentralTableGuard.php`
holds `CENTRAL_TABLES` (`tenants`, `user_tenants`, `tenant_invitations`,
`tenant_hosts`), and its docblock states the rule: a name belongs there only when
no tenant migration creates it. Four of this plugin's five tables qualify:
`a_elimu_super_admins`, `a_elimu_sa_audit_log`, `a_elimu_sa_tasks`,
`a_elimu_sa_task_phases`, and `super_admin_broadcasts`. Each is created by
`database/migrations/` and by no `tenant-template/`, which
`tests/Unit/MigrationParityTest.php` asserts.

The name `a_elimu_sa_audit_log` is NOT the trap the guard documents: that trap is
`audit_log`, which `hkm-plugin-audit` also creates in its tenant template. The
legacy name is distinct, so it can be listed. **This port does not edit the Tenancy
plugin** (the brief forbids it). The list is for the project to add through
`TENANCY_CENTRAL_TABLES` or a change to the guard, after checking no tenant migration
creates a table of the same name.

### 1.2 The connection decision, which the tables force

A central table read through the request's `DatabasePort` lands in the TENANT
database for every school request (`hkm-plugin-tenancy/CLAUDE.md`, "Two planes").
So every repository of this module is built over `CentralConnectionSource`, a port
the project binds to `$manager->default()`. The request's port is never resolved.
`tests/Integration/ContractWiringTest.php::a_console_write_lands_in_the_central_database_and_never_in_the_requests`
proves it with a transient request port and two real databases.

---

## 2. The plugin choice: a new plugin, not an extension

`hkm-plugin-platform-tasks` already exists, with the domain `platform.tasks`. It
owns no tables, and its PORT.md names three of these five (`A_ELIMU_SA_TASKS`,
`A_ELIMU_SA_TASK_PHASES`, `task_teachers`). The scaffold is wrong about one of
them (`task_teachers` is school-level, §1 #8), and it cannot hold the other two
decisions.

**Decision: a new plugin, `platform-console` (`platform.console`).** Three reasons, in
order of weight:

1. **The authority check has to exist once.** Tasks, audit, broadcasts and the
   seats all answer to one question: is this caller an admitted super
   administrator? Split across plugins that question is answered in several places,
   and a missing check hides in whichever copy was forgotten. The privilege suite
   (`PrivilegeEscalationTest`) tests one `seat()` path, and that is the point.
2. **The audit trail is a dependency of every action,** so it cannot be a sibling
   plugin the tasks reach for. It lives beside the actions it records.
3. **One domain, one folder, one namespace.** `platform.console` /
   `hkm-plugin-platform-console` / `Plugins\PlatformConsole\` agree. Nothing in the
   name is borrowed from the scaffold.

**Consequence the user must decide:** `platform-tasks` still declares
`platform.tasks` and still names the three tables in its README and PORT.md. Both
plugins now claim the task board. This port does not edit that plugin. Retire the
scaffold, or delete its claim, in its own repository. Left as it is, the two
claims are a documentation conflict, not a boot conflict: no two plugins declare
the same table name in their migrations.

---

## 3. The account

### 3.1 What the console is

A super administrator signs in, sees a task board, creates and moves tasks through
a fixed workflow, withdraws tasks, announces to parents, and reads the audit
trail. All of it is platform-scoped: no school is named by any of these records.

### 3.2 The seat

Every method of the contract takes the kernel's `Identity` and decides who the
caller is from `a_elimu_super_admins`, **on that call**. The identity's userId must
be a positive decimal integer naming a row whose status is `active`
(`ConsoleService::seat()`). A role in the identity's claims is never consulted.
That is the decision school-access D10 makes for the same reason.

Two further preconditions run in the same call, before the seat is read: the
identity must be CENTRAL, meaning an empty tenant (D27), and a personal access
token must carry the `console:administer` ability (D28).

### 3.3 The order every action follows

1. **Seat** — re-read the operator, or refuse (401 for a guest, 403 for a non-seat
   or inactive seat). A refused caller who is identified is recorded
   `ACCESS_DENIED`, best-effort.
2. **Validate** — pure checks. A malformed request writes **nothing**, not even
   an audit row: validation is not an action.
3. **Audit** — the action's row is written and committed BEFORE the effect. If the
   row cannot be written, the action does not happen (503).
4. **Effect** — inside a transaction. Every write that depends on the current state
   is a compare-and-set on `revision`.

A refused transition or a missing id comes AFTER step 3, so it is still recorded:
an attempt that fails is still an attempt. This is why an audit row means "requested
and validated", not "succeeded". The task and broadcast rows say what happened.

### 3.4 The sign-in

`authenticate(email, password, ip)` is the one method a guest may call. It returns
a view, not a session. The project issues the session, as school-access D22
decides. It refuses one way for every failure a stranger could cause (an unknown
e-mail and a wrong password return the same error code and message), and it spends
the same hash work on an unknown e-mail as on a wrong password
(`ConsoleService::dummy()`, asserted by `AuthenticationFlowTest::an_unknown_e_mail_still_spends_a_hash_check`).
The seat's state (inactive, suspended) is revealed only after the password is right.

A successful sign-in is audited BEFORE the last-login stamp, and the stamp is
written only after the audit row. If the row cannot be written, nobody is signed in
(`AuthenticationFlowTest::a_success_whose_audit_row_cannot_be_written_is_refused_and_nobody_is_signed_in`).

### 3.5 The task workflow

The five transitions (`start`, `pause`, `resume`, `complete`, `reopen`) are the
legacy's, with its refusal messages in French, in its order of checks
(`public/admin_dash/ajax/update_task_status.php:68-160`). The rules are pure
functions in `Domain/Tasks/TaskRules.php`, unit-tested without a database.

RISK is **derived**, not stored. An emergency task whose deadline is in the past is
`risk` on the board; a read writes nothing. The legacy wrote `status = 'risk'` from
a sweep that ran on every request (`public/admin_dash/ajax/_tasks_common.php:94-113`).

---

## 4. The contract surface

| Method | Who | Refuses with |
|---|---|---|
| `authenticate(email, password, ip)` | a guest | 401 bad credentials; 403 inactive; 503 audit cannot be written |
| `operatorFor(Identity)` | a seat | 401 guest; 403 not a seat / inactive |
| `listTasks(Identity)` | a seat | 401, 403 |
| `createTask(Identity, CreateTaskCommand)` | a seat | 401, 403, 422 validation, 503 |
| `updateTask(Identity, id, CreateTaskCommand)` | a seat | 401, 403, 404, 409 moved underneath, 422, 503 |
| `transitionTask(Identity, id, TaskAction, report)` | a seat | 401, 403, 404, 409, 422 refused transition, 503 |
| `setPhaseStatus(Identity, phaseId, ?PhaseStatus)` | a seat | 401, 403, 404, 503 |
| `withdrawTask(Identity, id, reason)` | a seat | 401, 403, 404, 409, 422 reason, 503 |
| `openBroadcast(Identity, BroadcastDraft)` | a seat | 401, 403, 503; the draft refuses 0 parents |
| `settleBroadcast(Identity, id, DeliveryCounts)` | a seat | 401, 403, 404, 503 |
| `broadcastHistory(Identity)` | a seat | 401, 403 |
| `auditTrail(Identity, limit)` | a seat | 401, 403 |

**Routes** (`module.json`, prefix `/api/console`, filter `auth`, face `admin`):
`GET /me`, `GET|POST /tasks`, `PUT /tasks/{id}`,
`POST /tasks/{id}/transitions/{action}`, `POST /tasks/{id}/withdraw`,
`POST /phases/{id}/status`, `GET|POST /broadcasts`, `POST /broadcasts/{id}/settle`,
`GET /audit`. The sign-in is NOT a route of this module: a route here would sit
behind the console's filters, and the project owns the sign-in page and its rate
limit.

**Jobs**: none. **Events**: none emitted, none subscribed. **Env vars**: none; every
knob is a constant.

---

## 5. Decisions

Each is a decision a reviewer will read. The "instead of" is the rejected option.

**D1. A new plugin, not an extension of `platform-tasks`** (§2).

**D2. Every repository holds the central connection, from a port the project binds.**
*Instead of* the request's `DatabasePort`, which is the tenant's under Tenancy (§1.2).
Unbound, the console refuses with 503 and never falls back to the request's port
(`ContractWiringTest::without_a_bound_central_source_…`).

**D3. The central holder is INTERNAL to the module.** `CentralConnection` carries the
raw central handle. A public binding would let any module that requires
`platform.console` resolve it and read the central tables. It is `bindInternal()`,
which is shared within the request as well (`ContractWiringTest::the_central_connection_holder_is_not_resolvable_from_another_module`).
The brief asked for `singleton()`; this is the one deviation, and the reason is this
test. The transaction manager stays a public shared singleton, because it holds no
data.

**D4. The transaction manager is bound explicitly over the central connection.**
The kernel builds it from the core container's port (`OnDemandLoader`), which is the
central one here only by accident of how the project registers ports. Pinned by
`ContractWiringTest::the_transaction_manager_is_one_instance_over_the_central_connection`.

**D5. The seat is read on every call, not trusted from the session.** An
administrator deactivated mid-session loses access on the next call
(`PrivilegeEscalationTest::a_seat_deactivated_mid_session_loses_access_on_its_next_call`).
The legacy re-checks nothing after sign-in (§6, F-SESSION-TRUST).

**D6. A role in the token is not a permission.** The identity's roles are ignored.
A forged `super_admin` claim on a non-seat is 403 (`PrivilegeEscalationTest`, the
"forged claim" caller).

**D7. Audit before effect, and an unrecorded action does not happen.** The legacy
writes its row after the change (`public/admin_dash/ajax/save_task.php:172`,
`public/admin_dash/ajax/update_task_status.php:164`) and swallows its errors
(`public/admin_dash/ajax/_tasks_common.php:75-77`). Here `writeOrRefuse()` throws.
Pinned by `TaskFlowTest::an_action_whose_audit_row_cannot_be_written_does_not_happen`
and `DataQualityTest`.

**D8. The refusal's own audit row is best-effort, and it is the only swallowed one.**
A wrong password or a non-seat caller is refused whether or not the row lands. A lost
row must not turn a refusal into a success or into a 503. Enforced by
`GuardrailsTest::the_only_swallowed_throwable_is_the_refusal_audit`. A reviewer
should note that this is the one place an audit failure is allowed to pass.

**D9. A recorded action is an intent.** The audit row is written before the effect
and says what was requested. Because of that, the row alone cannot prove success.
`TaskFlowTest::the_action_is_recorded_before_it_takes_effect_even_when_the_effect_then_fails`
shows the row is there when the write fails.

**D10. Validation before audit.** A malformed request writes no row
(`TaskFlowTest::a_half_filled_phase_is_refused_and_a_malformed_request_writes_no_audit_row`).
Logging rejected input would let anyone with the console fill the audit table.

**D11. A stale write is refused, not merged.** Every state-dependent write is a
compare-and-set on `revision`. The legacy read a task, decided, then wrote with no
check (`public/admin_dash/ajax/update_task_status.php:58-82`). Here a concurrent write
between the read and the update matches zero rows and the caller gets 409
(`TaskFlowTest::a_task_changed_between_the_read_and_the_write_is_refused_with_a_conflict`).
A test with a racing port proves the race path, because a single SQLite connection
cannot race for real.

**D12. Withdrawal, not deletion.** The legacy deletes a task and its phases
(`public/admin_dash/ajax/delete_task.php:33-34`), taking the completion report with
them. Here `withdrawTask()` sets three columns and deletes nothing, and the board stops
showing the task. The completion report is a record. Tested by
`TaskFlowTest::withdrawing_a_task_keeps_its_row_its_phases_and_its_report`.
The one remaining DELETE is the phase sync of an edit (§11, limitation L3).

**D13. RISK is derived at read time.** A read writes nothing. The legacy swept on every
request (`public/admin_dash/ajax/_tasks_common.php:94-113`). Pinned by
`TaskFlowTest::an_overdue_emergency_shows_risk_and_a_read_writes_nothing`.

**D14. Epoch seconds, not DATETIME.** The legacy reads and writes through
`UNIX_TIMESTAMP()` and `FROM_UNIXTIME()` to keep the timezone out of PHP
(`public/admin_dash/ajax/_tasks_common.php:115-121`). An integer removes the question.
`SchemaFidelityTest::a_legacy_datetime_is_an_epoch_integer_here`.

**D15. The reference code is derived from the id.** `TSK-YYYY-NNNN`
(`public/admin_dash/ajax/save_task.php:121`). Unique without a second sequence.

**D16. The sign-in refuses one way.** Unknown e-mail, wrong password: the same error
code, message and status. The legacy tells the caller which of the two it was
(`public/admin_dash/ajax/auth.php:76-78` gives one message, but the audit row at
`public/admin_dash/ajax/auth.php:77` records the typed e-mail; see F-LOGIN-EMAIL).

**D17. The audit row records no typed e-mail and no password.** A failed sign-in
is recorded as `unknown_account` or `wrong_password` against the seat id, never as
the e-mail typed. `AuthenticationFlowTest::the_password_is_never_written_to_the_audit_log`.

**D18. The stored credential is a bcrypt hash, verified with the kernel's
`HashingPort`.** `password_verify` semantics, timing-safe `check()`. No plaintext
column exists (`SchemaFidelityTest::the_seat_table_has_no_plaintext_credential_column`).

**D19. The hasher has no default. A module that cannot verify a credential does not
start.** `ContractWiringTest::without_a_hashing_port_the_module_does_not_start`.

**D20. Seats are not created by this module.** No endpoint, no method. The legacy
creates them only by the seed (`public/admin_dash/_bootstrap.php:156-190`), which runs
on every page load (§6, F-SEED). A seat is created by the migration or by the project's
own tooling, and the console never does it. A creation endpoint would be the
largest privilege in the module, and nothing in the legacy asked for one.

**D21. A broadcast is recorded before it is sent, and settled after.** The legacy
does the same (`public/admin_dash/ajax/notify_send.php:45` before `public/admin_dash/ajax/notify_send.php:61`). A broadcast to
nobody is refused before anything is written (`BroadcastDraft::of`, citing
`public/admin_dash/ajax/notify_send.php:39`).

**D22. The fan-out is the project's.** `school.notifications` has no family-wide
method (`hkm-plugin-school-notifications/API/Contracts/SchoolNotificationsContract.php`).
Writing one would give this console a path into every school's families, and that
authority belongs to the school side. The project calls the fan-out between
`openBroadcast()` and `settleBroadcast()`.

**D23. The audit trail is readable only by a seat, and only its last 200 rows.**
`auditTrail()` clamps the limit to 1-200.

**D24. Errors are French and user-facing; codes are English and stable.** The
refusal's `errorCode` is for the caller's logic. `ConsoleRefused` implements the
kernel's `HttpStatusAware` so ErrorStage answers with the status, not an opaque 500.

**D25. A failed write leaves no partial effect, including when the failure is the commit.**
Every write path rolls back before the exception leaves the service. The rollback goes through
`ConsoleService::abandon()`, which calls the kernel's manager AND then the driver directly, because
the manager's own rollback is a no-op once its depth has reached zero (see L5). Pinned by
`TaskFlowTest::a_failed_commit_leaves_no_open_transaction_on_the_central_connection`.

**D26. A broadcast's sender is the seat's id and name, read in the same call.** Not
the session's `elimu_sa_name`, which the legacy trusted (`notify_send.php:50`).

---

**D27. An empty tenant is the central context, and it is not "all tenants".** This
console serves the platform, so the identity must carry no tenant. A non-empty tenant
is a school's user, and its userId is a number in that school's space, not a seat id.
Such an identity is refused `not_an_operator` (403), with the audit detail `tenant_bound`,
before the seat is read. Nothing in this module scopes by tenant: the console is
cross-tenant by design, and that authority belongs to the seat alone. An empty tenant
does not widen anything here; it is simply the only context admitted.
The tokens that reach this check are `session` (tenant from the login-time user row),
`api_key` (`PersonalAccessTokenLayer`, tenant always `''`) and `jwt` (tenant from the
signed `tnt` claim). **Not verified:** that the project's central sign-in mints operator
sessions with an empty tenant. An operator who signs in through a school context will
be refused, and the first symptom is `not_an_operator` with the detail `tenant_bound`.
Pinned by `CredentialGateTest::a_tenant_bound_identity_is_refused_even_when_its_user_id_names_a_seat`.

**D28. A bearer credential may do only what it was minted for.** A personal access token
carries its abilities in `permissions`, and the console previously ignored them, so a
token minted to read could write. An `api_key` identity now needs `console:administer`
(`ConsoleService::ABILITY`) in addition to its seat, and is refused `ability_missing`
(403) otherwise, with the refusal audited. A browser `session` has no abilities list and is
judged by its seat. Scope of the rule: it covers the `api_key` type only. The `jwt`
type's permissions come from the project's claims, which this module has not verified,
so it is not gated by ability here. Note also that `Identity::hasPermission()` treats a
`'*'` as every permission, so a token minted with `'*'` passes the ability: whether the
Auth plugin lets a user mint `'*'` was not verified. Pinned by
`CredentialGateTest` (the three token cases).

## 6. Findings in the legacy

Each finding is a registered, asserted citation. Severity is this port's view.
**Nothing here is a secret value**: the values are read by `LegacyClaimsTest` into
memory, asserted absent from this plugin, and never printed.

**F-SEED (critical, rotate).** `public/admin_dash/_bootstrap.php` seeds two
super-administrator accounts with default passwords, on the two literal lines
`public/admin_dash/_bootstrap.php:161` and `public/admin_dash/_bootstrap.php:169`. The seed runs on every include
(`public/admin_dash/_bootstrap.php:200`), and `public/admin_dash/ajax/auth.php:21`
includes it on every sign-in attempt, before any check. An unauthenticated request
can therefore write to the seat table. **Rotate both accounts, remove the literals,
and stop the seed running on each request.** school-access records the same finding
as F-DEFAULT-SEED; this port does not duplicate its detail.

**F-WRAP-KEY (critical, rotate).** `public/api/services/firebase_credentials.php:22`
defines the AES-256-GCM wrap key as a 64-hex literal in the source tree. The file
seals the Firebase service account into `app_secrets` (`public/api/services/firebase_credentials.php:23`, `public/api/services/firebase_credentials.php:30`). The tool's own
comment says the two halves are kept apart: "the DB holds ciphertext, the repository
holds the wrap key, neither is enough alone"
(`tools/store_firebase_key.php:16-17`). **That separation holds only while the two
are on different hosts.** The repository is deployed to the server (the
`.gitignore` comment says `git ftp` ships tracked files), so the wrap key and the
ciphertext end up on one server. The legacy tree is not a git repository here, so
whether the key was ever committed is **not verified**. **Rotate the wrap key, re-seal
the service account under a new key held outside the tree (environment or a secrets
store), and re-issue the Firebase key.** Do not record the key in any document.

**F-DB-PASSWORD (high, rotate).** `public/config.php:5` assigns the database password
as a literal. school-access records it as F-DB-PASSWORD. The value is not written here.
**Rotate it, and keep `config.php` out of the deployed tree.**

**F-SESSION-TRUST (high).** The guard of every admin endpoint checks that the session
holds an `elimu_sa_id` key and nothing else: `public/admin_dash/ajax/_tasks_common.php:38`,
`public/admin_dash/ajax/_notify_common.php:48`, `public/admin_dash/main_admin_dash.php:11`.
No endpoint reads `A_ELIMU_SUPER_ADMINS` after sign-in. The status is read only
at the sign-in (`public/admin_dash/ajax/auth.php:82`), and the last-login stamp is the
only later write (`public/admin_dash/ajax/auth.php:90`). **A deactivated administrator
keeps every console right until the session ends.** With the remember cookie, that
can be thirty days (F-REMEMBER). This port reads the seat on every call (D5).

**F-REMEMBER (high).** The remember-me token is inserted into `A_ELIMU_SA_SESSIONS`
(`public/admin_dash/ajax/auth.php:120`) and set in a cookie (`public/admin_dash/ajax/auth.php:130`). Its only later
read is the sign-out's delete (`public/admin_dash/logout.php:10`, `public/admin_dash/logout.php:15`). No sign-in
reads it. The "revocable" thirty-day session is a cookie nothing can revoke. Not ported
(school-access F-REMEMBER).

**F-LOGIN-EMAIL (medium).** The failed-sign-in audit row stores the typed e-mail
(`public/admin_dash/ajax/auth.php:77`, `"email=$email"`). A typed e-mail is a guess at a
seat's address, and the log outlives the guess. This port records the seat id and a
reason, never the typed value (D17).

**F-LOGIN-OPEN (medium).** The sign-in has a CSRF check (`public/admin_dash/ajax/auth.php:46`)
and no attempt counter. A patient guesser has no limit. school-access F-SA-LOGIN records the
same finding. This port does not add a limit: the project's sign-in page owns it (§4).

**F-AUDIT-AFTER (high).** The legacy writes the audit row AFTER the change, and the
change is a session write first: the success row at `public/admin_dash/ajax/auth.php:136`
follows the session it names at `public/admin_dash/ajax/auth.php:97`. The task writers do the same
(`public/admin_dash/ajax/save_task.php:172`, `public/admin_dash/ajax/update_task_status.php:164`).
This port writes before the effect (D7).

**F-AUDIT-SWALLOW (high).** The audit helpers catch every error and return
(`public/admin_dash/ajax/_tasks_common.php:75-77`, `public/admin_dash/ajax/auth.php:37-39`).
A lost row looks like a written one. The exit from an impersonation does the same
(`public/admin_dash/ajax/impersonate_exit.php:51-53`) and then restores the console
anyway, because the audit is "a side-channel, not a gate" (`public/admin_dash/ajax/impersonate_exit.php:52`).

**F-DELETE (high).** `public/admin_dash/ajax/delete_task.php:33-34` deletes a task, its
phases and its completion report. The report is the record of the work (the legacy
forces at least twenty characters of it, `public/admin_dash/ajax/update_task_status.php:44`).
This port withdraws (D12).

**F-READ-THEN-WRITE (medium).** The workflow reads the row and then writes it with no
lock and no check (`public/admin_dash/ajax/update_task_status.php:58-82`). Two starts can
both pass. This port uses a compare-and-set (D11).

**F-RISK-WRITE (low).** A read of the board writes: the sweep runs on every request
(`public/admin_dash/ajax/_tasks_common.php:94-113`). It is correct, and it is a write on
every read. This port derives RISK (D13).

**F-SECOND-STORE (medium).** Two super-administrator credential stores exist: the seat
table read by the console (`public/admin_dash/ajax/auth.php:68`) and the table read by
the school sign-in (`public/login_setups.php:95`), with the same `email` and a different
id column. Nothing keeps them in step. Ownership of the second is unclaimed (§1 #9).

**F-DELETED-ACCOUNTS (high).** The parent deletion is a hard delete of the family's links
(`public/student/requests/parent_requests.php:173`), with a snapshot row written in the
same transaction (`public/student/requests/parent_requests.php:150`). See §8.

**F-OPEN-APPROVAL (critical, outside `admin_dash/`).** `public/update_approval.php` reads
`teacher_id` from the request (`public/update_approval.php:10`), deletes the approvals of
a school (`public/update_approval.php:38`) and inserts the replacement (`public/update_approval.php:44`), with no session and no CSRF check.
school-access records it as F-APPROVAL-OPEN. Listed here because it is the most
exposed write in the tree, and it sits beside the console.

**F-IMPERSONATE-EXIT (high).** `public/admin_dash/ajax/impersonate_exit.php` has no
session guard. Its gate is the snapshot in the session (`public/admin_dash/ajax/impersonate_exit.php:30`), and the identity it
restores is the snapshot's `sa_id` (`public/admin_dash/ajax/impersonate_exit.php:79`), which is never checked against the seat
table. Reached by GET or POST. school-access F-IMPERSONATION-TIME and
F-IMPERSONATION-AUDIT cover the impersonation itself; this entry is the exit path.

**F-SHOWN-SCHOOL-TASKS (low, ownership).** The school-level `tasks` and `task_teachers`
(§1 #7-8) have no owner in the workspace. A school's teacher notices are stored with
no plugin accountable for them.

---

## 7. Unauthenticated and unauthorised endpoints

The brief asks for every one, with a verified citation. The sweep below reads each
file of `public/admin_dash/` and of its `ajax/` directory (27 endpoints). **No
endpoint of `ajax/` is reachable without a session key**; every one checks for it
either directly or through a helper that refuses before any output. None of them
checks the seat.

### 7.1 Unauthenticated by design

| Endpoint | What it does without a session | Citation |
|---|---|---|
| `public/admin_dash/index.php` | renders the sign-in page; redirects a session that already holds the key | `public/admin_dash/index.php:9` |
| `public/admin_dash/ajax/auth.php` | the sign-in. CSRF-checked; no attempt limit (F-LOGIN-OPEN); runs the seed on every request (F-SEED) | `public/admin_dash/ajax/auth.php:21`, `public/admin_dash/ajax/auth.php:46` |
| `public/admin_dash/logout.php` | no session check; deletes the remember row named by the cookie it is sent, with no method check | `public/admin_dash/logout.php:10`, `public/admin_dash/logout.php:15` |
| `public/admin_dash/_bootstrap.php` | include-only (refuses direct HTTP), but runs the seed write when included by an unauthenticated request | `public/admin_dash/_bootstrap.php:12`, `public/admin_dash/_bootstrap.php:200` |
| `public/admin_dash/config.php` | include-only (refuses direct HTTP) | `public/admin_dash/config.php:3` |

### 7.2 Reachable without a seat: guarded by a snapshot only

| Endpoint | The gate | Citation |
|---|---|---|
| `public/admin_dash/ajax/impersonate_exit.php` | the session must hold a snapshot; the identity restored is the snapshot's and is not re-checked (F-IMPERSONATE-EXIT) | `public/admin_dash/ajax/impersonate_exit.php:30`, `public/admin_dash/ajax/impersonate_exit.php:79` |

### 7.3 Guarded by a session key only (not by the seat)

Every endpoint below refuses a session with no `elimu_sa_id`, and accepts a session
whose seat has since been deactivated (F-SESSION-TRUST).

| Endpoint | Guard | Citation |
|---|---|---|
| `ajax/_curriculum_admin.php` (helper) | direct at include | `public/admin_dash/ajax/_curriculum_admin.php:32` |
| `ajax/_notify_common.php` (helper) | function, called per endpoint | `public/admin_dash/ajax/_notify_common.php:48` |
| `ajax/_tasks_common.php` (helper) | direct at include | `public/admin_dash/ajax/_tasks_common.php:38` |
| `ajax/delete_curriculum_book.php` | helper | `public/admin_dash/ajax/delete_curriculum_book.php:18` |
| `ajax/delete_cotation.php` | direct | `public/admin_dash/ajax/delete_cotation.php:30` |
| `ajax/delete_subject_group.php` | direct | `public/admin_dash/ajax/delete_subject_group.php:33` |
| `ajax/delete_task.php` | helper | `public/admin_dash/ajax/delete_task.php:13` |
| `ajax/get_class_subjects.php` | direct | `public/admin_dash/ajax/get_class_subjects.php:25` |
| `ajax/get_curriculum_books.php` | helper | `public/admin_dash/ajax/get_curriculum_books.php:15` |
| `ajax/get_global_ponderation.php` | direct | `public/admin_dash/ajax/get_global_ponderation.php:27` |
| `ajax/get_schools.php` | direct | `public/admin_dash/ajax/get_schools.php:12` |
| `ajax/get_tasks.php` | helper | `public/admin_dash/ajax/get_tasks.php:18` |
| `ajax/impersonate_school.php` | direct | `public/admin_dash/ajax/impersonate_school.php:45` |
| `ajax/notify_history.php` | helper | `public/admin_dash/ajax/notify_history.php:8` |
| `ajax/notify_preview.php` | helper | `public/admin_dash/ajax/notify_preview.php:12` |
| `ajax/notify_send.php` | helper | `public/admin_dash/ajax/notify_send.php:16` |
| `ajax/notify_targets.php` | helper | `public/admin_dash/ajax/notify_targets.php:18` |
| `ajax/register_school.php` | direct | `public/admin_dash/ajax/register_school.php:97` |
| `ajax/save_curriculum_book.php` | helper | `public/admin_dash/ajax/save_curriculum_book.php:27` |
| `ajax/save_global_ponderation.php` | direct | `public/admin_dash/ajax/save_global_ponderation.php:35` |
| `ajax/save_global_subject.php` | direct | `public/admin_dash/ajax/save_global_subject.php:36` |
| `ajax/save_task.php` | helper | `public/admin_dash/ajax/save_task.php:24` |
| `ajax/update_school_status.php` | direct | `public/admin_dash/ajax/update_school_status.php:24` |
| `ajax/update_subject_group.php` | direct | `public/admin_dash/ajax/update_subject_group.php:38` |
| `ajax/update_task_phase.php` | helper | `public/admin_dash/ajax/update_task_phase.php:15` |
| `ajax/update_task_status.php` | helper | `public/admin_dash/ajax/update_task_status.php:33` |
| `main_admin_dash.php` (the console page) | direct | `public/admin_dash/main_admin_dash.php:11` |

Every write endpoint above also checks CSRF through its helper or directly. The
checked list is `taskRequirePost()`, `notify_post_body()`, `curriculumRequirePost()`,
and an inline `hash_equals` in each direct writer. The sweep found no write without one.

---

## 8. `deleted_accounts`: does the legacy really delete? Yes

`public/student/requests/parent_requests.php` deletes a parent's account on request.
It snapshots the account into `deleted_accounts` (`public/student/requests/parent_requests.php:150`) and then deletes every
`families` row of the family (`public/student/requests/parent_requests.php:173`), in one transaction. The snapshot is what
the admin alert reads (`public/admin_notification_unified.php:226`). So the legacy
deletes the family's LINKS to the school, and the students and the school's
records are kept (the code's own comment: "`students` rows themselves are NOT
deleted", `parent_requests.php:129-130`).

**Finding: a hard deletion of school-held family records,** under a parent's own
password. The snapshot is a trail, but it is not the withdrawal the rest of this
family keeps (`school-grading` keeps the row, `school-archives` destroys nothing
without a decision).

**What this port does: nothing.** The table is TENANT (§1 #11) and unowned. Its owner
should withdraw the link (set a `withdrawn_at`), not delete it, and should record the
decision. This port does not write it.

---

## 9. Relations to the neighbouring ports

**`school.access` (impersonation).** That port owns `impersonation_sessions` and its
logic. This plugin does not duplicate them. It answers the same question about the
seat: `school.access` asks this plugin's data (the seat) through its `PrincipalDirectory`,
which the project binds. The seat table here is the answer to "is this super
administrator still active", and `school.access` must not keep its own copy.

**`school.notifications` (broadcasts).** `school-notifications` declined
`super_admin_broadcasts` and named a platform console as its owner (its §2). This
plugin takes the log. The fan-out to parents is not here: it writes tenant rows,
through `school.notifications`, and it needs a family-wide method that contract does
not have (`raiseForFamilies` in its §2). Until that method exists, the project
calls the school side per school, between `openBroadcast()` and `settleBroadcast()`.
A crash between the two leaves an announcement recorded with zero counts. That is the
honest state, and `settleBroadcast()` is how it is corrected.

**`hkm-plugin-push` (`admin_watch_state`).** Push lists the table and does not create it.
Its owner should either create it or disclaim it (§1 #6).

---

## 10. What the project must supply

These are not optional. The module refuses or does not start without them.

- **`CentralConnectionSource`** — bind it to the central database
  (`$manager->default()` under Tenancy). Unbound, every call is 503, and nothing falls back
  to the request's port (D2). Bind it in the CORE container; the module's default refuses
  and is replaced only when the project has bound its own.
- **`HashingPort`** — the kernel's port, bound by the crypto plugin or the project. No
  default: without it the module does not start (D19).
- **`ClockPort`** — optional. The module uses the system clock if it is absent.
- **The sign-in page and its rate limit** — the project's `authenticate()` caller, and
  the limit that F-LOGIN-OPEN lacks.
- **The session.** `authenticate()` returns a view. The project issues the session, and
  must re-resolve the seat on each request by calling `operatorFor()` (D5).
- **The fan-out** between `openBroadcast()` and `settleBroadcast()`, through
  `school.notifications`.
- **Seats.** Created by the project's own migration or tooling, never by a request (D20).
  The first seat must be created with a hash the project chooses.
- **Retirement of the second store and the seed.** Decisions for the project's owner (§6, F-SEED, F-SECOND-STORE).

---

## 11. Limitations, and what the port cannot fix

- **L1. A patient guesser can try the sign-in without limit.** The port does not
  rate-limit (F-LOGIN-OPEN). The project must.
- **L2. The audit trail records intent, not outcome** (D9). A reviewer who needs a
  success record must read the task or broadcast row.
- **L3. Phases removed by an edit are deleted.** The legacy does the same
  (`public/admin_dash/ajax/save_task.php:162-165`). A phase that was completed is lost when
  an edit leaves it out. Kept for fidelity; the completion report on the task survives.
  A future change should withdraw removed phases.
- **L4. Denied callers are audited without a rate.** A flood of non-seat requests
  writes a flood of `ACCESS_DENIED` rows. The rows are best-effort (D8) and the table
  is not pruned by this port.
- **L5. The kernel's `TransactionManager::commit()` defect.** It decrements `$depth` before it
  calls the driver's commit. A throwing driver commit leaves the depth at zero and the PDO
  transaction open, and the manager's `rollback()` then returns without touching the driver. This
  port works around it locally in `ConsoleService::abandon()`, which asks the driver to roll back
  when it is still in a transaction. The kernel is not changed (the brief forbids it), so the
  defect remains for every other module that uses the manager. Fix it in the kernel: call the
  driver first, and decrement after.
- **L6. No IP address reaches the write actions.** `authenticate()` takes an optional
  `ip`; the write methods record `null`. The project's controller may add it through a
  later contract change. The legacy recorded `REMOTE_ADDR` on every row.
- **L7. The sign-in stores no rehash.** A change of bcrypt cost needs a reset path. The
  legacy has none either.
- **L8. Withdrawal has no undo.** A withdrawn task stays withdrawn. That is deliberate
  (the record is kept); a restore is a future decision.
- **L9. Broadcast delivery is only as good as the fan-out's report.** The counts are
  whatever the project settles.
- **L10. The legacy's remember token, the second store and `app_secrets` are not ported.**
  They are findings for their owners (§6).

---

## 12. What was verified, and what was not

**Verified (by the test suites, run here):**

- Every rule of the workflow, the sign-in and the broadcast, against a real migrated
  SQLite database built from the five migrations (`MigratedSqlite`, ground).
- The bcrypt verification with a real `password_verify`, not a deterministic fake.
- The privilege rule for each of the 11 methods, against eight kinds of non-operator.
- The connection decision, with a transient request port and two real databases.
- Every legacy citation: 128 registered, each read, each asserted to contain its claim,
  and every citation in this plugin's text registered. The registry is checked in both
  directions.
- The absence of every legacy secret value from this plugin.
- The guardrails: no superglobal, no environment read, domain imports, controllers of at most
  three statements, the seat check on every method, audit before effect, the one
  swallowed error, the one DELETE.
- The schema against the legacy DDL in both directions.

**Falsifiability pass.** 78 mutants, each applied alone, each run against the FULL suite under a
per-run deadline enforced in PHP, each restored and checksummed, the tree verified byte-identical
to its baseline at the end. 22 are security reversions (the seat check, the guest refusal, a plain
comparison for the credential, the audit row after the change or swallowed, the password or the
typed e-mail written to an audit row or a refusal, a secret written into the module, the central
holder made public, the request database used for a write, the sign-in route declared).

- 75 killed, every kill from a test that names the decision the mutant reverses (3 by tests added
  during the pass: the controller identity test, and the two uniqueness tests in the schema suite).
- 1 survivor, **proven equivalent**: W06 removes `readonly` from `CentralConnection`'s class header,
  but its constructor-promoted property is still `readonly`, so no behaviour changes.
- 1 no-op control (S20) reported as such, not as a survivor.
- 1 patch against dead code (D08): the risk sort key was removed because the emergency and deadline
  keys already order every risk task first, so no test can distinguish it.
- Two survivors were test defects, not product defects, and were fixed by strengthening the test: the
  underscore wildcard in the sign-in (a look-alike seat must not answer a typed pattern), and
  the controller identity (the audit trail read as a guest).

**NOT verified:**

- **No real HTTP request has run through this module.** Every test is a PHP call against
  the contract. The routes are declared; the controllers are not exercised over HTTP.
- **Not run against MySQL.** The migrations were compiled for SQLite. The `ENUM` and the
  `INTEGER` columns, the `lastInsertId()` sequence argument, and the `LIKE '$2y$%'`
  invariant are checked on SQLite only.
- **The legacy was never run.** Each claim is a line read in the source. The DDL is
  reconstructed from `CREATE TABLE IF NOT EXISTS` and the `ALTER`s, not from a dump.
- **The bcrypt cost** of the production hasher is the project's. The suite uses cost 4.
- **Concurrency is simulated.** A racing port proves the compare-and-set's failure path. No
  two real connections raced.
- **The live server** was not inspected. Whether the wrap key or the database password was
  ever committed is not verified: the legacy tree is not a git repository.
- **The kernel's `ErrorStage` mapping** of `HttpStatusAware` was read from its docblock, not
  exercised through a pipeline.

---

## 13. Files

| Path | What it is |
|---|---|
| `Domain/Operators/OperatorStatus.php`, `Domain/Shared/Operator.php` | the seat and its lifecycle |
| `Domain/Tasks/{TaskRules,TaskState,TaskStatus,TaskType,TaskAction,PhaseStatus,TransitionRefused}.php` | the workflow, pure |
| `Domain/Audit/AuditAction.php` | the action names written to the audit log |
| `Domain/Broadcast/{BroadcastDraft,DeliveryCounts}.php` | the announcement and its counts, validated |
| `API/Contracts/PlatformConsoleContract.php` | the published surface |
| `API/Exceptions/ConsoleRefused.php` | every refusal, with its status (`HttpStatusAware`) |
| `API/DTO/*` | the commands and the views that leave the plugin |
| `Application/Services/ConsoleService.php` | the seat, the audit and the decisions |
| `Application/Contracts/CentralConnectionSource.php` | the port the project binds |
| `Infrastructure/Persistence/*` | the repositories, over the central connection |
| `Infrastructure/Defaults/UnwiredCentralConnectionSource.php` | the refusing default |
| `Infrastructure/Http/*` | three-statement controllers and the request reader |
| `Provider.php` | the wiring, and why each binding is the kind it is |
| `module.json` | the manifest the kernel reads |
| `database/migrations/2026_11_13_00010{1..5}_*` | the five central tables |
| `tests/Support/LegacyCitations.php` | the registry every citation is checked against |
