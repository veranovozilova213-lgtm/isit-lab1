<?php
// app/Core/Events.php — журнал событий приложения.

declare(strict_types=1);

namespace App\Core;

use App\Jobs\Jobs;

final class Events
{
    public const TYPES = [
        'login'           => 'auth',
        'logout'          => 'auth',
        'login_failed'    => 'auth',
        'task_created'    => 'data',
        'task_updated'    => 'data',
        'task_deleted'    => 'data',
        'project_created' => 'data',
        'project_updated' => 'data',
        'project_deleted' => 'data',
        'server_error'    => 'system',
        'search'          => 'search',
    ];

    public const SECRET_KEYS = ['password', 'password_hash', 'token', 'authorization', 'secret'];

    public static function requestId(): string
    {
        static $id = null;
        return $id ??= bin2hex(random_bytes(8));
    }

    public static function log(string $type, string $description, array $options = []): void
    {
        try {
            if (!isset(self::TYPES[$type])) {
                error_log('Журнал событий: неизвестный тип «' . $type . '»');
                return;
            }
            $userId = array_key_exists('user_id', $options) ? $options['user_id'] : (current_user()['id'] ?? null);
            $details = self::clean($options['details'] ?? []);

            $stmt = Database::connection()->prepare(
                'INSERT INTO events (type, category, user_id, entity_type, entity_id, description, details, ip, request_id)
                 VALUES (:type, :category, :user_id, :entity_type, :entity_id, :description, :details, :ip, :request_id)'
            );
            $stmt->execute([
                'type'        => $type,
                'category'    => self::TYPES[$type],
                'user_id'     => $userId,
                'entity_type' => $options['entity_type'] ?? null,
                'entity_id'   => $options['entity_id'] ?? null,
                'description' => $description,
                'details'     => json_encode($details === [] ? new \stdClass() : $details, JSON_UNESCAPED_UNICODE),
                'ip'          => $_SERVER['REMOTE_ADDR'] ?? null,
                'request_id'  => self::requestId(),
            ]);
        } catch (\Throwable $e) {
            error_log('Журнал событий: не удалось записать «' . $type . '»: ' . $e->getMessage());
            return;
        }
        self::scheduleExport();
    }

    public static function scheduleExport(): void
    {
        if (!config('clickhouse')['enabled']) {
            return;
        }
        try {
            if (Queue::redis()->set('export:scheduled', '1', ['nx', 'ex' => 60])) {
                Jobs::dispatch('events_export', []);
            }
        } catch (\Throwable $e) {
            error_log('Журнал событий: выгрузка не поставлена в очередь: ' . $e->getMessage());
        }
    }

    public static function clean(array $details): array
    {
        $clean = [];
        foreach ($details as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SECRET_KEYS, true)) {
                continue;
            }
            $clean[$key] = is_array($value) ? self::clean($value) : $value;
        }
        return $clean;
    }
}