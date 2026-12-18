<?php
require __DIR__ . '/../app/bootstrap.php';
$id = id_param('doctor');
$doctor = get_doctor($id);
$schedule = rows('SELECT * FROM work_hours WHERE doctor_id=? ORDER BY work_date,start_time',[$id]);
$title = 'График работы';
require __DIR__ . '/../app/header.php';
?>
<a class="back" href="<?= $doctor['archived_at'] !== null ? 'index.php?archive=1' : 'index.php' ?>">← К списку врачей</a>
<section class="pagehead"><h1>График работы</h1><p class="subtle"><?= h($doctor['full_name']) ?> · <?= h(doctor_state($doctor)) ?></p></section>
<section class="panel table-panel">
    <div class="table-scroll">
        <table><thead><tr><th>Дата</th><th>Начало</th><th>Окончание</th><th>Действия</th></tr></thead>
            <tbody>
                <?php foreach ($schedule as $w): ?>
                    <tr><td><?= h(date('d.m.Y',strtotime($w['work_date']))) ?></td><td><?= h($w['start_time']) ?></td><td><?= h($w['end_time']) ?></td>
                        <td><div class="actions"><a class="button secondary small" href="schedule_form.php?doctor=<?= h($id) ?>&amp;id=<?= h($w['work_hour_id']) ?>">Редактировать</a><a class="button danger small" href="schedule_delete.php?doctor=<?= h($id) ?>&amp;id=<?= h($w['work_hour_id']) ?>">Удалить</a></div></td></tr>
                <?php endforeach; ?>
                <?php if (!$schedule): ?><tr><td colspan="4" class="empty">Рабочие часы ещё не добавлены.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="table-footer"><span class="muted">Всего записей: <?= count($schedule) ?></span><?php if ($doctor['archived_at'] === null): ?><a class="button" href="schedule_form.php?doctor=<?= h($id) ?>">+ Добавить</a><?php endif; ?></div>
</section>
<?php require __DIR__ . '/../app/footer.php'; ?>
