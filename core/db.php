<?php
/**
 * Akses database portal. API sengaja SAMA dengan lib/db.php modul (q/rows/row/val/insert/update)
 * agar pengembang cukup belajar satu pola.
 */

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', UIS_DB_HOST, UIS_DB_PORT, UIS_DB_NAME, UIS_DB_CHARSET);
    try {
        $pdo = new PDO($dsn, UIS_DB_USER, UIS_DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        error_log('Gagal terhubung ke basis data: ' . $e->getMessage());
        http_response_code(503);
        exit('<div style="font-family:Segoe UI,sans-serif;max-width:600px;margin:80px auto;padding:28px;border:1px solid #c62828;'
            . 'border-radius:12px;background:#fdecec"><h2 style="margin:0 0 8px;color:#c62828">Basis data tidak dapat dihubungi</h2>'
            . '<p>Silakan coba beberapa saat lagi. Bila berulang, hubungi LPTI.</p></div>');
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function row(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}

function val(string $sql, array $params = [], $default = null)
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? $default : $v;
}

function insert(string $table, array $data): int
{
    $cols = array_keys($data);
    q('INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES ('
      . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($data));
    return (int) db()->lastInsertId();
}

function update(string $table, array $data, string $where, array $whereParams = []): int
{
    $set = array_map(static fn ($c) => '`' . $c . '`=?', array_keys($data));
    return q('UPDATE `' . $table . '` SET ' . implode(',', $set) . ' WHERE ' . $where,
             array_merge(array_values($data), $whereParams))->rowCount();
}

function in_placeholder(array $ids): string
{
    return $ids ? implode(',', array_fill(0, count($ids), '?')) : 'NULL';
}
