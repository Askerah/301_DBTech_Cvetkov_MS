<?php
require __DIR__ . '/../app/bootstrap.php';
$doctorId=id_param('doctor');
$id=id_param('id',true);
$bookingId=id_param('booking',true);
$doctor=get_doctor($doctorId);
if ($id !== null && $bookingId !== null) { not_found(); }
$record=$id === null ? null : row('SELECT p.*,a.patient_id,a.service_id,a.starts_at,a.ends_at
    FROM performed_procedures p JOIN appointments a USING(appointment_id)
    WHERE p.appointment_id=? AND a.doctor_id=?',[$id,$doctorId]);
$booking=$bookingId === null ? null : row("SELECT a.*,s.price_kopecks FROM appointments a JOIN services s USING(service_id)
    WHERE a.appointment_id=? AND a.doctor_id=? AND a.status='booked'",[$bookingId,$doctorId]);
if (($id !== null && $record === null) || ($bookingId !== null && $booking === null)) { not_found(); }
if ($doctor['archived_at'] !== null && $id === null) { not_found(); }
$patients=rows('SELECT patient_id,full_name FROM patients ORDER BY full_name');
$currentService=(int)($record['service_id'] ?? $booking['service_id'] ?? 0);
$services=rows('SELECT s.service_id,s.name,s.duration_min,s.price_kopecks,ds.is_active FROM services s
    JOIN doctor_services ds USING(service_id) WHERE ds.doctor_id=? AND (ds.is_active=1 OR s.service_id=?) ORDER BY s.name',
    [$doctorId,$currentService]);
$form=[
    'patient_id'=>(string)($record['patient_id'] ?? $booking['patient_id'] ?? ''),
    'service_id'=>(string)($record['service_id'] ?? $booking['service_id'] ?? ''),
    'performed_at'=>str_replace(' ','T',substr($record['performed_at'] ?? $booking['ends_at'] ?? date('Y-m-d H:i:s'),0,16)),
    'price'=>isset($record['price_kopecks']) ? decimal_value((int)$record['price_kopecks']) :
        (isset($booking['price_kopecks']) ? decimal_value((int)$booking['price_kopecks']) : '')
];
$error='';
if (is_post()) {
    foreach ($form as $k=>$v) { $form[$k]=post_text($k); }
    try {
        check_csrf();
        $patientId=$booking !== null ? (int)$booking['patient_id'] : post_id('patient_id');
        $serviceId=$booking !== null ? (int)$booking['service_id'] : post_id('service_id');
        // При завершении предварительной записи пациент и услуга не меняются.
        $form['patient_id']=(string)$patientId;
        $form['service_id']=(string)$serviceId;
        $price=decimal_to_int($form['price'],1000000000,'Стоимость');
        if (!datetime_valid($form['performed_at'])) {
            throw new InvalidArgumentException('Укажите правильные дату и время оказания услуги.');
        }
        $performed=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$form['performed_at']);
        $performedAt=$performed->format('Y-m-d H:i:s');
        if (!row('SELECT patient_id FROM patients WHERE patient_id=?',[$patientId])) {
            throw new InvalidArgumentException('Выберите пациента из списка.');
        }
        $service=row('SELECT s.duration_min,ds.is_active FROM services s JOIN doctor_services ds USING(service_id)
            WHERE ds.doctor_id=? AND s.service_id=?',[$doctorId,$serviceId]);
        if (!$service || (!(int)$service['is_active'] && $serviceId !== $currentService)) {
            throw new InvalidArgumentException('Выберите услугу, которую оказывает этот врач.');
        }
        transaction(function () use ($id,$bookingId,$doctorId,$record,$booking,$patientId,$serviceId,$price,$performedAt,$performed,$service) {
            $freshDoctor=get_doctor($doctorId);
            if ($id === null && $freshDoctor['archived_at'] !== null) {
                throw new InvalidArgumentException('Врач находится в архиве.');
            }
            $salary=(int)$freshDoctor['salary_bps'];
            if ($bookingId !== null) {
                // Используется существующая запись, а не новый приём.
                $a=row("SELECT * FROM appointments WHERE appointment_id=? AND doctor_id=? AND status='booked'",[$bookingId,$doctorId]);
                if ($a === null) { throw new InvalidArgumentException('Эта запись уже завершена или отменена.'); }
                $appointmentId=$bookingId;
            } elseif ($id !== null) {
                $old=row('SELECT p.*,a.patient_id,a.service_id,a.starts_at,a.ends_at
                    FROM performed_procedures p JOIN appointments a USING(appointment_id)
                    WHERE p.appointment_id=? AND a.doctor_id=?',[$id,$doctorId]);
                if ($old === null) { throw new InvalidArgumentException('Запись уже удалена.'); }
                $salary=(int)$old['salary_bps']; // Не пересчитываем историческое вознаграждение.
                $appointmentId=$id;
                if ($serviceId===(int)$old['service_id'] && $performedAt===$old['performed_at']) {
                    $startsAt=$old['starts_at']; $endsAt=$old['ends_at'];
                } else {
                    $startsAt=$performed->modify('-'.(int)$service['duration_min'].' minutes')->format('Y-m-d H:i:s');
                    $endsAt=$performedAt;
                }
                execute('DELETE FROM performed_procedures WHERE appointment_id=?',[$id]);
                execute("UPDATE appointments SET patient_id=?,service_id=?,starts_at=?,ends_at=?,status='booked' WHERE appointment_id=? AND doctor_id=?",
                    [$patientId,$serviceId,$startsAt,$endsAt,$id,$doctorId]);
            } else {
                $startsAt=$performed->modify('-'.(int)$service['duration_min'].' minutes')->format('Y-m-d H:i:s');
                execute('INSERT INTO appointments(patient_id,doctor_id,service_id,starts_at,ends_at) VALUES(?,?,?,?,?)',
                    [$patientId,$doctorId,$serviceId,$startsAt,$performedAt]);
                $appointmentId=(int)db()->lastInsertId();
            }
            execute('INSERT INTO performed_procedures(appointment_id,performed_at,price_kopecks,salary_bps) VALUES(?,?,?,?)',
                [$appointmentId,$performedAt,$price,$salary]);
        });
        redirect('procedures.php?doctor='.$doctorId, $id === null ? 'Оказанная услуга добавлена.' : 'Оказанная услуга изменена.');
    } catch(Throwable $e) { $error=error_message($e); }
}
$title = $id !== null ? 'Редактировать оказанную услугу' : ($bookingId !== null ? 'Завершить предварительную запись' : 'Добавить оказанную услугу');
require __DIR__ . '/../app/header.php';
?>
<a class="back" href="procedures.php?doctor=<?= h($doctorId) ?>">← К оказанным услугам</a>
<section class="pagehead"><h1><?= h($title) ?></h1><p class="subtle"><?= h($doctor['full_name']) ?></p></section>
<section class="panel form-panel">
    <?php if ($error !== ''): ?><div class="error" role="alert"><?= h($error) ?></div><?php endif; ?>
    <form method="post">
        <input type="hidden" name="token" value="<?= h($_SESSION['token']) ?>">
        <div class="form-grid">
            <label class="field full">Пациент
                <select name="patient_id" required <?= $booking !== null ? 'disabled' : '' ?>>
                    <option value="">Выберите пациента</option>
                    <?php foreach($patients as $p): ?>
                        <option value="<?= h($p['patient_id']) ?>" <?= $form['patient_id']===(string)$p['patient_id'] ? 'selected' : '' ?>><?= h($p['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field full">Услуга
                <select name="service_id" id="service" required <?= $booking !== null ? 'disabled' : '' ?>>
                    <option value="">Выберите услугу</option>
                    <?php foreach($services as $s): ?>
                        <option value="<?= h($s['service_id']) ?>" data-price="<?= h(decimal_value((int)$s['price_kopecks'])) ?>" <?= $form['service_id']===(string)$s['service_id'] ? 'selected' : '' ?>><?= h($s['name']) ?> · <?= h(rub((int)$s['price_kopecks'])) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (!$services): ?><span class="muted">Сначала добавьте врачу услуги в форме редактирования.</span><?php endif; ?>
            </label>
            <label class="field">Дата и время завершения<input type="datetime-local" required name="performed_at" value="<?= h($form['performed_at']) ?>"></label>
            <label class="field">Фактическая стоимость, ₽<input type="number" id="price" required min="0" max="10000000" step="0.01" name="price" value="<?= h($form['price']) ?>"></label>
        </div>
        <div class="form-actions"><button type="submit">Сохранить</button><a class="button secondary" href="procedures.php?doctor=<?= h($doctorId) ?>">Отмена</a></div>
    </form>
</section>
<script>
document.getElementById('service').addEventListener('change', function () {
    const option = this.options[this.selectedIndex];
    document.getElementById('price').value = option.dataset.price || '';
});
</script>
<?php require __DIR__ . '/../app/footer.php'; ?>
