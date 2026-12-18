<?php
require __DIR__ . '/../app/bootstrap.php';
$doctorId=id_param('doctor');
$id=id_param('id');
$doctor=get_doctor($doctorId);
$record=row('SELECT * FROM work_hours WHERE work_hour_id=? AND doctor_id=?',[$id,$doctorId]);
if ($record === null) { not_found(); }
$error='';
if (is_post()) {
    try {
        check_csrf();
        execute('DELETE FROM work_hours WHERE work_hour_id=? AND doctor_id=?',[$id,$doctorId]);
        redirect('schedule.php?doctor='.$doctorId,'Рабочие часы удалены.');
    } catch(Throwable $e) { $error=error_message($e); }
}
$title='Удалить рабочие часы';
require __DIR__ . '/../app/header.php';
?>
<a class="back" href="schedule.php?doctor=<?= h($doctorId) ?>">← К графику</a>
<section class="panel form-panel">
    <h1><?= h($title) ?></h1>
    <?php if ($error !== ''): ?><div class="error" role="alert"><?= h($error) ?></div><?php endif; ?>
    <p><?= h($doctor['full_name']) ?></p>
    <p>Удалить запись за <strong><?= h($record['work_date']) ?></strong>, <?= h($record['start_time']) ?>–<?= h($record['end_time']) ?>?</p>
    <form method="post"><input type="hidden" name="token" value="<?= h($_SESSION['token']) ?>"><div class="form-actions"><button class="danger-solid" type="submit">Удалить</button><a class="button secondary" href="schedule.php?doctor=<?= h($doctorId) ?>">Отмена</a></div></form>
</section>
<?php require __DIR__ . '/../app/footer.php'; ?>
