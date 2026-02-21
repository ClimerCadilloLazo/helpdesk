<?php
declare(strict_types=1);

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

session_start();

/**
 * ✅ Ajusta BASE_URL según tu proyecto
 * Si tu acceso es:
 * http://localhost/helpdesk/public/index.php
 * entonces esto está OK:
 */
define('BASE_URL', '/helpdesk/public/index.php');

require_once __DIR__ . '/../app/core/auth.php';

$route = $_GET['route'] ?? 'login';

switch ($route) {
    
  /* =========================
   * ADMIN - DEPARTMENTS
   * ========================= */
  case 'admin-departments':
    requireRole(['admin']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminDepartmentController.php';
    (new AdminDepartmentController($pdo))->index();
    break;

  case 'admin-department-new':
    requireRole(['admin']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminDepartmentController.php';
    (new AdminDepartmentController($pdo))->createForm();
    break;

  case 'admin-department-create':
    requireRole(['admin']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminDepartmentController.php';
    (new AdminDepartmentController($pdo))->create();
    break;

  case 'admin-department-edit':
    requireRole(['admin']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminDepartmentController.php';
    (new AdminDepartmentController($pdo))->editForm();
    break;

  case 'admin-department-update':
    requireRole(['admin']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminDepartmentController.php';
    (new AdminDepartmentController($pdo))->update();
    break;

  case 'admin-department-toggle':
    requireRole(['admin']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminDepartmentController.php';
    (new AdminDepartmentController($pdo))->toggle();
    break;

  case 'admin-department-delete':
    requireRole(['admin']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminDepartmentController.php';
    (new AdminDepartmentController($pdo))->delete();
    break;
  
    /* =========================
   * ADMIN - CATEGORIES
   * ========================= */
  case 'admin-categories':
    requireRole(['admin']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminCategoryController.php';
    (new AdminCategoryController($pdo))->index();
    break;

  case 'admin-category-new':
    requireRole(['admin']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminCategoryController.php';
    (new AdminCategoryController($pdo))->createForm();
    break;

  case 'admin-category-create':
    requireRole(['admin']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminCategoryController.php';
    (new AdminCategoryController($pdo))->create();
    break;

  case 'admin-category-edit':
    requireRole(['admin']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminCategoryController.php';
    (new AdminCategoryController($pdo))->editForm();
    break;

  case 'admin-category-update':
    requireRole(['admin']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminCategoryController.php';
    (new AdminCategoryController($pdo))->update();
    break;

  case 'admin-category-toggle':
    requireRole(['admin']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/AdminCategoryController.php';
    (new AdminCategoryController($pdo))->toggle();
    break;

  case 'admin-category-delete':
    requireRole(['admin']);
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
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/TicketController.php';
    (new TicketController($pdo))->addReply();
    break;

  // ✅ TOMAR TICKET (acción) - AGENT
  case 'ticket-take':
    requireRole(['agent']);
    require_once __DIR__ . '/../app/config/db.php';
    require_once __DIR__ . '/../app/controllers/TicketController.php';
    (new TicketController($pdo))->take();
    break;

  /* =========================
   * ADMIN
   * ========================= */
  case 'admin-dashboard':
    requireRole(['admin']);
    require __DIR__ . '/../app/views/admin/dashboard.php';
    break;

  case 'admin-tickets':
    requireRole(['admin']);
    require __DIR__ . '/../app/views/admin/tickets.php';
    break;

  // ✅ USERS (por ahora sin controller)
  case 'admin-users':
    requireRole(['admin']);
    require __DIR__ . '/../app/views/admin/users.php';
    break;

  case 'admin-user-new':
    requireRole(['admin']);
    require __DIR__ . '/../app/views/admin/user_new.php';
    break;

  case 'admin-user-edit':
    requireRole(['admin']);
    require __DIR__ . '/../app/views/admin/user_edit.php';
    break;

  case 'admin-user-delete':
    requireRole(['admin']);
    require __DIR__ . '/../app/views/admin/user_delete.php';
    break;

  /* =========================
   * AGENT
   * ========================= */
  case 'agent-dashboard':
    requireRole(['agent']);
    require __DIR__ . '/../app/views/agent/dashboard.php';
    break;

  case 'agent-tickets':
    requireRole(['agent']);
    require __DIR__ . '/../app/views/agent/tickets.php';
    break;

  case 'agent-queue':
    requireRole(['agent']);
    require __DIR__ . '/../app/views/agent/queue.php';
    break;

  /* =========================
   * END USER
   * ========================= */
  case 'user-dashboard':
    requireRole(['end_user']);
    require __DIR__ . '/../app/views/user/dashboard.php';
    break;

  case 'user-tickets':
    requireRole(['end_user']);
    require __DIR__ . '/../app/views/user/tickets.php';
    break;

  case 'user-ticket-new':
    requireRole(['end_user']);
    require __DIR__ . '/../app/views/user/ticket_new.php';
    break;

  /* =========================
   * SLA
   * ========================= */
case 'admin-sla':
  requireRole(['admin']);
  require_once __DIR__ . '/../app/config/db.php';
  require_once __DIR__ . '/../app/controllers/AdminSlaController.php';
  (new AdminSlaController($pdo))->index();
  break;

case 'admin-sla-save':
  requireRole(['admin']);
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