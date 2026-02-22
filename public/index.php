<?php
declare(strict_types=1);

$appEnv = strtolower((string)(getenv('APP_ENV') ?: 'production'));
$isDev = in_array($appEnv, ['dev', 'development', 'local'], true);

ini_set('display_errors', $isDev ? '1' : '0');
ini_set('display_startup_errors', $isDev ? '1' : '0');
error_reporting(E_ALL);

session_start();
date_default_timezone_set('America/Lima');

/**
 * Ajusta BASE_URL según tu proyecto
 * Si tu acceso es:
 * http://localhost/helpdesk/public/index.php
 * entonces esto está OK:
 */
define('BASE_URL', '/helpdesk/public/index.php');

require_once __DIR__ . '/../app/core/auth.php';

$route = $_GET['route'] ?? 'login';
$routeNorm = strtolower(trim((string)$route));

// URL canónica de login: usar solo .../index.php (sin ?route=login)
if (
  ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' &&
  isset($_GET['route']) &&
  $routeNorm === 'login'
) {
  header('Location: ' . BASE_URL, true, 302);
  exit;
}

switch ($route) {
    
  /* =========================
   * ADMIN - DEPARTMENTS
   * ========================= */
  case 'admin-departments':
    requireRole(['admin']);
    requirePermission('admin.departments');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminDepartmentController.php';
    (new AdminDepartmentController($pdo))->index();
    break;

  case 'admin-department-new':
    requireRole(['admin']);
    requirePermission('admin.departments');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminDepartmentController.php';
    (new AdminDepartmentController($pdo))->createForm();
    break;

  case 'admin-department-create':
    requireRole(['admin']);
    requirePermission('admin.departments');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminDepartmentController.php';
    (new AdminDepartmentController($pdo))->create();
    break;

  case 'admin-department-edit':
    requireRole(['admin']);
    requirePermission('admin.departments');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminDepartmentController.php';
    (new AdminDepartmentController($pdo))->editForm();
    break;

  case 'admin-department-update':
    requireRole(['admin']);
    requirePermission('admin.departments');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminDepartmentController.php';
    (new AdminDepartmentController($pdo))->update();
    break;

  case 'admin-department-toggle':
    requireRole(['admin']);
    requirePermission('admin.departments');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminDepartmentController.php';
    (new AdminDepartmentController($pdo))->toggle();
    break;

  case 'admin-department-delete':
    requireRole(['admin']);
    requirePermission('admin.departments');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminDepartmentController.php';
    (new AdminDepartmentController($pdo))->delete();
    break;

  /* =========================
   * ADMIN - ROLES CONFIGURABLES
   * ========================= */
  case 'admin-roles':
    requireRole(['admin']);
    requirePermission('admin.roles');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminRoleController.php';
    (new AdminRoleController($pdo))->index();
    break;

  case 'admin-role-new':
    requireRole(['admin']);
    requirePermission('admin.roles');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminRoleController.php';
    (new AdminRoleController($pdo))->createForm();
    break;

  case 'admin-role-create':
    requireRole(['admin']);
    requirePermission('admin.roles');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminRoleController.php';
    (new AdminRoleController($pdo))->create();
    break;

  case 'admin-role-edit':
    requireRole(['admin']);
    requirePermission('admin.roles');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminRoleController.php';
    (new AdminRoleController($pdo))->editForm();
    break;

  case 'admin-role-update':
    requireRole(['admin']);
    requirePermission('admin.roles');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminRoleController.php';
    (new AdminRoleController($pdo))->update();
    break;

  case 'admin-role-toggle':
    requireRole(['admin']);
    requirePermission('admin.roles');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminRoleController.php';
    (new AdminRoleController($pdo))->toggle();
    break;

  case 'admin-role-delete':
    requireRole(['admin']);
    requirePermission('admin.roles');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminRoleController.php';
    (new AdminRoleController($pdo))->delete();
    break;

  case 'admin-roles-matrix':
    requireRole(['admin']);
    requirePermission('admin.roles');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminRoleController.php';
    (new AdminRoleController($pdo))->matrix();
    break;

  case 'admin-roles-matrix-save':
    requireRole(['admin']);
    requirePermission('admin.roles');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminRoleController.php';
    (new AdminRoleController($pdo))->saveMatrix();
    break;
  
    /* =========================
   * ADMIN - CATEGORIES
   * ========================= */
  
  case 'admin-categories':
    requireRole(['admin']);
    requirePermission('admin.categories');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminCategoryController.php';
    (new AdminCategoryController($pdo))->index();
    break;

  case 'admin-category-new':
    requireRole(['admin']);
    requirePermission('admin.categories');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminCategoryController.php';
    (new AdminCategoryController($pdo))->createForm();
    break;

  case 'admin-category-create':
    requireRole(['admin']);
    requirePermission('admin.categories');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminCategoryController.php';
    (new AdminCategoryController($pdo))->create();
    break;

  case 'admin-category-edit':
    requireRole(['admin']);
    requirePermission('admin.categories');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminCategoryController.php';
    (new AdminCategoryController($pdo))->editForm();
    break;

  case 'admin-category-update':
    requireRole(['admin']);
    requirePermission('admin.categories');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminCategoryController.php';
    (new AdminCategoryController($pdo))->update();
    break;

  case 'admin-category-toggle':
    requireRole(['admin']);
    requirePermission('admin.categories');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminCategoryController.php';
    (new AdminCategoryController($pdo))->toggle();
    break;

  case 'admin-category-delete':
    requireRole(['admin']);
    requirePermission('admin.categories');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminCategoryController.php';
    (new AdminCategoryController($pdo))->delete();
    break;


  /* =========================
   * AUTH
   * ========================= */
  case 'login':
    require __DIR__ . '/../app/views/auth/login.php';
    break;

  case 'logout':
    session_destroy();
    header('Location: ' . BASE_URL . '?route=login');
    exit;

  /* =========================
   * TICKETS (acciones y vistas)
   * ========================= */

  // Ver ticket (vista)
  case 'ticket-view':
    requireLogin();
    requireAnyPermission(['ticket.view', 'admin.tickets', 'agent.tickets', 'end_user.tickets']);
    require __DIR__ . '/../app/views/tickets/view.php';
    break;

  // Cambiar estado (acción)
  case 'ticket-status':
    requireLogin();
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/TicketController.php';
    (new TicketController($pdo))->updateStatus();
    break;

  // Responder ticket (acción)
  case 'ticket-reply':
    requireLogin();
    requireAnyPermission(['ticket.reply', 'admin.tickets', 'agent.tickets', 'end_user.tickets']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/TicketController.php';
    (new TicketController($pdo))->addReply();
    break;

  // Descargar adjunto
  case 'ticket-attachment-download':
    requireLogin();
    requireAnyPermission(['ticket.view', 'admin.tickets', 'agent.tickets', 'end_user.tickets']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/TicketController.php';
    (new TicketController($pdo))->downloadAttachment();
    break;

  // Subir adjunto a ticket existente (usuario final)
  case 'ticket-attachment-upload':
    requireRole(['end_user']);
    requireAnyPermission(['ticket.reply', 'end_user.tickets']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/TicketController.php';
    (new TicketController($pdo))->uploadAttachment();
    break;

  // Mi perfil (agente / usuario final)
  case 'my-profile':
    requireRole(['admin', 'agent', 'end_user']);
    require __DIR__ . '/../app/views/profile/edit.php';
    break;

  // Decisión de resolución por usuario final (aceptar/rechazar)
  case 'ticket-resolve-decision':
    requireRole(['end_user']);
    requirePermission('end_user.tickets');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/TicketController.php';
    (new TicketController($pdo))->resolveDecision();
    break;

  // TOMAR TICKET (acción) - AGENT
  case 'ticket-take':
    requireRole(['agent']);
    requirePermission('agent.queue');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/TicketController.php';
    (new TicketController($pdo))->take();
    break;

  // Asignar/Reasignar ticket (acción) - ADMIN
  case 'ticket-assign':
    requireRole(['admin', 'agent']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/TicketController.php';
    (new TicketController($pdo))->assign();
    break;

  /* =========================
   * ADMIN
   * ========================= */
  case 'admin-dashboard':
    requireRole(['admin']);
    requirePermission('admin.dashboard');
    require __DIR__ . '/../app/views/admin/dashboard.php';
    break;

  case 'admin-tickets':
    requireRole(['admin']);
    requirePermission('admin.tickets');
    require __DIR__ . '/../app/views/admin/tickets.php';
    break;

  //USERS (por ahora sin controller)
  case 'admin-users':
    requireRole(['admin']);
    requirePermission('admin.users');
    require __DIR__ . '/../app/views/admin/users.php';
    break;

  case 'admin-user-new':
    requireRole(['admin']);
    requirePermission('admin.users');
    require __DIR__ . '/../app/views/admin/user_new.php';
    break;

  case 'admin-user-edit':
    requireRole(['admin']);
    requirePermission('admin.users');
    require __DIR__ . '/../app/views/admin/user_edit.php';
    break;

  case 'admin-user-delete':
    requireRole(['admin']);
    requirePermission('admin.users');
    require __DIR__ . '/../app/views/admin/user_delete.php';
    break;

  /* =========================
   * AGENT
   * ========================= */
  case 'agent-dashboard':
    requireRole(['agent']);
    requirePermission('agent.dashboard');
    require __DIR__ . '/../app/views/agent/dashboard.php';
    break;

  case 'agent-tickets':
    requireRole(['agent']);
    requirePermission('agent.tickets');
    require __DIR__ . '/../app/views/agent/tickets.php';
    break;

  case 'agent-queue':
    requireRole(['agent']);
    requirePermission('agent.queue');
    require __DIR__ . '/../app/views/agent/queue.php';
    break;

  /* =========================
   * END USER
   * ========================= */
  case 'user-dashboard':
    requireRole(['end_user']);
    requirePermission('end_user.dashboard');
    require __DIR__ . '/../app/views/user/dashboard.php';
    break;

  case 'user-tickets':
    requireRole(['end_user']);
    requirePermission('end_user.tickets');
    require __DIR__ . '/../app/views/user/tickets.php';
    break;

  case 'user-ticket-new':
    requireRole(['end_user']);
    requirePermission('end_user.create_ticket');
    require __DIR__ . '/../app/views/user/ticket_new.php';
    break;

  case 'user-ticket-create':
    requireRole(['end_user']);
    requirePermission('end_user.create_ticket');
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/TicketController.php';
    (new TicketController($pdo))->createFromUser();
    break;

  /* =========================
   * SLA
   * ========================= */
case 'admin-sla':
  requireRole(['admin']);
  requirePermission('admin.sla');
  require_once __DIR__ . '/../app/config/db.php';
  require_once __DIR__ . '/../app/controllers/AdminSlaController.php';
  (new AdminSlaController($pdo))->index();
  break;

case 'admin-sla-save':
  requireRole(['admin']);
  requirePermission('admin.sla');
  require_once __DIR__ . '/../app/config/db.php';
  require_once __DIR__ . '/../app/controllers/AdminSlaController.php';
  (new AdminSlaController($pdo))->save();
  break;


  /* =========================
   * 404
   * ========================= */
  default:
    http_response_code(404);
    echo "404 - Ruta no encontrada";
    break;
}
