<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Tests\Support;

/**
 * Every `file.php:NN` (or `NN-MM`) that this plugin's code or documents cite as
 * evidence of the legacy's behaviour, with the substring the cited line must
 * contain.
 *
 * Paths are relative to the root of the legacy tree (ElimuSystem), so every
 * citation names its full path, as the workspace rules require.
 *
 * LegacyClaimsTest checks this registry in BOTH directions: every entry must name
 * a real line containing its substring, and every citation found in this plugin's
 * text must be a key here. A citation typed from memory of a file read minutes
 * earlier is therefore a failing test, not a stale comment.
 *
 * @return array<string, string>
 */
final class LegacyCitations
{
    public static function all(): array
    {
        return [
            // ── _bootstrap.php: the DDL the tables are reconstructed from ──
            'public/admin_dash/_bootstrap.php:22-40' => 'CREATE TABLE IF NOT EXISTS `A_ELIMU_SUPER_ADMINS`',
            'public/admin_dash/_bootstrap.php:27' => '`password_hash` VARCHAR(255)',
            'public/admin_dash/_bootstrap.php:29' => "ENUM('active','inactive','suspended')",
            'public/admin_dash/_bootstrap.php:60-72' => 'CREATE TABLE IF NOT EXISTS `A_ELIMU_SA_AUDIT_LOG`',
            'public/admin_dash/_bootstrap.php:77-107' => 'CREATE TABLE IF NOT EXISTS `A_ELIMU_SA_TASKS`',
            'public/admin_dash/_bootstrap.php:84' => "ENUM('normal','emergency')",
            'public/admin_dash/_bootstrap.php:86' => "ENUM('pending','in_construction','risk','completed')",
            'public/admin_dash/_bootstrap.php:111-123' => 'CREATE TABLE IF NOT EXISTS `A_ELIMU_SA_TASK_PHASES`',
            'public/admin_dash/_bootstrap.php:116' => "ENUM('pending','completed')",
            'public/admin_dash/_bootstrap.php:161' => "'password'",
            'public/admin_dash/_bootstrap.php:169' => "'password'",
            'public/admin_dash/_bootstrap.php:200' => 'bootstrapElimuSA($pdo);',
            'public/admin_dash/_bootstrap.php:155' => 'Seed default Super Admin accounts',

            // ── _tasks_common.php: the helpers every task endpoint shares ──
            'public/admin_dash/ajax/_tasks_common.php:38' => "if (empty(\$_SESSION['elimu_sa_id']))",
            'public/admin_dash/ajax/_tasks_common.php:64' => 'function taskAudit(',
            'public/admin_dash/ajax/_tasks_common.php:75-77' => 'catch (\Throwable $e)',
            'public/admin_dash/ajax/_tasks_common.php:94-113' => 'function taskSweepRisk',
            'public/admin_dash/ajax/_tasks_common.php:101' => '`deadline_at` < NOW()',
            'public/admin_dash/ajax/_tasks_common.php:107' => "IF(`started_at` IS NULL, 'pending', 'in_construction')",
            'public/admin_dash/ajax/_tasks_common.php:115-121' => 'Timestamp policy',

            // ── auth.php: the super-administrator sign-in ──
            'public/admin_dash/ajax/auth.php:37-39' => 'catch (\Throwable $e)',
            'public/admin_dash/ajax/auth.php:76' => 'password_verify($password, $admin',
            'public/admin_dash/ajax/auth.php:82' => "if (\$admin['status'] !== 'active')",
            'public/admin_dash/ajax/auth.php:90' => 'SET last_login = NOW()',
            'public/admin_dash/ajax/auth.php:97' => "\$_SESSION['elimu_sa_id']",
            'public/admin_dash/ajax/auth.php:136' => "'LOGIN_SUCCESS'",

            // ── update_task_status.php: the workflow ──
            'public/admin_dash/ajax/update_task_status.php:44' => 'const TASK_REPORT_MIN = 20;',
            'public/admin_dash/ajax/update_task_status.php:58-82' => 'SELECT * FROM `A_ELIMU_SA_TASKS` WHERE id = ?',
            'public/admin_dash/ajax/update_task_status.php:68-160' => "if (\$action === 'start')",
            'public/admin_dash/ajax/update_task_status.php:131' => 'COALESCE(started_at, NOW())',
            'public/admin_dash/ajax/update_task_status.php:164' => "taskAudit(\$pdo, 'TASK_' . strtoupper(\$action)",

            // ── save_task.php: create / update ──
            'public/admin_dash/ajax/save_task.php:50' => 'mb_substr($title, 0, 255)',
            'public/admin_dash/ajax/save_task.php:51' => 'mb_substr($descr, 0, 65535)',
            'public/admin_dash/ajax/save_task.php:113' => "(int)\$_SESSION['elimu_sa_id']",
            'public/admin_dash/ajax/save_task.php:121' => "'TSK-' . date('Y')",
            'public/admin_dash/ajax/save_task.php:172' => 'taskAudit($pdo, $action',

            // ── get_tasks.php, delete_task.php, update_task_phase.php ──
            'public/admin_dash/ajax/get_tasks.php:29-34' => 't.created_at DESC',
            'public/admin_dash/ajax/delete_task.php:33' => 'DELETE FROM `A_ELIMU_SA_TASK_PHASES`',
            'public/admin_dash/ajax/delete_task.php:34' => 'DELETE FROM `A_ELIMU_SA_TASKS`',
            'public/admin_dash/ajax/update_task_phase.php:39' => "\$next = \$status !== ''",

            // ── the broadcast: _notify_common.php and notify_send.php ──
            'public/admin_dash/ajax/_notify_common.php:36' => 'const NOTIFY_TITLE_MAX  = 120;',
            'public/admin_dash/ajax/_notify_common.php:37' => 'const NOTIFY_BODY_MAX   = 1000;',
            'public/admin_dash/ajax/_notify_common.php:48' => "if (empty(\$_SESSION['elimu_sa_id']))",
            'public/admin_dash/ajax/_notify_common.php:229-245' => 'CREATE TABLE IF NOT EXISTS `super_admin_broadcasts`',
            'public/admin_dash/ajax/notify_send.php:39' => 'if (!$parents) {',
            'public/admin_dash/ajax/notify_send.php:45' => 'INSERT INTO super_admin_broadcasts',
            'public/admin_dash/ajax/notify_send.php:61' => 'NotificationDispatcher::broadcastToParents(',
            'public/admin_dash/ajax/notify_send.php:70' => 'UPDATE super_admin_broadcasts SET devices',

            // ── the tables this plugin does NOT own, cited as findings ──
            'public/api/services/firebase_credentials.php:22' => 'const ELIMU_SECRET_WRAP_KEY',
            'public/api/services/firebase_credentials.php:23' => 'const ELIMU_FIREBASE_SECRET_NAME',
            'public/api/services/firebase_credentials.php:30' => 'openssl_encrypt(',
            'public/student/requests/parent_requests.php:150' => 'INSERT INTO deleted_accounts',
            'public/student/requests/parent_requests.php:167' => 'DELETE FROM families WHERE family_id = :fid',
            'public/api/services/AdminWatcher.php:86' => 'CREATE TABLE IF NOT EXISTS `admin_watch_state`',
            'public/api/services/AdminWatcher.php:178' => "'deleted_accounts' => ['table' => 'deleted_accounts'",
            'public/admin_dash/ajax/auth.php:68' => 'FROM `A_ELIMU_SUPER_ADMINS`',
            'public/login_setups.php:95' => 'FROM super_admin WHERE email = :email',
            'public/save_task.php:41' => 'INSERT INTO task_teachers (task_id, teacher_id, school_id)',
            'public/api/services/NotificationDispatcher.php:30' => 'table app_secrets, encrypted',

            'public/admin_dash/config.php:3' => 'if (realpath(__FILE__) === realpath(',
            'public/admin_dash/main_admin_dash.php:11' => "if (empty(\$_SESSION['elimu_sa_id']))",
            'public/admin_dash/_bootstrap.php:156-190' => '$seeds = [',
            'public/admin_dash/ajax/_tasks_common.php:191' => 'LEFT JOIN `A_ELIMU_SUPER_ADMINS` sa ON sa.id = t.created_by',
            'public/admin_dash/ajax/_tasks_common.php:64-78' => 'function taskAudit(',
            'public/admin_dash/ajax/auth.php:67-68' => 'FROM `A_ELIMU_SUPER_ADMINS`',
            'public/admin_dash/ajax/auth.php:76-78' => 'password_verify($password, $admin[\'password_hash\'])',
            'public/admin_dash/ajax/delete_task.php:33-34' => 'DELETE FROM `A_ELIMU_SA_TASKS` WHERE id = ?',
            'public/admin_dash/ajax/impersonate_exit.php:51-53' => 'audit is a side-channel, not a gate',
            'public/admin_dash/ajax/save_task.php:162-165' => 'DELETE FROM `A_ELIMU_SA_TASK_PHASES` WHERE task_id = ? AND id NOT IN',
            'tools/store_firebase_key.php:16-17' => 'the DB holds ciphertext,',
            'public/admin_dash/ajax/notify_send.php:49' => "(string) (\$_SESSION['elimu_sa_id'] ?? '')",
            'public/admin_dash/ajax/notify_send.php:50' => "(string) (\$_SESSION['elimu_sa_name'] ?? '')",
            'public/student/requests/parent_requests.php:129-130' => 'Snapshot student names while the link still exists',
            'public/admin_dash/_bootstrap.php:146-153' => "\$addColumn(\$pdo, 'A_ELIMU_SA_TASKS', 'paused_at',",
            'public/admin_dash/ajax/impersonate_exit.php:52' => 'audit is a side-channel, not a gate',
            // ── generated: the guard line of every admin ajax endpoint, and the entry-point guards ──
            'public/admin_dash/_bootstrap.php:12' => 'realpath(__FILE__)',
            'public/admin_dash/index.php:9' => 'if (!empty($_SESSION[\'elimu_sa_id\']))',
            'public/admin_dash/ajax/auth.php:21' => 'require_once dirname(__DIR__) . \'/_bootstrap.php\';',
            'public/admin_dash/ajax/auth.php:46' => 'hash_equals($csrfSession, $csrfPost)',
            'public/admin_dash/ajax/auth.php:67' => 'SELECT id, full_name, role, email, password_hash, status',
            'public/admin_dash/ajax/auth.php:77' => 'LOGIN_FAIL',
            'public/admin_dash/ajax/auth.php:115' => '$_SESSION[\'elimu_sa_remember\'] = true;',
            'public/admin_dash/ajax/auth.php:120' => 'INSERT INTO `A_ELIMU_SA_SESSIONS`',
            'public/admin_dash/ajax/auth.php:130' => 'setcookie(\'elimu_sa_rt\'',
            'public/admin_dash/logout.php:10' => 'if (isset($_COOKIE[\'elimu_sa_rt\'])) {',
            'public/admin_dash/logout.php:15' => '->execute([$_COOKIE[\'elimu_sa_rt\']]);',
            'public/admin_dash/ajax/impersonate_exit.php:30' => 'if (!is_array($snap) || empty($snap[\'sa_id\'])) {',
            'public/admin_dash/ajax/impersonate_exit.php:51' => '} catch (\\Throwable $e) {',
            'public/admin_dash/ajax/impersonate_exit.php:79' => '$_SESSION[\'elimu_sa_id\']    = (int) $snap[\'sa_id\'];',
            'public/config.php:5' => '$__pass = \'',
            'public/update_approval.php:10' => '$teacher_id = isset($_POST[\'teacher_id\'])',
            'public/update_approval.php:38' => 'DELETE FROM approvals WHERE school_id',
            'public/update_approval.php:44' => 'INSERT INTO approvals (school_id, teacher_id',
            'public/api/_bootstrap.php:108' => 'AdminWatcher::scheduleTick($pdo);',
            'public/api/services/AdminWatcher.php:108' => '\'students\' => [\'table\' => \'students\'',
            'public/admin_notification_unified.php:226' => 'FROM deleted_accounts',
            'public/save_task.php:7' => '$school_id = $_SESSION[\'school_id\'] ?? null;',
            'public/save_task.php:41' => 'INSERT INTO task_teachers (task_id, teacher_id, school_id)',
            'public/api_login.php:48' => 'FROM super_admin WHERE email = :email',
            'public/student/requests/parent_requests.php:173' => '$pdo->prepare($delSql)->execute($delParams);',
            'tools/store_firebase_key.php:15' => 'key goes into table app_secrets',
            'tools/store_firebase_key.php:16' => 'the DB holds ciphertext,',
            'tools/store_firebase_key.php:17' => 'neither is enough alone.',
            'public/admin_dash/ajax/_curriculum_admin.php:32' => 'if (empty($_SESSION[\'elimu_sa_id\'])) {',
            'public/admin_dash/ajax/_notify_common.php:48' => 'if (empty($_SESSION[\'elimu_sa_id\'])) {',
            'public/admin_dash/ajax/_tasks_common.php:38' => 'if (empty($_SESSION[\'elimu_sa_id\'])) {',
            'public/admin_dash/ajax/delete_cotation.php:30' => 'if (empty($_SESSION[\'elimu_sa_id\'])) {',
            'public/admin_dash/ajax/delete_curriculum_book.php:18' => 'require_once __DIR__ . \'/_curriculum_admin.php\';',
            'public/admin_dash/ajax/delete_subject_group.php:33' => 'if (empty($_SESSION[\'elimu_sa_id\'])) {',
            'public/admin_dash/ajax/delete_task.php:13' => 'require_once __DIR__ . \'/_tasks_common.php\';',
            'public/admin_dash/ajax/get_class_subjects.php:25' => 'if (empty($_SESSION[\'elimu_sa_id\'])) {',
            'public/admin_dash/ajax/get_curriculum_books.php:15' => 'require_once __DIR__ . \'/_curriculum_admin.php\';',
            'public/admin_dash/ajax/get_global_ponderation.php:27' => 'if (empty($_SESSION[\'elimu_sa_id\'])) {',
            'public/admin_dash/ajax/get_schools.php:12' => 'if (empty($_SESSION[\'elimu_sa_id\'])) {',
            'public/admin_dash/ajax/get_tasks.php:18' => 'require_once __DIR__ . \'/_tasks_common.php\';',
            'public/admin_dash/ajax/impersonate_school.php:45' => 'if (empty($_SESSION[\'elimu_sa_id\'])) {',
            'public/admin_dash/ajax/notify_history.php:8' => 'require __DIR__ . \'/_notify_common.php\';',
            'public/admin_dash/ajax/notify_preview.php:12' => 'require __DIR__ . \'/_notify_common.php\';',
            'public/admin_dash/ajax/notify_send.php:16' => 'require __DIR__ . \'/_notify_common.php\';',
            'public/admin_dash/ajax/notify_targets.php:18' => 'require __DIR__ . \'/_notify_common.php\';',
            'public/admin_dash/ajax/register_school.php:97' => 'if (empty($_SESSION[\'elimu_sa_id\'])) {',
            'public/admin_dash/ajax/save_curriculum_book.php:27' => 'require_once __DIR__ . \'/_curriculum_admin.php\';',
            'public/admin_dash/ajax/save_global_ponderation.php:35' => 'if (empty($_SESSION[\'elimu_sa_id\'])) {',
            'public/admin_dash/ajax/save_global_subject.php:36' => 'if (empty($_SESSION[\'elimu_sa_id\'])) {',
            'public/admin_dash/ajax/save_task.php:24' => 'require_once __DIR__ . \'/_tasks_common.php\';',
            'public/admin_dash/ajax/update_school_status.php:24' => 'if (empty($_SESSION[\'elimu_sa_id\'])) {',
            'public/admin_dash/ajax/update_subject_group.php:38' => 'if (empty($_SESSION[\'elimu_sa_id\'])) {',
            'public/admin_dash/ajax/update_task_phase.php:15' => 'require_once __DIR__ . \'/_tasks_common.php\';',
            'public/admin_dash/ajax/update_task_status.php:33' => 'require_once __DIR__ . \'/_tasks_common.php\';',
        ];
    }
}
