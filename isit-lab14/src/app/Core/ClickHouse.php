<?php
// app/Core/ClickHouse.php — клиент аналитической базы данных ClickHouse (лабораторная работа №14).
// ... (комментарии оставлены как были)

declare(strict_types=1);

namespace App\Core;

final class ClickHouse
{
    public static function enabled(): bool
    {
        return (bool) config('clickhouse')['enabled'];
    }

    public static function request(string $sql, string $body = '', array $settings = []): string
    {
        $c = config('clickhouse');
        $params = $settings + ['database' => $c['database']];
        if ($body !== '') {
            $params['query'] = $sql;
        }
        
        $ch = curl_init($c['url'] . '/?' . http_build_query($params));
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body !== '' ? $body : $sql,
            CURLOPT_HTTPHEADER => ['X-ClickHouse-User: ' . $c['user'], 'X-ClickHouse-Key: ' . $c['password']],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $c['connect_timeout'],
            CURLOPT_TIMEOUT => $c['timeout'],
        ]);
        
        $response = curl_exec($ch);
        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new \RuntimeException('ClickHouse недоступен (' . $c['url'] . '): ' . $error, 503);
        }
        
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        
        if ($status !== 200) {
            throw new \RuntimeException('ClickHouse: ' . trim(explode("\n", $response)[0]));
        }
        
        return $response;
    }

    public static function query(string $sql, array $params = []): array
    {
        $settings = ['output_format_json_quote_64bit_integers' => 0];
        foreach ($params as $name => $value) {
            $settings['param_' . $name] = $value;
        }
        
        $text = self::request(rtrim(trim($sql), ';') . ' FORMAT JSONEachRow', '', $settings);
        
        $rows = [];
        foreach (explode("\n", $text) as $line) {
            if ($line !== '') {
                $rows[] = json_decode($line, true);
            }
        }
        
        return $rows;
    }

    public static function execute(string $sql): void
    {
        self::request($sql);
    }

    public static function insert(string $table, array $rows): int
    {
        if ($rows === []) {
            return 0;
        }
        if (!preg_match('/^[a-z_]+$/', $table)) {
            throw new \InvalidArgumentException('Недопустимое имя таблицы: ' . $table);
        }
        
        $lines = array_map(fn(array $row): string => json_encode($row, JSON_UNESCAPED_UNICODE), $rows);
        self::request('INSERT INTO ' . $table . ' FORMAT JSONEachRow', implode("\n", $lines));
        
        return count($rows);
    }

    public static function ping(): bool
    {
        try {
            return trim(self::request('SELECT 1')) === '1';
        } catch (\Throwable) {
            return false;
        }
    }
}