<?php
require __DIR__ . '/../app/bootstrap.php';
$id = id_param('id', true);
$doctor = $id !== null ? get_doctor($id) : null;
$specializations = rows('SELECT * FROM specializations ORDER BY name');
$services = rows('SELECT s.service_id,s.name,c.name AS category FROM services s JOIN service_categories c USING(category_id) ORDER BY c.name,s.name');
$form = [
    'full_name' => $doctor['full_name'] ?? '',
    'hired_on' => $doctor['hired_on'] ?? date('Y-m-d'),
    'dismissed_on' => $doctor['dismissed_on'] ?? '',
    'salary' => isset($doctor['salary_bps']) ? decimal_value((int)$doctor['salary_bps']) : '30.00'
];
$selectedSpecs = $id === null ? [] : array_map('intval', array_column(rows('SELECT specialization_id FROM doctor_specializations WHERE doctor_id=?', [$id]), 'specialization_id'));
$selectedServices = $id === null ? [] : array_map('intval', array_column(rows('SELECT service_id FROM doctor_services WHERE doctor_id=? AND is_active=1', [$id]), 'service_id'));
$error = '';
if (is_post()) {
    foreach ($form as $k => $v) { $form[$k] = post_text($k); }
    try {
        check_csrf();
        $selectedSpecs = post_ids('specializations');
        $selectedServices = post_ids('services');
        $salary = decimal_to_int($form['salary'], 10000, 'Процент вознаграждения');
        if ($form['full_name'] === '' || strlen($form['full_name']) > 360) {
            throw new InvalidArgumentException('Укажите фамилию, имя и отчество врача.');
        }
        if (!date_valid($form['hired_on']) || ($form['dismissed_on'] !== '' &&
            (!date_valid($form['dismissed_on']) || $form['dismissed_on'] <= $form['hired_on']))) {
            throw new InvalidArgumentException('Проверьте даты трудоустройства.');
        }
        if (!$selectedSpecs || array_diff($selectedSpecs, array_map('intval', array_column($specializations,'specialization_id')))) {
            throw new InvalidArgumentException('Выберите хотя бы одну специализацию.');
        }
        if (array_diff($selectedServices, array_map('intval', array_column($services,'service_id')))) {
            throw new InvalidArgumentException('Выберите услуги из справочника.');
        }
        transaction(function () use ($id,$form,$salary,$selectedSpecs,$selectedServices) {
            $dismissed = $form['dismissed_on'] === '' ? null : $form['dismissed_on'];
            if ($id === null) {
                execute('INSERT INTO employees(full_name,job_title,hired_on,dismissed_on) VALUES(?,?,?,?)',
                    [$form['full_name'],'Врач-стоматолог',$form['hired_on'],$dismissed]);
                $doctorId = (int)db()->lastInsertId();
                execute('INSERT INTO doctors(doctor_id,salary_bps) VALUES(?,?)',[$doctorId,$salary]);
            } else {
                $doctorId = $id;
                execute('UPDATE employees SET full_name=?,hired_on=?,dismissed_on=? WHERE employee_id=?',
                    [$form['full_name'],$form['hired_on'],$dismissed,$doctorId]);
                execute('UPDATE doctors SET salary_bps=? WHERE doctor_id=?',[$salary,$doctorId]);
                execute('DELETE FROM doctor_specializations WHERE doctor_id=?',[$doctorId]);
                execute('UPDATE doctor_services SET is_active=0 WHERE doctor_id=?',[$doctorId]);
            }
            foreach ($selectedSpecs as $spec) {
                execute('INSERT INTO doctor_specializations(doctor_id,specialization_id) VALUES(?,?)',[$doctorId,$spec]);
            }
            foreach ($selectedServices as $service) {
                execute('INSERT INTO doctor_services(doctor_id,service_id,is_active) VALUES(?,?,1)
                    ON CONFLICT(doctor_id,service_id) DO UPDATE SET is_active=1',[$doctorId,$service]);
            }
        });
        redirect($doctor && $doctor['archived_at'] !== null ? 'index.php?archive=1' : 'index.php',
            $id === null ? 'Врач добавлен.' : 'Данные врача сохранены.');
    } catch (Throwable $e) { $error = error_message($e); }
}
$title = $id === null ? 'Добавить врача' : 'Редактировать врача';
require __DIR__ . '/../app/header.php';
?>
<a class="back" href="<?= $doctor && $doctor['archived_at'] !== null ? 'index.php?archive=1' : 'index.php' ?>">← К списку врачей</a>
<section class="pagehead"><h1><?= h($title) ?></h1></section>
<section class="panel form-panel">
    <?php if ($error !== ''): ?><div class="error" role="alert"><?= h($error) ?></div><?php endif; ?>
    <form method="post">
        <input type="hidden" name="token" value="<?= h($_SESSION['token']) ?>">
        <div class="form-grid">
            <label class="field full">Фамилия, имя, отчество<input name="full_name" required maxlength="120" value="<?= h($form['full_name']) ?>" placeholder="Иванов Иван Иванович"></label>
            <label class="field">Дата приёма на работу<input type="date" name="hired_on" required value="<?= h($form['hired_on']) ?>"></label>
            <label class="field">Дата увольнения (необязательно)<input type="date" name="dismissed_on" value="<?= h($form['dismissed_on']) ?>"></label>
            <label class="field">Вознаграждение, %<input type="number" name="salary" min="0" max="100" step="0.01" required value="<?= h($form['salary']) ?>"></label>
            <fieldset class="field full"><legend>Специализации</legend><div class="check-list">
                <?php foreach ($specializations as $s): ?>
                    <label><input type="checkbox" name="specializations[]" value="<?= h($s['specialization_id']) ?>" <?= in_array((int)$s['specialization_id'],$selectedSpecs,true) ? 'checked' : '' ?>><?= h($s['name']) ?></label>
                <?php endforeach; ?>
            </div></fieldset>
            <fieldset class="field full"><legend>Услуги, которые оказывает врач</legend><div class="check-list">
                <?php foreach ($services as $s): ?>
                    <label><input type="checkbox" name="services[]" value="<?= h($s['service_id']) ?>" <?= in_array((int)$s['service_id'],$selectedServices,true) ? 'checked' : '' ?>><?= h($s['name']) ?></label>
                <?php endforeach; ?>
            </div></fieldset>
        </div>
        <div class="form-actions"><button type="submit">Сохранить</button><a class="button secondary" href="<?= $doctor && $doctor['archived_at'] !== null ? 'index.php?archive=1' : 'index.php' ?>">Отмена</a></div>
    </form>
</section>
<?php require __DIR__ . '/../app/footer.php'; ?>
