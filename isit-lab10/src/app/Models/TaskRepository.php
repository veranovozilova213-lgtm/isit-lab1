<?php
// app/Models/TaskRepository.php — модель задач (таблица tasks). Базовые операции унаследованы от PgRepository.

declare(strict_types=1);

namespace App\Models;

use PDO;

class TaskRepository extends PgRepository
{
    protected string $table = 'tasks';
    protected string $columns = 'id, project_id, title, description, status, priority, due_date';

    // Задачи одного проекта
    public function byProject(int $projectId): array
    {
        $stmt = $this->pdo()->prepare("SELECT {$this->columns} FROM tasks WHERE project_id = :project_id ORDER BY id");
        $stmt->execute(['project_id' => $projectId]);
        return $stmt->fetchAll();
    }

    // Список задач с фильтрами: статус, проект, поиск по части названия, сортировка.
    //   $status   — 'new', 'in_progress', 'done' или '' (любой)
    //   $projectId — номер проекта или null (любой)
    //   $q        — часть названия или '' (без поиска)
    //   $sort     — 'id', '-id', 'title', 'due_date' (с «-» — по убыванию) или '' (по возрастанию номера)
    public function search(string $status, ?int $projectId, string $q, string $sort): array
    {
        $sql = "SELECT {$this->columns} FROM tasks WHERE 1 = 1";
        $params = [];

        if ($status !== '') {
            $sql .= ' AND status = :status';
            $params['status'] = $status;
        }
        if ($projectId !== null) {
            $sql .= ' AND project_id = :project_id';
            $params['project_id'] = $projectId;
        }
        if ($q !== '') {
            // ILIKE — поиск без учёта регистра. Знаки % и _ внутри LIKE — «любые символы»: экранируем их,
            // чтобы пользователь, введший «%», искал именно знак процента
            $sql .= ' AND title ILIKE :q';
            $params['q'] = '%' . addcslashes($q, '%_\\') . '%';
        }

        // Имя столбца в ORDER BY нельзя передать параметром, поэтому проверяем его по списку допустимых
        $field = ltrim($sort, '-');
        if (!in_array($field, ['id', 'title', 'due_date'], true)) {
            $field = 'id';
        }
        $sql .= " ORDER BY $field " . (str_starts_with($sort, '-') ? 'DESC' : 'ASC') . ', id';

        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // Метод для контроллера (возвращает строки и общее количество)
    public function list(string $status, ?int $projectId, string $q, string $sort, int $limit = 100, int $offset = 0): array
    {
        // 1. Считаем общее количество (без загрузки всех строк)
        $countSql = "SELECT COUNT(*) FROM {$this->table} WHERE 1 = 1";
        $params = [];

        if ($status !== '') {
            $countSql .= ' AND status = :status';
            $params['status'] = $status;
        }
        if ($projectId !== null) {
            $countSql .= ' AND project_id = :project_id';
            $params['project_id'] = $projectId;
        }
        if ($q !== '') {
            $countSql .= ' AND title ILIKE :q';
            $params['q'] = '%' . addcslashes($q, '%_\\') . '%';
        }

        $stmtCount = $this->pdo()->prepare($countSql);
        $stmtCount->execute($params);
        $total = (int) $stmtCount->fetchColumn();

        // 2. Получаем только нужную страницу (LIMIT / OFFSET)
        $sql = "SELECT {$this->columns} FROM {$this->table} WHERE 1 = 1";
        
        if ($status !== '') {
            $sql .= ' AND status = :status';
        }
        if ($projectId !== null) {
            $sql .= ' AND project_id = :project_id';
        }
        if ($q !== '') {
            $sql .= ' AND title ILIKE :q';
        }

        $field = ltrim($sort, '-');
        if (!in_array($field, ['id', 'title', 'due_date'], true)) {
            $field = 'id';
        }
        $sql .= " ORDER BY $field " . (str_starts_with($sort, '-') ? 'DESC' : 'ASC') . ', id';
        
        $sql .= " LIMIT :limit OFFSET :offset";
        
        $stmt = $this->pdo()->prepare($sql);
        // Для LIMIT и OFFSET нужно явно указать тип int
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        foreach ($params as $key => $val) {
            if ($key !== 'limit' && $key !== 'offset') {
                $stmt->bindValue(":$key", $val);
            }
        }
        $stmt->execute();
        $rows = $stmt->fetchAll();

        return ['rows' => $rows, 'total' => $total];
    }
}