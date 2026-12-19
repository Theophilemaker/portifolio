<?php
// app/Helpers/Rbac.php
// Server-side Role-Based Access Control (RBAC) backed by existing tp_roles + tp_role_permissions.
// Super Admin (role_id = 1) always has unrestricted access.

class Rbac {
    public const MODULES = [
        'portfolio' => 'Portfolio Content',
        'projects'  => 'Project Management & Kanban',
        'clients'   => 'Client Portal & Records',
        'finance'   => 'Invoices, Quotes & Finance',
        'tickets'   => 'IT Support Tickets',
        'messages'  => 'Client Messaging Center',
        'security'  => 'Security Center & Audit Logs',
        'settings'  => 'Site Settings, Themes & Motion',
        'staff'     => 'Staff & Role Permissions',
    ];

    public static function currentRoleId(PDO $db): int {
        if (isset($_SESSION['admin_role_id'])) {
            return (int)$_SESSION['admin_role_id'];
        }
        if (empty($_SESSION['admin_id'])) return 0;
        try {
            $s = $db->prepare("SELECT role_id FROM tp_admins WHERE id = ? LIMIT 1");
            $s->execute([(int)$_SESSION['admin_id']]);
            $rid = (int)($s->fetchColumn() ?: 1);
            $_SESSION['admin_role_id'] = $rid;
            return $rid;
        } catch (Throwable $e) {
            return 1;
        }
    }

    public static function can(PDO $db, string $module, string $action = 'view'): bool {
        if (empty($_SESSION['admin_id'])) return false;
        $roleId = self::currentRoleId($db);
        if ($roleId === 1) return true; // Super Admin
        $col = match ($action) {
            'edit'   => 'can_edit',
            'delete' => 'can_delete',
            default  => 'can_view',
        };
        try {
            $s = $db->prepare("SELECT `$col` FROM tp_role_permissions WHERE role_id = ? AND module_key = ? LIMIT 1");
            $s->execute([$roleId, $module]);
            return (int)$s->fetchColumn() === 1;
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function requirePermission(PDO $db, string $module, string $action = 'view'): void {
        if (!self::can($db, $module, $action)) {
            Security::logEvent($db, 'access_denied', 'high', "Role lacked {$action} permission on module '{$module}'");
            http_response_code(403);
            die('<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>403 Forbidden</title></head>'
              . '<body style="font-family:Inter,sans-serif;background:#0B1020;color:#F8FAFC;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;">'
              . '<div style="text-align:center;max-width:440px;padding:32px;background:#151E32;border:1px solid #26344D;border-radius:14px;">'
              . '<h2 style="color:#EF4444;margin-top:0;">Access Denied (403)</h2>'
              . '<p style="color:#94A3B8;">Your staff role does not have permission to perform this action.</p>'
              . '<a href="dashboard.php" style="display:inline-block;margin-top:12px;padding:10px 18px;border-radius:10px;background:#7C3AED;color:#fff;text-decoration:none;">Return to Dashboard</a>'
              . '</div></body></html>');
        }
    }

    /** Convenience guard for legacy pages: GET checks 'view', POST checks 'edit'. */
    public static function enforce(string $module): void {
        if (empty($_SESSION['admin_id'])) return;
        $db = (new Database())->getConnection();
        $action = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') ? 'edit' : 'view';
        self::requirePermission($db, $module, $action);
    }
}
