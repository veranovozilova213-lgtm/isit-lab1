<?php
// app/Jobs/NotificationJob.php — фоновая задача «уведомить руководителей о смене статуса задачи».
//
// Её ставит в очередь TaskApiController::update (TODO 2.2), а выполняет воркер (bin/worker.php).
// Данные задачи (payload): task_id, title, old_status, new_status, actor_id, actor_name.
// В настоящей системе здесь отправлялось бы письмо или push; в учебной работе уведомление записывается в таблицу notifications,
// а медленная отправка имитируется паузой (NOTIFY_SECONDS, по умолчанию 2 секунды).

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Database;
use PDO;

final class NotificationJob
{
    // $payload — данные задачи, $jobId — номер задачи в очереди, $attempt — номер попытки (1, 2, 3...).
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        Jobs::pause(config('queue')['notify_seconds']);          // «отправка письма» занимает время (ГОТОВО)

        $pdo = Database::connection();                                  // подключение к PostgreSQL (как в репозиториях)
        $managers = $pdo->prepare("SELECT id FROM users WHERE role = 'manager' AND id <> :actor");
        $managers->execute(['actor' => $payload['actor_id']]);
        
        $insert = $pdo->prepare(
            'INSERT INTO notifications (job_id, user_id, task_id, message)
             VALUES (:job_id, :user_id, :task_id, :message)
             ON CONFLICT (job_id, user_id) DO NOTHING'
        );
        
        $message = $payload['actor_name'] . ' изменил(а) статус задачи «' . $payload['title'] . '»: '
                 . $payload['old_status'] . ' → ' . $payload['new_status'];
                 
        foreach ($managers->fetchAll(PDO::FETCH_COLUMN) as $userId) {
            $insert->execute(['job_id' => $jobId, 'user_id' => $userId, 'task_id' => $payload['task_id'], 'message' => $message]);
        }
    }
}