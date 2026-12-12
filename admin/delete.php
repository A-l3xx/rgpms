<?php
/**
 * RG PMS - Centralised admin delete handler.
 * Accepts POST: type, id, redirect
 */
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin/dashboard.php');
}
csrf_check();

$type     = trim($_POST['type'] ?? '');
$id       = (int)($_POST['id'] ?? 0);

// ---- Normalize redirect target down to a clean relative path ----
$raw = trim($_POST['redirect'] ?? '');

// Strip scheme + host
if (preg_match('#^https?://[^/]+(.*)$#', $raw, $m)) {
    $raw = $m[1];
}
// Strip BASE_URL prefix if present
if (defined('BASE_URL') && BASE_URL !== '' && str_starts_with($raw, BASE_URL)) {
    $raw = substr($raw, strlen(BASE_URL));
}
// Remove leading slash
$redirect = ltrim($raw, '/');

// Fallback / safety: block anything weird (protocol-relative, external, empty)
if ($redirect === '' || str_contains($redirect, '://') || str_starts_with($redirect, '//')) {
    $redirect = 'admin/dashboard.php';
}

if (!$id || !$type) {
    flash_set('error', 'Invalid delete request.');
    redirect($redirect);
}

$pdo = db();

// Whitelist of deletable resources - table name
$allowed = [
    'project'          => 'projects',
    'client'           => 'clients',
    'quotation'        => 'quotations',
    'invoice'          => 'invoices',
    'material'         => 'materials',
    'material_request' => 'material_requests',
    'personnel'        => 'personnel',
    'photo'            => 'photos',
    'gallery'          => 'gallery',
    'notification'     => 'notifications',
    'meeting'          => 'meetings',
];

if (!isset($allowed[$type])) {
    flash_set('error', 'Unknown resource type.');
    redirect($redirect);
}

$table = $allowed[$type];

