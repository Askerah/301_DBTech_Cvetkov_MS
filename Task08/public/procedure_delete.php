<?php
require __DIR__ . '/../app/bootstrap.php';
$doctorId=id_param('doctor');
$id=id_param('id');
$doctor=get_doctor($doctorId);
$record=row('SELECT p.*,s.name AS service,pt.full_name AS patient
    FROM performed_procedures p JOIN appointments a USING(appointment_id)
    JOIN services s USING(service_id) JOIN patients pt USING(patient_id)
    WHERE p.appointment_id=? AND a.doctor_id=?',[$id,$doctorId]);
if ($record === null) { not_found(); }
$error='';
if (is_post()) {
    try {
        check_csrf();
        execute('DELETE FROM performed_procedures WHERE appointment_id=? AND appointment_id IN (SELECT appointment_id FROM appointments WHERE doctor_id=?)',[$id,$doctorId]);
        redirect('procedures.php?doctor='.$doctorId,'Оказанная услуга удалена, запись на приём отмечена отменённой.');
    } catch(Throwable $e) { $error=error_message($e); }
}
$title='Удалить оказанную услугу';
require __DIR__ . '/../app/header.php';
?>
<a class="back" href="procedures.php?doctor=<?= h($doctorId) ?>">← К оказанным услугам</a>
<section class="panel form-panel">
    <h1><?= h($title) ?></h1>
    <?php if ($error !== ''): ?><div class="error" role="alert"><?= h($error) ?></div><?php endif; ?>
    <p>Удалить запись о выполнении услуги <strong><?= h($record['service']) ?></strong>?</p>
    <p>Пациент: <?= h($record['patient']) ?>, дата: <?= h($record['performed_at']) ?>, стоимость: <?= h(rub((int)$record['price_kopecks'])) ?>.</p>
    <p class="muted">Факт оказания услуги будет удалён из отчётов. Запись на приём останется в базе со статусом «отменена».</p>
    <form method="post"><input type="hidden" name="token" value="<?= h($_SESSION['token']) ?>"><div class="form-actions"><button class="danger-solid" type="submit">Удалить</button><a class="button secondary" href="procedures.php?doctor=<?= h($doctorId) ?>">Отмена</a></div></form>
</section>
<?php require __DIR__ . '/../app/footer.php'; ?>
