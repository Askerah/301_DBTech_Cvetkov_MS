<?php
require __DIR__ . '/../app/bootstrap.php';
$id = id_param('id');
$doctor = get_doctor($id);
$restore = isset($_GET['restore']) && $_GET['restore'] === '1';
$hasHistory = (int)row('SELECT COUNT(*) AS n FROM appointments WHERE doctor_id=?',[$id])['n'] > 0;
$error = '';
if (is_post()) {
    try {
        check_csrf();
        $message = transaction(function () use ($id,$restore) {
            if ($restore) {
                execute('UPDATE doctors SET archived_at=NULL WHERE doctor_id=?',[$id]);
                return 'Врач восстановлен в списке.';
            }
            $hasHistory = (int)row('SELECT COUNT(*) AS n FROM appointments WHERE doctor_id=?',[$id])['n'] > 0;
            if ($hasHistory) {
                execute("UPDATE appointments SET status='cancelled' WHERE doctor_id=? AND status='booked'",[$id]);
                execute("UPDATE doctors SET archived_at=datetime('now','localtime') WHERE doctor_id=?",[$id]);
                return 'Врач перемещён в архив. История сохранена, незавершённые записи отменены.';
            }
            execute('DELETE FROM work_hours WHERE doctor_id=?',[$id]);
            execute('DELETE FROM doctor_specializations WHERE doctor_id=?',[$id]);
            execute('DELETE FROM doctor_services WHERE doctor_id=?',[$id]);
            execute('DELETE FROM doctors WHERE doctor_id=?',[$id]);
            execute('DELETE FROM employees WHERE employee_id=?',[$id]);
            return 'Врач удалён.';
        });
        redirect('index.php',$message);
    } catch (Throwable $e) { $error = error_message($e); }
}
$title = $restore ? 'Восстановить врача' : 'Удалить врача';
require __DIR__ . '/../app/header.php';
?>
<a class="back" href="<?= $restore ? 'index.php?archive=1' : 'index.php' ?>">← К списку врачей</a>
<section class="panel form-panel">
    <h1><?= h($title) ?></h1>
    <?php if ($error !== ''): ?><div class="error" role="alert"><?= h($error) ?></div><?php endif; ?>
    <p>Врач: <strong><?= h($doctor['full_name']) ?></strong></p>
    <?php if ($restore): ?>
        <p>Вернуть врача в основной список? Отменённые записи автоматически не восстанавливаются.</p>
    <?php elseif ($hasHistory): ?>
        <p>Врач будет удалён из основного списка и перемещён в архив. История оказанных услуг сохранится, незавершённые записи будут отменены.</p>
    <?php else: ?>
        <p>Удалить врача и связанные с ним рабочие часы? Это действие необратимо.</p>
    <?php endif; ?>
    <form method="post">
        <input type="hidden" name="token" value="<?= h($_SESSION['token']) ?>">
        <div class="form-actions"><button class="<?= $restore ? '' : 'danger-solid' ?>" type="submit"><?= $restore ? 'Восстановить' : 'Удалить' ?></button><a class="button secondary" href="<?= $restore ? 'index.php?archive=1' : 'index.php' ?>">Отмена</a></div>
    </form>
</section>
<?php require __DIR__ . '/../app/footer.php'; ?>
