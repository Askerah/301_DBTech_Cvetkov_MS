<?php
require __DIR__ . '/../app/bootstrap.php';
$archive = isset($_GET['archive']) && $_GET['archive'] === '1';
$doctors = rows("SELECT d.doctor_id, d.salary_bps, d.archived_at, e.full_name, e.hired_on, e.dismissed_on,
    COALESCE((SELECT group_concat(name, ', ') FROM (
        SELECT s.name FROM doctor_specializations ds JOIN specializations s USING (specialization_id)
        WHERE ds.doctor_id=d.doctor_id ORDER BY s.name
    )), '') AS specializations
    FROM doctors d JOIN employees e ON e.employee_id=d.doctor_id
    WHERE (d.archived_at IS NOT NULL)=? ORDER BY e.full_name", [$archive ? 1 : 0]);
// Русские фамилии сортируются без зависимости от локали SQLite.
usort($doctors, fn($a,$b) => strcmp(sort_name($a['full_name']), sort_name($b['full_name']))
    ?: ($a['doctor_id'] <=> $b['doctor_id']));
$title = $archive ? 'Архив врачей' : 'Врачи клиники';
require __DIR__ . '/../app/header.php';
?>
<section class="pagehead">
    <h1><?= h($title) ?></h1>
    <p class="subtle"><?= $archive ? 'Удалённые из основного списка врачи с сохранённой историей.' : 'Список врачей и их специализаций в алфавитном порядке.' ?></p>
</section>
<section class="panel table-panel">
    <div class="table-scroll">
        <table>
            <thead><tr><th>Фамилия, имя, отчество</th><th>Специализация</th><th>Состояние</th><th>Действия</th></tr></thead>
            <tbody>
            <?php foreach ($doctors as $doctor): ?>
                <tr>
                    <td><span class="name"><?= h($doctor['full_name']) ?></span><span class="secondary">Вознаграждение: <?= h(decimal_value((int)$doctor['salary_bps'])) ?>%</span></td>
                    <td><?= h($doctor['specializations'] ?: 'Не указана') ?></td>
                    <td><span class="badge <?= doctor_state($doctor) === 'Работает' ? '' : 'inactive' ?>"><?= h(doctor_state($doctor)) ?></span></td>
                    <td>
                        <div class="actions">
                            <a class="button secondary small" href="doctor_form.php?id=<?= h($doctor['doctor_id']) ?>">Редактировать</a>
                            <?php if (!$archive): ?>
                                <a class="button danger small" href="doctor_delete.php?id=<?= h($doctor['doctor_id']) ?>">Удалить</a>
                            <?php else: ?>
                                <a class="button secondary small" href="doctor_delete.php?id=<?= h($doctor['doctor_id']) ?>&amp;restore=1">Восстановить</a>
                            <?php endif; ?>
                            <a class="button secondary small" href="schedule.php?doctor=<?= h($doctor['doctor_id']) ?>">График</a>
                            <a class="button secondary small" href="procedures.php?doctor=<?= h($doctor['doctor_id']) ?>">Оказанные услуги</a>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$doctors): ?><tr><td class="empty" colspan="4">Список пуст.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="table-footer">
        <span class="muted">Всего врачей: <?= count($doctors) ?></span>
        <?php if (!$archive): ?><a class="button" href="doctor_form.php">+ Добавить</a>
        <?php else: ?><a class="button secondary" href="index.php">К списку врачей</a><?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/../app/footer.php'; ?>
