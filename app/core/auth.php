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

function redirectByRole(string $role): void {
  if ($role === 'admin') {
    header('Location: ' . BASE_URL . '?route=admin-dashboard');
  } elseif ($role === 'agent') {
    header('Location: ' . BASE_URL . '?route=agent-dashboard');
  } else {
    header('Location: ' . BASE_URL . '?route=user-dashboard');
  }
  exit;
}
