<?php
declare(strict_types=1);

if (!defined('BASE_URL')) {
  // Fallback por si alguien incluye auth.php fuera del router
  define('BASE_URL', '/helpdesk/public/index.php');
}

function isLoggedIn(): bool {
  return isset($_SESSION['user']);
}

function requireLogin(): void {
  if (!isLoggedIn()) {
    header('Location: ' . BASE_URL . '?route=login');
    exit;
  }
}

function requireRole(array $roles): void {
  requireLogin();
  $role = $_SESSION['user']['role'] ?? '';
  if (!in_array($role, $roles, true)) {
    http_response_code(403);
    exit('403 - No autorizado');
  }
}

function hasPermission(string $permission): bool {
  if (!isLoggedIn()) return false;
  $user = $_SESSION['user'] ?? [];

  // Compatibilidad: si no tiene perfil configurable asignado, conserva acceso por rol del sistema.
  $roleId = (int)($user['role_id'] ?? 0);
  if ($roleId <= 0) return true;

  $permissions = $user['permissions'] ?? [];
  if (!is_array($permissions)) $permissions = [];
  if (empty($permissions)) {
    $permissions = getDefaultPermissionsByRole((string)($user['role'] ?? 'end_user'));
  }
  if (in_array('*', $permissions, true)) return true;
  if (in_array($permission, $permissions, true)) return true;

  foreach ($permissions as $p) {
    $perm = (string)$p;
    if (str_ends_with($perm, '.*')) {
      $prefix = substr($perm, 0, -2);
      if ($prefix !== '' && str_starts_with($permission, $prefix . '.')) {
        return true;
      }
    }
  }
  return false;
}

function getDefaultPermissionsByRole(string $role): array {
  $role = trim(strtolower($role));
  if ($role === 'admin') {
    return [
      'admin.dashboard',
      'admin.tickets',
      'admin.users',
      'admin.departments',
      'admin.categories',
      'admin.sla',
      'admin.roles',
      'ticket.view',
      'ticket.reply',
    ];
  }
  if ($role === 'agent') {
    return [
      'agent.dashboard',
      'agent.tickets',
      'agent.queue',
      'ticket.view',
      'ticket.reply',
    ];
  }
  return [
    'end_user.dashboard',
    'end_user.tickets',
    'end_user.create_ticket',
    'ticket.view',
    'ticket.reply',
  ];
}

function hasAnyPermission(array $permissions): bool {
  foreach ($permissions as $p) {
    if (hasPermission((string)$p)) return true;
  }
  return false;
}

function requirePermission(string $permission): void {
  requireLogin();
  if (!hasPermission($permission)) {
    http_response_code(403);
    exit('403 - Sin permiso para esta acción');
  }
}

function requireAnyPermission(array $permissions): void {
  requireLogin();
  foreach ($permissions as $permission) {
    if (hasPermission((string)$permission)) {
      return;
    }
  }
  http_response_code(403);
  exit('403 - Sin permiso para esta acción');
}

function redirectByRole(string $role): void {
  $route = 'login';

  if ($role === 'admin') {
    if (hasPermission('admin.tickets')) $route = 'admin-tickets';
    if (hasPermission('admin.dashboard')) $route = 'admin-dashboard';
    elseif (hasPermission('admin.users')) $route = 'admin-users';
    elseif (hasPermission('admin.departments')) $route = 'admin-departments';
    elseif (hasPermission('admin.categories')) $route = 'admin-categories';
    elseif (hasPermission('admin.sla')) $route = 'admin-sla';
    elseif (hasPermission('admin.roles')) $route = 'admin-roles';
  } elseif ($role === 'agent') {
    if (hasPermission('agent.dashboard')) $route = 'agent-dashboard';
    elseif (hasPermission('agent.tickets')) $route = 'agent-tickets';
    elseif (hasPermission('agent.queue')) $route = 'agent-queue';
  } else {
    if (hasPermission('end_user.dashboard')) $route = 'user-dashboard';
    elseif (hasPermission('end_user.tickets')) $route = 'user-tickets';
    elseif (hasPermission('end_user.create_ticket')) $route = 'user-ticket-new';
  }

  if ($route === 'login') {
    http_response_code(403);
    exit('403 - Sin rutas habilitadas para este perfil');
  }
  header('Location: ' . BASE_URL . '?route=' . $route);
  exit;
}
