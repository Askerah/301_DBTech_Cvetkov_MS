<?php
require __DIR__ . '/../app/bootstrap.php';
$doctorId = id_param('doctor');
$id = id_param('id',true);
$doctor = get_doctor($doctorId);
$record = $id === null ? null : row('SELECT * FROM work_hours WHERE work_hour_id=? AND doctor_id=?',[$id,$doctorId]);
if ($id !== null && $record === null) { not_found(); }
$form = ['work_date'=>$record['work_date'] ?? date('Y-m-d'),'start_time'=>$record['start_time'] ?? '09:00','end_time'=>$record['end_time'] ?? '17:00'];
$error = '';
if (is_post()) {
    foreach ($form as $k=>$v) { $form[$k]=post_text($k); }
    try {
        check_csrf();
        if (!date_valid($form['work_date']) || !time_valid($form['start_time']) || !time_valid($form['end_time']) || $form['end_time'] <= $form['start_time']) {
            throw new InvalidArgumentException('Укажите корректные дату и время: окончание должно быть позже начала.');
        }
        if ($id === null) {
            execute('INSERT INTO work_hours(doctor_id,work_date,start_time,end_time) VALUES(?,?,?,?)',
                [$doctorId,$form['work_date'],$form['start_time'],$form['end_time']]);
        } else {
            execute('UPDATE work_hours SET work_date=?,start_time=?,end_time=? WHERE work_hour_id=? AND doctor_id=?',
                [$form['work_date'],$form['start_time'],$form['end_time'],$id,$doctorId]);
        }
        redirect('schedule.php?doctor='.$doctorId,'График сохранён.');
    } catch(Throwable $e) { $error=error_message($e); }
}
$title = $id === null ? 'Добавить рабочие часы' : 'Редактировать рабочие часы';
require __DIR__ . '/../app/header.php';
?>
<a class="back" href="schedule.php?doctor=<?= h($doctorId) ?>">← К графику</a>
<section class="pagehead"><h1><?= h($title) ?></h1><p class="subtle"><?= h($doctor['full_name']) ?></p></section>
<section class="panel form-panel">
    <?php if ($error !== ''): ?><div class="error" role="alert"><?= h($error) ?></div><?php endif; ?>
    <form method="post">
        <input type="hidden" name="token" value="<?= h($_SESSION['token']) ?>">
        <div class="form-grid">
            <label class="field full">Дата<input type="date" name="work_date" value="<?= h($form['work_date']) ?>" required></label>
            <label class="field">Начало работы<input type="time" name="start_time" value="<?= h($form['start_time']) ?>" required></label>
            <label class="field">Окончание работы<input type="time" name="end_time" value="<?= h($form['end_time']) ?>" required></label>
        </div>
        <div class="form-actions"><button type="submit">Сохранить</button><a class="button secondary" href="schedule.php?doctor=<?= h($doctorId) ?>">Отмена</a></div>
    </form>
</section>
<?php require __DIR__ . '/../app/footer.php'; ?>
