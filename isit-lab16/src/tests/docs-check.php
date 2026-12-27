<?php
// tests/docs-check.php — проверка документации проекта (лабораторная работа №16).

declare(strict_types=1);

$root = dirname(__DIR__);
$docs = rtrim(dirname($root) . '/docs', '/');
foreach ($argv as $a) {
    if (str_starts_with($a, '--docs=')) {
        $docs = rtrim(substr($a, 7), '/');
        $docs = str_starts_with($docs, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $docs) ? $docs : $root . '/' . $docs;
    }
}
$readme = dirname($docs) . '/README.md';

$passed = 0;
$failed = 0;

function check(string $name, bool $ok, string $details = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  \033[32mPASS\033[0m  $name\n";
    } else {
        $failed++;
        echo "  \033[31mFAIL\033[0m  $name" . ($details !== '' ? "  ($details)" : '') . "\n";
    }
}

function text(string $path): ?string
{
    return is_file($path) ? (string) file_get_contents($path) : null;
}

function missing(string $text, array $words): array
{
    return array_values(array_filter($words, fn(string $w): bool => !preg_match('/' . $w . '/iu', $text)));
}

function hasPlaceholders(string $text): bool
{
    return str_contains($text, 'TODO') || str_contains($text, 'ЗАПОЛНИТЕ');
}

echo "Документация: $docs\n";

// ---------------------------------------------------------------------
echo "\n38. Архитектура (docs/architecture.md)\n";
// ---------------------------------------------------------------------
$arch = text($docs . '/architecture.md');
$archOk = $arch !== null && !hasPlaceholders($arch) && mb_strlen($arch) >= 1200
    && missing($arch, ['PostgreSQL', 'Redis', 'воркер', 'OpenSearch', 'ClickHouse', 'Grafana', 'AI', 'журнал']) === []
    && str_contains($arch, 'architecture.png')
    && is_file(dirname($docs) . '/images/architecture.png');
check('docs/architecture.md написан (TODO 4.1)', $archOk, $arch === null ? 'файла нет' : (hasPlaceholders($arch) ? 'осталось TODO' : ($archOk ? '' : 'нет схемы или компонентов')));

// ---------------------------------------------------------------------
echo "\n39. Результаты тестирования (docs/testing.md)\n";
// ---------------------------------------------------------------------
$test = text($docs . '/testing.md');
$testOk = $test !== null && !hasPlaceholders($test) && mb_strlen($test) >= 800
    && substr_count($test, '|') >= 12 * 6
    && str_contains($test, 'run-all');
check('docs/testing.md заполнен (TODO 4.2)', $testOk, $test === null ? 'файла нет' : (hasPlaceholders($test) ? 'осталось TODO' : 'таблица не заполнена'));

// ---------------------------------------------------------------------
echo "\n40. План демонстрации (docs/demo.md)\n";
// ---------------------------------------------------------------------
$demo = text($docs . '/demo.md');
$demoOk = $demo !== null && !hasPlaceholders($demo) && mb_strlen($demo) >= 600
    && missing($demo, ['Назначение', 'Архитектура', 'Сценарий', 'Запасной план']) === [];
check('docs/demo.md написан (TODO 4.3)', $demoOk, $demo === null ? 'файла нет' : (hasPlaceholders($demo) ? 'осталось TODO' : 'не хватает разделов'));

// ---------------------------------------------------------------------
echo "\n41. Оптимизация: до и после (docs/changes.md)\n";
// ---------------------------------------------------------------------
$changes = text($docs . '/changes.md');
$changesOk = $changes !== null && !hasPlaceholders($changes) && mb_strlen($changes) >= 500
    && missing($changes, ['До', 'После', 'индекс']) === [];
check('docs/changes.md заполнен (TODO 3.6)', $changesOk, $changes === null ? 'файла нет' : (hasPlaceholders($changes) ? 'осталось TODO' : 'не хватает таблицы'));

// ---------------------------------------------------------------------
echo "\n42. Итоговый отчёт (README.md)\n";
// ---------------------------------------------------------------------
$readmeText = text($readme);
$readmeOk = $readmeText !== null && !hasPlaceholders($readmeText)
    && missing($readmeText, ['Цель', 'Описание', 'Перечень', 'Запуск', 'Тестирование', 'Оптимизация', 'Демонстрация', 'Заключение']) === []
    && substr_count($readmeText, '- [x]') >= 8;
check('README.md написан (TODO 5.1)', $readmeOk, $readmeText === null ? 'файла нет' : (hasPlaceholders($readmeText) ? 'осталось TODO' : 'не хватает разделов или чек-листа'));

echo "\nИтого: $passed прошло, $failed не прошло\n";
exit($failed === 0 ? 0 : 1);