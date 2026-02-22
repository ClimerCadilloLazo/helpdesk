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
   *  CREAR TICKET DESDE END_USER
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
    $observerId  = (int)($_POST['observer_id'] ?? 0);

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

    if ($observerId > 0 && !$this->ticketModel->isValidObserverForRequester($userId, $observerId)) {
      $this->redirectBack("El observador debe pertenecer al mismo departamento y estar activo.");
      return;
    }

    $attachments = $this->collectValidAttachments($_FILES['attachments'] ?? null);
    if ($attachments === null) {
      return; // collectValidAttachments ya redirige con mensaje
    }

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
      if ($observerId > 0) {
        $this->ticketModel->addWatcher($newId, $observerId, $userId);
      }
      foreach ($attachments as $a) {
        $this->ticketModel->addAttachment(
          $newId,
          (string)$a['name'],
          (string)$a['mime'],
          (int)$a['size'],
          (string)$a['data'],
          $userId
        );
      }
      $this->redirect(BASE_URL . '?route=ticket-view&id=' . $newId . '&msg=' . urlencode('Ticket creado correctamente.'));
      return;
    }

    $this->redirectBack("No se pudo crear el ticket.");
  }

  /**
   * TOMAR TICKET (AGENT)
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
        $statusOk = $this->ticketModel->updateStatus($ticketId, 'open', $agentId);
        if (!$statusOk) {
          $this->pdo->prepare("UPDATE tickets SET status = 'open' WHERE id = ? AND status = 'new'")->execute([$ticketId]);
        }
      }

      $this->redirect(BASE_URL . '?route=agent-tickets&msg=' . urlencode('Ticket tomado y abierto correctamente.'));
      return;
    }

    $this->redirectBack("No se pudo tomar el ticket.");
  }

  /**
   * ASIGNAR / REASIGNAR (ADMIN)
   * POST: ticket_id, agent_id
   */
  public function assign(): void
  {
    requireRole(['admin', 'agent']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      http_response_code(405);
      echo "Método no permitido";
      return;
    }

    $ticketId = (int)($_POST['ticket_id'] ?? 0);
    $agentId = (int)($_POST['agent_id'] ?? 0);
    $actorId = (int)($_SESSION['user']['id'] ?? 0);
    $actorRole = (string)($_SESSION['user']['role'] ?? '');

    if ($actorRole === 'admin') {
      if (!hasPermission('admin.tickets')) {
        $this->redirectBack("Sin permiso para asignar tickets.");
        return;
      }
    } else {
      if (!hasPermission('agent.tickets')) {
        $this->redirectBack("Sin permiso para reasignar tickets.");
        return;
      }
    }

    if ($ticketId <= 0 || $agentId < 0 || $actorId <= 0) {
      $this->redirectBack("Datos inválidos para asignación.");
      return;
    }

    $ticket = $this->ticketModel->getById($ticketId);
    if (!$ticket) {
      $this->redirectBack("El ticket no existe.");
      return;
    }

    if ($agentId === 0 && $actorRole === 'admin') {
      $ok = $this->ticketModel->unassign($ticketId, $actorId);
      $this->redirectBack($ok ? "Ticket desasignado correctamente." : "No se pudo desasignar el ticket.");
      return;
    }
    if ($agentId === 0 && $actorRole !== 'admin') {
      $this->redirectBack("Solo un administrador puede desasignar tickets.");
      return;
    }

    $isValidAgent = false;
    foreach ($this->ticketModel->getAgents() as $a) {
      if ((int)($a['id'] ?? 0) === $agentId) {
        $isValidAgent = true;
        break;
      }
    }
    if (!$isValidAgent) {
      $this->redirectBack("El agente seleccionado no es válido o está inactivo.");
      return;
    }

    $ok = $this->ticketModel->assignTo($ticketId, $agentId, $actorId);
    if ($ok && (string)($ticket['status'] ?? 'new') === 'new') {
      $this->ticketModel->updateStatus($ticketId, 'open', $actorId);
    }

    $this->redirectBack($ok ? "Ticket asignado correctamente." : "No se pudo asignar el ticket.");
  }

  /**
   *  CAMBIAR ESTADO (admin/agent)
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

    $role = (string)($_SESSION['user']['role'] ?? '');
    if ($role === 'admin' && !hasPermission('admin.tickets')) {
      $this->redirectBack("Sin permiso para gestionar tickets.");
      return;
    }
    if ($role === 'agent' && !hasPermission('agent.tickets')) {
      $this->redirectBack("Sin permiso para gestionar tickets.");
      return;
    }

    $allowed = ($role === 'agent')
      ? ['new', 'open', 'in_progress', 'on_hold', 'resolved']
      : ['new', 'open', 'in_progress', 'on_hold', 'resolved', 'closed'];

    if (!in_array($status, $allowed, true)) {
      $this->redirectBack("Estado no permitido para tu rol.");
      return;
    }

    $ok = $this->ticketModel->updateStatus($ticketId, $status, $actorId);
    $this->redirectBack($ok ? "Estado actualizado." : "No se pudo actualizar el estado.");
  }

  /**
   * RESPONDER (admin/agent/end_user)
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

    $ticket = $this->ticketModel->getById($ticketId);
    if (!$ticket) {
      $this->redirectBack("El ticket no existe.");
      return;
    }

    if ((string)($ticket['status'] ?? '') === 'closed') {
      $this->redirectBack("El ticket está cerrado y no admite nuevas respuestas.");
      return;
    }

    $ok = $this->ticketModel->addReply($ticketId, $userId, $message);
    $this->redirectBack($ok ? "Respuesta enviada." : "No se pudo enviar la respuesta.");
  }

  /**
   * DECISIÓN DE RESOLUCIÓN (END_USER)
   * POST: ticket_id, decision(accept|reject)
   */
  public function resolveDecision(): void
  {
    requireRole(['end_user']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      http_response_code(405);
      echo "Método no permitido";
      return;
    }

    $ticketId = (int)($_POST['ticket_id'] ?? 0);
    $decision = (string)($_POST['decision'] ?? '');
    $userId = (int)($_SESSION['user']['id'] ?? 0);

    if ($ticketId <= 0 || !in_array($decision, ['accept', 'reject'], true) || $userId <= 0) {
      $this->redirectBack("Datos inválidos.");
      return;
    }

    $ticket = $this->ticketModel->getById($ticketId);
    if (!$ticket) {
      $this->redirectBack("El ticket no existe.");
      return;
    }

    if ((int)($ticket['requester_id'] ?? 0) !== $userId) {
      $this->redirectBack("No autorizado para este ticket.");
      return;
    }

    if ((string)($ticket['status'] ?? '') !== 'resolved') {
      $this->redirectBack("Este ticket no está en estado resuelto.");
      return;
    }

    if ($decision === 'accept') {
      $ok = $this->ticketModel->updateStatus($ticketId, 'closed', $userId);
      $this->redirectBack($ok ? "Solución aceptada. Ticket cerrado." : "No se pudo cerrar el ticket.");
      return;
    }

    $reason = trim((string)($_POST['reject_reason'] ?? ''));
    if ($reason === '') {
      $this->redirectBack("Debes ingresar un motivo para rechazar la solución.");
      return;
    }

    $ok = $this->ticketModel->updateStatus($ticketId, 'open', $userId);
    if ($ok) {
      $msg = "Rechazo de solución por usuario final:\n" . $reason;
      $this->ticketModel->addReply($ticketId, $userId, $msg);
    }

    $this->redirectBack($ok ? "Solución rechazada. Ticket reabierto." : "No se pudo reabrir el ticket.");
  }

  /**
   *  COMPATIBILIDAD: Algunas vistas llaman TicketController::reply()
   * Si tu view tickets/view.php usa reply(), esto evita el fatal error.
   */
  public function reply(): void
  {
    $this->addReply();
  }

  public function downloadAttachment(): void
  {
    requireLogin();
    requireAnyPermission(['ticket.view', 'admin.tickets', 'agent.tickets', 'end_user.tickets']);

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
      http_response_code(400);
      echo "Adjunto inválido";
      return;
    }

    $attachment = $this->ticketModel->getAttachmentById($id);
    if (!$attachment) {
      http_response_code(404);
      echo "Adjunto no encontrado";
      return;
    }

    $ticketId = (int)($attachment['ticket_id'] ?? 0);
    $ticket = $this->ticketModel->getById($ticketId);
    if (!$ticket) {
      http_response_code(404);
      echo "Ticket no encontrado";
      return;
    }

    $fileName = (string)($attachment['file_name'] ?? 'adjunto.bin');
    $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $fileName) ?: 'adjunto.bin';
    $mime = (string)($attachment['mime_type'] ?? 'application/octet-stream');
    $data = (string)($attachment['file_data'] ?? '');
    $size = (int)($attachment['file_size'] ?? strlen($data));

    if ($data === '' && !empty($attachment['file_path'])) {
      $relative = ltrim((string)$attachment['file_path'], '/\\');
      $fullPath = dirname(__DIR__, 2) . '/public/' . str_replace('\\', '/', $relative);
      if (!is_file($fullPath)) {
        http_response_code(404);
        echo "Archivo no disponible";
        return;
      }
      $diskData = file_get_contents($fullPath);
      if ($diskData === false) {
        http_response_code(500);
        echo "No se pudo leer el archivo";
        return;
      }
      $data = $diskData;
      $size = strlen($data);
    }

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . $size);
    header('Content-Disposition: attachment; filename="' . $safeName . '"');
    echo $data;
    exit;
  }

  public function uploadAttachment(): void
  {
    requireRole(['end_user']);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      http_response_code(405);
      echo "Método no permitido";
      return;
    }

    $ticketId = (int)($_POST['ticket_id'] ?? 0);
    $userId = (int)($_SESSION['user']['id'] ?? 0);
    if ($ticketId <= 0 || $userId <= 0) {
      $this->redirectBack("Ticket inválido.");
      return;
    }

    $ticket = $this->ticketModel->getById($ticketId);
    if (!$ticket) {
      $this->redirectBack("El ticket no existe.");
      return;
    }

    $isOwner = ((int)($ticket['requester_id'] ?? 0) === $userId);
    if (!$isOwner) {
      $watchers = $this->ticketModel->getWatchers($ticketId);
      $isWatcher = false;
      foreach ($watchers as $w) {
        if ((int)($w['user_id'] ?? 0) === $userId) {
          $isWatcher = true;
          break;
        }
      }
      if (!$isWatcher) {
        $this->redirectBack("No autorizado para adjuntar en este ticket.");
        return;
      }
    }

    $status = (string)($ticket['status'] ?? '');
    if (in_array($status, ['resolved', 'closed'], true)) {
      $this->redirectBack("No se pueden adjuntar archivos cuando el ticket está resuelto o cerrado.");
      return;
    }

    $attachments = $this->collectValidAttachments($_FILES['attachments'] ?? null);
    if ($attachments === null) return;
    if (!$attachments) {
      $this->redirectBack("Selecciona al menos un archivo.");
      return;
    }

    $saved = 0;
    foreach ($attachments as $a) {
      $ok = $this->ticketModel->addAttachment(
        $ticketId,
        (string)$a['name'],
        (string)$a['mime'],
        (int)$a['size'],
        (string)$a['data'],
        $userId
      );
      if ($ok) $saved++;
    }

    if ($saved > 0) {
      $this->ticketModel->logActivity($ticketId, $userId, 'Adjunto(s) agregado(s)', null, null);
      $this->redirectBack("Adjunto(s) cargado(s): {$saved}.");
      return;
    }

    $this->redirectBack("No se pudieron guardar los adjuntos.");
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

  private function collectValidAttachments(mixed $rawFiles): ?array
  {
    if (!is_array($rawFiles) || !isset($rawFiles['name']) || !is_array($rawFiles['name'])) {
      return [];
    }

    $names = $rawFiles['name'] ?? [];
    $types = $rawFiles['type'] ?? [];
    $tmpNames = $rawFiles['tmp_name'] ?? [];
    $errors = $rawFiles['error'] ?? [];
    $sizes = $rawFiles['size'] ?? [];

    $allowedMime = ['application/pdf', 'image/jpeg', 'image/png'];
    $maxSize = 10 * 1024 * 1024; // 10MB
    $out = [];

    foreach ($names as $i => $name) {
      $name = trim((string)$name);
      $err = (int)($errors[$i] ?? UPLOAD_ERR_NO_FILE);
      if ($err === UPLOAD_ERR_NO_FILE || $name === '') continue;

      if ($err !== UPLOAD_ERR_OK) {
        $this->redirectBack("Uno de los adjuntos no se pudo cargar.");
        return null;
      }

      $tmp = (string)($tmpNames[$i] ?? '');
      $size = (int)($sizes[$i] ?? 0);
      if ($tmp === '' || !is_uploaded_file($tmp)) {
        $this->redirectBack("Adjunto inválido.");
        return null;
      }
      if ($size <= 0 || $size > $maxSize) {
        $this->redirectBack("Cada adjunto debe pesar máximo 10MB.");
        return null;
      }

      $mime = mime_content_type($tmp) ?: (string)($types[$i] ?? '');
      if (!in_array($mime, $allowedMime, true)) {
        $this->redirectBack("Solo se permiten adjuntos PDF, JPG o PNG.");
        return null;
      }

      $data = file_get_contents($tmp);
      if ($data === false || $data === '') {
        $this->redirectBack("No se pudo leer un adjunto.");
        return null;
      }

      $out[] = [
        'name' => $name,
        'mime' => $mime,
        'size' => $size,
        'data' => $data,
      ];
    }

    return $out;
  }
}
