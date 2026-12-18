<?php
declare(strict_types=1);

session_start();
if (!isset($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(32));
}

function h(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $path = __DIR__ . '/../data/clinic.db';
        if (!is_file($path)) {
            throw new RuntimeException('Файл data/clinic.db не найден.');
        }
        $pdo = new PDO('sqlite:' . $path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->prepare('PRAGMA foreign_keys = ON')->execute();
        $pdo->prepare('PRAGMA busy_timeout = 5000')->execute();
    }
    return $pdo;
}

function execute(string $sql, array $params = []): PDOStatement {
    $stmt = db()->prepare($sql);
    foreach (array_values($params) as $i => $value) {
        $type = is_int($value) ? PDO::PARAM_INT : ($value === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue($i + 1, $value, $type);
    }
    $stmt->execute();
    return $stmt;
}
function rows(string $sql, array $params = []): array {
    return execute($sql, $params)->fetchAll();
}
function row(string $sql, array $params = []): ?array {
    $result = execute($sql, $params)->fetch();
    return $result === false ? null : $result;
}
function transaction(callable $fn): mixed {
    db()->beginTransaction();
    try {
        $result = $fn();
        db()->commit();
        return $result;
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}
function redirect(string $url, string $message): never {
    $_SESSION['message'] = $message;
    header('Location: ' . $url, true, 303);
    exit;
}
function not_found(): never {
    http_response_code(404);
    $title = 'Страница не найдена';
    require __DIR__ . '/header.php';
    ?>
    <section class="panel"><h1>Запись не найдена</h1><p>Возможно, она уже была удалена.</p><a class="button" href="index.php">К списку врачей</a></section>
    <?php
    require __DIR__ . '/footer.php';
    exit;
}
function id_param(string $key, bool $optional = false): ?int {
    if ($optional && !isset($_GET[$key])) {
        return null;
    }
    $id = filter_var($_GET[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false || $id === null) {
        not_found();
    }
    return $id;
}
function is_post(): bool { return $_SERVER['REQUEST_METHOD'] === 'POST'; }
function check_csrf(): void {
    if (!is_string($_POST['token'] ?? null) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        throw new InvalidArgumentException('Срок действия формы истёк. Обновите страницу.');
    }
}
function post_text(string $key): string {
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}
function post_id(string $key): int {
    $id = filter_var(post_text($key), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new InvalidArgumentException('Выберите значение из списка.');
    }
    return $id;
}
function post_ids(string $key): array {
    $values = $_POST[$key] ?? [];
    if (!is_array($values)) {
        throw new InvalidArgumentException('Некорректный список.');
    }
    $ids = [];
    foreach ($values as $v) {
        if (!is_string($v) || preg_match('/^[0-9]+$/D', $v) !== 1 || (int)$v < 1) {
            throw new InvalidArgumentException('Некорректный список.');
        }
        $ids[] = (int)$v;
    }
    return array_values(array_unique($ids));
}
function date_valid(string $s): bool {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
    return $d !== false && $d->format('Y-m-d') === $s;
}
function time_valid(string $s): bool {
    return preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $s) === 1;
}
function datetime_valid(string $s): bool {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $s);
    return $d !== false && $d->format('Y-m-d\TH:i') === $s;
}
function decimal_to_int(string $s, int $max, string $label): int {
    if (!preg_match('/^([0-9]{1,8})(?:[.,]([0-9]{1,2}))?$/D', $s, $m)) {
        throw new InvalidArgumentException($label . ': введите неотрицательное число (до двух знаков после запятой).');
    }
    $value = (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
    if ($value > $max) {
        throw new InvalidArgumentException($label . ': превышено допустимое значение.');
    }
    return $value;
}
function decimal_value(int $n): string { return number_format($n / 100, 2, '.', ''); }
function rub(int $n): string { return number_format($n / 100, 2, ',', ' ') . ' ₽'; }
function get_doctor(int $id): array {
    $d = row('SELECT d.*, e.full_name, e.job_title, e.hired_on, e.dismissed_on
        FROM doctors d JOIN employees e ON e.employee_id=d.doctor_id WHERE d.doctor_id=?', [$id]);
    if ($d === null) { not_found(); }
    return $d;
}
function doctor_state(array $d): string {
    if ($d['archived_at'] !== null) { return 'В архиве'; }
    if ($d['dismissed_on'] !== null && $d['dismissed_on'] <= date('Y-m-d')) { return 'Уволен'; }
    if ($d['hired_on'] > date('Y-m-d')) { return 'Ожидает выхода'; }
    return 'Работает';
}
function error_message(Throwable $e): string {
    if ($e instanceof InvalidArgumentException) { return $e->getMessage(); }
    $s = $e->getMessage();
    $messages = [
        'Work hours overlap' => 'Эти рабочие часы пересекаются с другой записью графика.',
        'Work date outside employment' => 'Дата не входит в период работы врача.',
        'Employment dates conflict' => 'Даты трудоустройства конфликтуют с графиком или историей приёмов.',
        'Appointment overlaps' => 'В это время врач или пациент уже занят. Выберите другое время.',
        'Doctor unavailable' => 'Врач недоступен в указанный период или не оказывает выбранную услугу.',
        'Invalid performed procedure' => 'Дата оказания услуги не соответствует периоду работы врача.',
        'FOREIGN KEY constraint failed' => 'Невозможно удалить или изменить связанную запись.',
        'UNIQUE constraint failed' => 'Такая запись уже существует.',
        'CHECK constraint failed' => 'Введённые данные не соответствуют ограничениям базы.'
    ];
    foreach ($messages as $key => $message) {
        if (str_contains($s, $key)) { return $message; }
    }
    error_log($s);
    return 'Не удалось сохранить изменения. Проверьте данные и повторите попытку.';
}
function sort_name(string $s): string {
    $upper = preg_split('//u', 'АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ', -1, PREG_SPLIT_NO_EMPTY);
    $lower = preg_split('//u', 'абвгдеёжзийклмнопрстуфхцчшщъыьэюя', -1, PREG_SPLIT_NO_EMPTY);
    return str_replace('ё', 'е', strtolower(strtr($s, array_combine($upper, $lower))));
}
