<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$BASE_PATH = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/'); // /helpdesk/public
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($title ?? 'Mesa de Ayuda TI') ?></title>

  <!-- AdminLTE 4 CSS -->
  <link rel="stylesheet" href="<?= $BASE_PATH ?>/dist/css/adminlte.min.css">

  <!-- Bootstrap Icons -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

  <!-- CSS custom (Figma look & feel) -->
  <link rel="stylesheet" href="<?= $BASE_PATH ?>/dist/css/helpdesk.css">
</head>

<body class="<?= defined('LAYOUT_LOGIN') ? '' : 'layout-fixed sidebar-expand-lg' ?>">

<?php if (!defined('LAYOUT_LOGIN')): ?>
<div class="app-wrapper">
<?php endif; ?>


