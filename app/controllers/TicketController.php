<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../models/Ticket.php';

class TicketController
{
  private PDO $pdo;
  private Ticket $ticketModel;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
    $this->ticketModel = new Ticket($pdo);
  }

  /* =========================================================
   * ✅ CREAR TICKET DESDE END_USER
   * POST: type, title, description, urgency, priority, category_id(opc)
   * ========================================================= */
  public function createFromUser(): void
  {
    requireRole(['end_user']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      http_response_code(405);
      echo "Método no permitido";
      return;
    }

    $userId = (int)($_SESSION['user']['id'] ?? 0);
    if ($userId <= 0) {
      $this->redirect(BASE_URL . '?route=login');
      return;
    }

    $type        = (string)($_POST['type'] ?? 'incident'); // incident|request
    $title       = trim((string)($_POST['title'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $urgency     = (string)($_POST['urgency'] ?? 'low');
    $priority    = (string)($_POST['priority'] ?? $urgency);
    $categoryId  = (int)($_POST['category_id'] ?? 0);

    // Validación mínima
    if ($title === '' || $description === '') {
      $this->redirectBack("Completa el título y la descripción.");
      return;
    }

    // Normalizar valores
    if (!in_array($type, ['incident', 'request'], true)) $type = 'incident';

    $allowedPri = ['low','medium','high','critical'];
    if (!in_array($urgency, $allowedPri, true)) $urgency = 'low';
    if (!in_array($priority, $allowedPri, true)) $priority = $urgency;

    $newId = $this->ticketModel->createAndReturnId([
      'type' => $type,
      'requester_id' => $userId,
      'title' => $title,
      'description' => $description,
      'urgency' => $urgency,
      'priority' => $priority,
      'status' => 'new',
      'category_id' => $categoryId > 0 ? $categoryId : null,
    ]);

    if ($newId > 0) {
      $this->redirect(BASE_URL . '?route=ticket-view&id=' . $newId . '&msg=' . urlencode('Ticket creado correctamente.'));
      return;
    }

    $this->redirectBack("No se pudo crear el ticket.");
  }

  /**
   * ✅ TOMAR TICKET (AGENT)
   * POST: ticket_id (o id)
   */
  public function take(): void
  {
    requireRole(['agent']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      http_response_code(405);
      echo "Método no permitido";
      return;
    }

    $ticketId = (int)($_POST['ticket_id'] ?? $_POST['id'] ?? 0);
    if ($ticketId <= 0) {
      $this->redirectBack("Ticket inválido.");
      return;
    }

    $agentId = (int)($_SESSION['user']['id'] ?? 0);
    if ($agentId <= 0) {
      $this->redirect(BASE_URL . '?route=login');
      return;
    }

    $t = $this->ticketModel->getById($ticketId);
    if (!$t) {
      $this->redirectBack("El ticket no existe.");
      return;
    }

    if (!empty($t['assigned_to'])) {
      $this->redirectBack("Este ticket ya fue asignado.");
      return;
    }

    $ok = $this->ticketModel->assignTo($ticketId, $agentId, $agentId);

    if ($ok) {
      $currentStatus = (string)($t['status'] ?? 'new');
      if ($currentStatus === 'new') {
        $this->ticketModel->updateStatus($ticketId, 'open', $agentId);
      }

      $this->redirect(BASE_URL . '?route=agent-tickets&msg=' . urlencode('Ticket tomado correctamente.'));
      return;
    }

    $this->redirectBack("No se pudo tomar el ticket.");
  }

  /**
   * ✅ CAMBIAR ESTADO (admin/agent)
   * POST: ticket_id, status
   */
  public function updateStatus(): void
  {
    requireLogin();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      http_response_code(405);
      echo "Método no permitido";
      return;
    }

    $ticketId = (int)($_POST['ticket_id'] ?? 0);
    $status   = (string)($_POST['status'] ?? '');

    if ($ticketId <= 0 || $status === '') {
      $this->redirectBack("Datos inválidos.");
      return;
    }

    $actorId = (int)($_SESSION['user']['id'] ?? 0);
    if ($actorId <= 0) {
      $this->redirect(BASE_URL . '?route=login');
      return;
    }

    requireRole(['admin','agent']);

    $ok = $this->ticketModel->updateStatus($ticketId, $status, $actorId);
    $this->redirectBack($ok ? "Estado actualizado." : "No se pudo actualizar el estado.");
  }

  /**
   * ✅ RESPONDER (admin/agent/end_user)
   * POST: ticket_id, message
   */
  public function addReply(): void
  {
    requireLogin();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      http_response_code(405);
      echo "Método no permitido";
      return;
    }

    $ticketId = (int)($_POST['ticket_id'] ?? 0);
    $message  = trim((string)($_POST['message'] ?? ''));

    if ($ticketId <= 0 || $message === '') {
      $this->redirectBack("Mensaje vacío o ticket inválido.");
      return;
    }

    $userId = (int)($_SESSION['user']['id'] ?? 0);
    if ($userId <= 0) {
      $this->redirect(BASE_URL . '?route=login');
      return;
    }

    $ok = $this->ticketModel->addReply($ticketId, $userId, $message);
    $this->redirectBack($ok ? "Respuesta enviada." : "No se pudo enviar la respuesta.");
  }

  /**
   * ✅ COMPATIBILIDAD: Algunas vistas llaman TicketController::reply()
   * Si tu view tickets/view.php usa reply(), esto evita el fatal error.
   */
  public function reply(): void
  {
    $this->addReply();
  }

  /* =========================
   * Helpers redirect
   * ========================= */
  private function redirect(string $url): void
  {
    header('Location: ' . $url);
    exit;
  }

  private function redirectBack(string $msg = ''): void
  {
    $ref = $_SERVER['HTTP_REFERER'] ?? '';

    // fallback inteligente según rol
    if ($ref === '') {
      $role = (string)($_SESSION['user']['role'] ?? '');
      $ref = match ($role) {
        'admin' => BASE_URL . '?route=admin-dashboard',
        'agent' => BASE_URL . '?route=agent-queue',
        'end_user' => BASE_URL . '?route=user-ticket-new',
        default => BASE_URL . '?route=login',
      };
    }

    if ($msg !== '') {
      $sep = (str_contains($ref, '?')) ? '&' : '?';
      $ref .= $sep . 'msg=' . urlencode($msg);
    }

    $this->redirect($ref);
  }
}