<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../models/Category.php';

class AdminCategoryController
{
  private PDO $pdo;
  private Category $model;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
    $this->model = new Category($pdo);
  }

  public function index(): void
  {
    requireRole(['admin']);

    $filters = [
      'q' => $_GET['q'] ?? '',
      'is_active' => $_GET['is_active'] ?? '',
    ];

    $categories = $this->model->getAll($filters);
    $title = "Categorías";
    require __DIR__ . '/../views/admin/categories.php';
  }

  public function createForm(): void
  {
    requireRole(['admin']);
    $title = "Nueva Categoría";
    require __DIR__ . '/../views/admin/category_new.php';
  }

  public function create(): void
  {
    requireRole(['admin']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      header('Location: ' . BASE_URL . '?route=admin-categories');
      exit;
    }

    $ok = $this->model->create($_POST);
    $msg = $ok ? 'Categoría creada.' : 'No se pudo crear (verifica nombre / duplicado).';
    header('Location: ' . BASE_URL . '?route=admin-categories&msg=' . urlencode($msg));
    exit;
  }

  public function editForm(): void
  {
    requireRole(['admin']);

    $id = (int)($_GET['id'] ?? 0);
    $cat = $this->model->getById($id);

    if (!$cat) {
      header('Location: ' . BASE_URL . '?route=admin-categories&msg=' . urlencode('Categoría no encontrada.'));
      exit;
    }

    $title = "Editar Categoría";
    require __DIR__ . '/../views/admin/category_edit.php';
  }

  public function update(): void
  {
    requireRole(['admin']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      header('Location: ' . BASE_URL . '?route=admin-categories');
      exit;
    }

    $id = (int)($_POST['id'] ?? 0);
    $ok = $this->model->update($id, $_POST);

    $msg = $ok ? 'Categoría actualizada.' : 'No se pudo actualizar.';
    header('Location: ' . BASE_URL . '?route=admin-categories&msg=' . urlencode($msg));
    exit;
  }

  public function toggle(): void
  {
    requireRole(['admin']);

    $id = (int)($_GET['id'] ?? 0);
    $ok = $this->model->toggle($id);

    $msg = $ok ? 'Estado actualizado.' : 'No se pudo cambiar el estado.';
    header('Location: ' . BASE_URL . '?route=admin-categories&msg=' . urlencode($msg));
    exit;
  }

  public function delete(): void
  {
    requireRole(['admin']);

    $id = (int)($_GET['id'] ?? 0);
    $ok = $this->model->delete($id);

    $msg = $ok ? 'Categoría eliminada.' : 'No se pudo eliminar.';
    header('Location: ' . BASE_URL . '?route=admin-categories&msg=' . urlencode($msg));
    exit;
  }
}
