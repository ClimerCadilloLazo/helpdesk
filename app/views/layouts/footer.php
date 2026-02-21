<?php
$BASE_PATH = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
?>

<?php if (!defined('LAYOUT_LOGIN')): ?>
</div> <!-- /.app-wrapper -->
<?php endif; ?>

<script type="module" src="<?= $BASE_PATH ?>/dist/js/adminlte.min.js"></script>
</body>
</html>





