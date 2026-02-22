<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../models/Role.php';

class AdminRoleController
{
  private PDO $pdo;
  private Role $model;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
    $this->model = new Role($pdo);
  }

  public function index(): void
  {
    requireRole(['admin']);

    $filters = [
      'q' => $_GET['q'] ?? '',
      'is_active' => $_GET['is_active'] ?? '',
    ];

    $roles = $this->model->getAll($filters);
    $catalog = $this->model->getPermissionsCatalog();
    foreach ($roles as &$r) {
      $parsed = $this->model->parsePermissions((string)($r['permissions_json'] ?? ''));
      $r['permissions_count'] = count($parsed);
    }
    unset($r);
    $title = "Roles";
    require __DIR__ . '/../views/admin/roles.php';
  }

  public function createForm(): void
  {
    requireRole(['admin']);
    $catalog = $this->model->getPermissionsCatalog();
    $selectedPermissions = [];
    $title = "Nuevo Rol";
    require __DIR__ . '/../views/admin/role_new.php';
  }

  public function create(): void
  {
    requireRole(['admin']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      header('Location: ' . BASE_URL . '?route=admin-roles');
      exit;
    }

    $ok = $this->model->create($_POST);
    $msg = $ok ? 'Rol creado.' : 'No se pudo crear (verifica nombre / duplicado).';
    header('Location: ' . BASE_URL . '?route=admin-roles&msg=' . urlencode($msg));
    exit;
  }

  public function editForm(): void
  {
    requireRole(['admin']);

    $id = (int)($_GET['id'] ?? 0);
    $role = $this->model->getById($id);
    if (!$role) {
      header('Location: ' . BASE_URL . '?route=admin-roles&msg=' . urlencode('Rol no encontrado.'));
      exit;
    }

    $catalog = $this->model->getPermissionsCatalog();
    $selectedPermissions = $this->model->parsePermissions((string)($role['permissions_json'] ?? ''));
    $title = "Editar Rol";
    require __DIR__ . '/../views/admin/role_edit.php';
  }

  public function update(): void
  {
    requireRole(['admin']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      header('Location: ' . BASE_URL . '?route=admin-roles');
      exit;
    }

    $id = (int)($_POST['id'] ?? 0);
    $ok = $this->model->update($id, $_POST);
    $msg = $ok ? 'Rol actualizado.' : 'No se pudo actualizar.';
    header('Location: ' . BASE_URL . '?route=admin-roles&msg=' . urlencode($msg));
    exit;
  }

  public function toggle(): void
  {
    requireRole(['admin']);

    $id = (int)($_GET['id'] ?? 0);
    $ok = $this->model->toggle($id);
    $msg = $ok ? 'Estado actualizado.' : 'No se pudo cambiar el estado.';
    header('Location: ' . BASE_URL . '?route=admin-roles&msg=' . urlencode($msg));
    exit;
  }

  public function delete(): void
  {
    requireRole(['admin']);

    $id = (int)($_GET['id'] ?? 0);
    $ok = $this->model->delete($id);
    $msg = $ok ? 'Rol eliminado.' : 'No se pudo eliminar.';
    header('Location: ' . BASE_URL . '?route=admin-roles&msg=' . urlencode($msg));
    exit;
  }

  public function matrix(): void
  {
    requireRole(['admin']);
    $roles = $this->model->getAll(['is_active' => '1']);
    $catalog = $this->model->getPermissionsCatalog();
    $rolePermissions = [];
    foreach ($roles as $r) {
      $rolePermissions[(int)$r['id']] = $this->model->parsePermissions((string)($r['permissions_json'] ?? ''));
    }
    $title = "Matriz de Permisos";
    require __DIR__ . '/../views/admin/roles_matrix.php';
  }

  public function saveMatrix(): void
  {
    requireRole(['admin']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      header('Location: ' . BASE_URL . '?route=admin-roles-matrix');
      exit;
    }

    $matrix = $_POST['matrix'] ?? [];
    if (!is_array($matrix)) $matrix = [];

    $roles = $this->model->getAll(['is_active' => '1']);
    foreach ($roles as $r) {
      $id = (int)$r['id'];
      $perms = $matrix[$id] ?? [];
      if (!is_array($perms)) $perms = [];
      $this->model->updatePermissions($id, $perms);
    }

    header('Location: ' . BASE_URL . '?route=admin-roles-matrix&msg=' . urlencode('Matriz de permisos actualizada.'));
    exit;
  }
}
