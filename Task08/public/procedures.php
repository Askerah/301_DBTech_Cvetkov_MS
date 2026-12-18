<?php
require __DIR__ . '/../app/bootstrap.php';
$id=id_param('doctor');
$doctor=get_doctor($id);
$procedures=rows('SELECT p.*,a.patient_id,a.service_id,pt.full_name AS patient,s.name AS service
    FROM performed_procedures p JOIN appointments a USING(appointment_id)
    JOIN patients pt USING(patient_id) JOIN services s USING(service_id)
    WHERE a.doctor_id=? ORDER BY p.performed_at DESC,p.appointment_id DESC',[$id]);
$pending=$doctor['archived_at'] !== null ? [] : rows("SELECT a.appointment_id,a.starts_at,a.ends_at,pt.full_name AS patient,s.name AS service
    FROM appointments a JOIN patients pt USING(patient_id) JOIN services s USING(service_id)
    WHERE a.doctor_id=? AND a.status='booked' ORDER BY a.starts_at",[$id]);
$total=array_sum(array_column($procedures,'price_kopecks'));
$title='Оказанные услуги';
require __DIR__ . '/../app/header.php';
?>
<a class="back" href="<?= $doctor['archived_at'] !== null ? 'index.php?archive=1' : 'index.php' ?>">← К списку врачей</a>
<section class="pagehead"><h1>Оказанные услуги</h1><p class="subtle"><?= h($doctor['full_name']) ?> · <?= h(doctor_state($doctor)) ?></p></section>
<div class="summary"><span class="muted">Общая стоимость услуг</span><strong><?= h(rub((int)$total)) ?></strong></div>
<section class="panel table-panel">
    <div class="table-scroll"><table>
        <thead><tr><th>Дата и время</th><th>Услуга</th><th>Пациент</th><th>Стоимость</th><th>Действия</th></tr></thead>
        <tbody>
        <?php foreach($procedures as $p): ?>
            <tr>
                <td><?= h(date('d.m.Y H:i',strtotime($p['performed_at']))) ?></td>
                <td><span class="name"><?= h($p['service']) ?></span></td>
                <td><?= h($p['patient']) ?></td>
                <td><?= h(rub((int)$p['price_kopecks'])) ?></td>
                <td><div class="actions"><a class="button secondary small" href="procedure_form.php?doctor=<?= h($id) ?>&amp;id=<?= h($p['appointment_id']) ?>">Редактировать</a><a class="button danger small" href="procedure_delete.php?doctor=<?= h($id) ?>&amp;id=<?= h($p['appointment_id']) ?>">Удалить</a></div></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$procedures): ?><tr><td class="empty" colspan="5">Оказанных услуг пока нет.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <div class="table-footer"><span class="muted">Всего услуг: <?= count($procedures) ?></span><?php if ($doctor['archived_at'] === null): ?><a class="button" href="procedure_form.php?doctor=<?= h($id) ?>">+ Добавить</a><?php endif; ?></div>
</section>
<?php if ($pending): ?>
    <section class="panel">
        <h2>Предварительные записи</h2>
        <div class="table-scroll"><table><thead><tr><th>Начало</th><th>Услуга</th><th>Пациент</th><th></th></tr></thead><tbody>
            <?php foreach ($pending as $p): ?>
            <tr><td><?= h(date('d.m.Y H:i',strtotime($p['starts_at']))) ?></td><td><?= h($p['service']) ?></td><td><?= h($p['patient']) ?></td><td><a class="button secondary small" href="procedure_form.php?doctor=<?= h($id) ?>&amp;booking=<?= h($p['appointment_id']) ?>">Отметить выполненной</a></td></tr>
            <?php endforeach; ?>
        </tbody></table></div>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../app/footer.php'; ?>