try {
    $pdo->beginTransaction();

    // Lock the target row. A missing record must never be reported as deleted.
    $check = $pdo->prepare("SELECT id FROM `$table` WHERE id = ? FOR UPDATE");
    $check->execute([$id]);
    if (!$check->fetchColumn()) {
        throw new RuntimeException('Record not found. It may already have been deleted.');
    }

    if ($type === 'client') {
        // A client profile and its portal login are one logical account.
        $q = $pdo->prepare('SELECT user_id FROM clients WHERE id = ? FOR UPDATE');
        $q->execute([$id]);
        $userId = (int)$q->fetchColumn();

        // Keep construction history; unlink projects rather than deleting them.
        $pdo->prepare('UPDATE projects SET client_id = NULL WHERE client_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM clients WHERE id = ?')->execute([$id]);

        if ($userId) {
            $role = $pdo->prepare('SELECT r.name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? FOR UPDATE');
            $role->execute([$userId]);
            if ($role->fetchColumn() !== 'client') {
                throw new RuntimeException('Linked login is not a client account; deletion cancelled.');
            }
            $other = $pdo->prepare('SELECT COUNT(*) FROM clients WHERE user_id = ?');
            $other->execute([$userId]);
            if ((int)$other->fetchColumn() !== 0) {
                throw new RuntimeException('This login is linked to another client profile; deletion cancelled.');
            }
            // Preserve submitted design history rather than cascading it away.
            $designTable = $pdo->query("SHOW TABLES LIKE 'client_design_templates'")->fetchColumn();
            if ($designTable) {
                $designs = $pdo->prepare('SELECT COUNT(*) FROM client_design_templates WHERE owner_user_id = ?');
                $designs->execute([$userId]);
                if ((int)$designs->fetchColumn() > 0) {
                    throw new RuntimeException('Client has submitted designs. Archive or transfer the designs before deleting the account. No changes were made.');
                }
            }
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
        }
    } elseif ($type === 'personnel') {
        $q = $pdo->prepare('SELECT user_id FROM personnel WHERE id = ? FOR UPDATE');
        $q->execute([$id]);
        $userId = (int)$q->fetchColumn();
        $pdo->prepare('DELETE FROM personnel WHERE id = ?')->execute([$id]);
        if ($userId) {
            $q = $pdo->prepare('SELECT r.name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? FOR UPDATE');
            $q->execute([$userId]);
            if ($q->fetchColumn() !== 'personnel') {
                throw new RuntimeException('Linked account has a different role; deletion cancelled.');
            }
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
        }
    } elseif ($type === 'project') {
        // Keep submitted designs, but detach their link to the removed project.
        if ($pdo->query("SHOW TABLES LIKE 'client_design_project_links'")->fetchColumn()) {
            $pdo->prepare('DELETE FROM client_design_project_links WHERE project_id = ?')->execute([$id]);
        }
        // Do not swallow FK errors: they must roll back the entire transaction.
        foreach (['quotation_items' => 'quotations', 'invoice_items' => 'invoices'] as $child => $parent) {
            if ($pdo->query('SHOW TABLES LIKE ' . $pdo->quote($child))->fetchColumn()) {
                $pdo->prepare("DELETE FROM `$child` WHERE " . ($parent === 'quotations' ? 'quotation_id' : 'invoice_id') . " IN (SELECT id FROM `$parent` WHERE project_id = ?)")->execute([$id]);
            }
        }
        foreach (['material_requests','photos','meetings','cashflows','programmes','issues_escalations','monthly_reports','project_personnel'] as $child) {
            if ($pdo->query('SHOW TABLES LIKE ' . $pdo->quote($child))->fetchColumn()) {
                $pdo->prepare("DELETE FROM `$child` WHERE project_id = ?")->execute([$id]);
            }
        }
        foreach (['quotations','invoices'] as $child) {
            $pdo->prepare("DELETE FROM `$child` WHERE project_id = ?")->execute([$id]);
        }
        $pdo->prepare('DELETE FROM projects WHERE id = ?')->execute([$id]);
    } else {
        if ($type === 'quotation') $pdo->prepare('DELETE FROM quotation_items WHERE quotation_id = ?')->execute([$id]);
        if ($type === 'invoice') $pdo->prepare('DELETE FROM invoice_items WHERE invoice_id = ?')->execute([$id]);
        $pdo->prepare("DELETE FROM `$table` WHERE id = ?")->execute([$id]);
    }

    $pdo->commit();

    $label = ucfirst(str_replace('_', ' ', $type));
    flash_set('success', "{$label} deleted.");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Log technical details server-side; never expose SQL, schema names or paths.
    error_log('RGPMS admin deletion failed [' . $type . ' #' . $id . ']: ' . $e->getMessage());

    $labels = [
        'client' => 'client profile',
        'project' => 'project',
        'personnel' => 'personnel account',
        'quotation' => 'quotation',
        'invoice' => 'invoice',
    ];
    $label = $labels[$type] ?? str_replace('_', ' ', $type);
    $message = 'Unable to delete this ' . $label . '. Please try again or contact the administrator. No changes were made.';

    if ($e instanceof PDOException && $e->getCode() === '23000') {
        $message = 'Unable to delete this ' . $label . ' because related records need attention. Please review or reassign the linked records first. No changes were made.';
    } elseif ($e instanceof RuntimeException) {
        // These are intentionally authored, non-technical application messages.
        $safeMessages = [
            'Record not found. It may already have been deleted.',
            'Linked login is not a client account; deletion cancelled.',
            'This login is linked to another client profile; deletion cancelled.',
            'Client has submitted designs. Archive or transfer the designs before deleting the account. No changes were made.',
            'Linked account has a different role; deletion cancelled.',
        ];
        if (in_array($e->getMessage(), $safeMessages, true)) {
            $message = $e->getMessage();
        }
    }

    flash_set('error', $message);
}

redirect($redirect);