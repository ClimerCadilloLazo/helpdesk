<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../models/Department.php';

class AdminDepartmentController
{
  private PDO $pdo;
  private Department $model;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
    $this->model = new Department($pdo);
  }

  public function index(): void
  {
    requireRole(['admin']);

    $filters = [
      'q' => $_GET['q'] ?? '',
      'is_active' => $_GET['is_active'] ?? '',
    ];

    $departments = $this->model->getAll($filters);
    $title = "Departamentos";
    require __DIR__ . '/../views/admin/departments.php';
  }

  public function createForm(): void
  {
    requireRole(['admin']);
    $title = "Nuevo Departamento";
    require __DIR__ . '/../views/admin/department_new.php';
  }

  public function create(): void
  {
    requireRole(['admin']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      header('Location: ' . BASE_URL . '?route=admin-departments');
      exit;
    }

    $ok = $this->model->create($_POST);

    $msg = $ok ? 'Departamento creado.' : 'No se pudo crear (verifica nombre / duplicado).';
    header('Location: ' . BASE_URL . '?route=admin-departments&msg=' . urlencode($msg));
    exit;
  }

  public function editForm(): void
  {
    requireRole(['admin']);

    $id = (int)($_GET['id'] ?? 0);
    $dep = $this->model->getById($id);

    if (!$dep) {
      header('Location: ' . BASE_URL . '?route=admin-departments&msg=' . urlencode('Departamento no encontrado.'));
      exit;
    }

    $title = "Editar Departamento";
    require __DIR__ . '/../views/admin/department_edit.php';
  }

  public function update(): void
  {
    requireRole(['admin']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      header('Location: ' . BASE_URL . '?route=admin-departments');
      exit;
    }

    $id = (int)($_POST['id'] ?? 0);
    $ok = $this->model->update($id, $_POST);

    $msg = $ok ? 'Departamento actualizado.' : 'No se pudo actualizar.';
    header('Location: ' . BASE_URL . '?route=admin-departments&msg=' . urlencode($msg));
    exit;
  }

  public function toggle(): void
  {
    requireRole(['admin']);

    $id = (int)($_GET['id'] ?? 0);
    $ok = $this->model->toggle($id);

    $msg = $ok ? 'Estado actualizado.' : 'No se pudo cambiar el estado.';
    header('Location: ' . BASE_URL . '?route=admin-departments&msg=' . urlencode($msg));
    exit;
  }

  public function delete(): void
  {
    requireRole(['admin']);

    $id = (int)($_GET['id'] ?? 0);
    $ok = $this->model->delete($id);

    $msg = $ok ? 'Departamento eliminado.' : 'No se pudo eliminar.';
    header('Location: ' . BASE_URL . '?route=admin-departments&msg=' . urlencode($msg));
    exit;
  }
}
