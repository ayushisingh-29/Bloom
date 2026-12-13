<?php
// The icons and colours a habit may use (also used to validate what the browser sends)
const HABIT_ICONS = ['sparkles', 'book-open', 'dumbbell', 'droplets', 'graduation-cap', 'moon',
                     'heart', 'sun', 'coffee', 'bike', 'apple', 'pencil-line'];
const HABIT_COLORS = ['pink', 'lavender', 'green', 'blue'];

// Streak length needed for each badge: [name, icon]
const HABIT_BADGES = [3 => ['Sprout', 'sprout'], 7 => ['Bud', 'flower'], 30 => ['Bloom', 'flower-2']];

// Works out the stats for each habit from its real completion dates
function habit_stats(PDO $pdo, int $userId, array $habitIds, string $today): array
{
    $stats = [];
    foreach ($habitIds as $id) {
        $stats[$id] = ['current' => 0, 'best' => 0, 'today' => false, 'total' => 0];
    }
    if (!$habitIds) {
        return $stats;
    }

    $marks = implode(',', array_fill(0, count($habitIds), '?'));
    $statement = $pdo->prepare(
        "SELECT habit_id, completed_on FROM habit_completions
         WHERE user_id = ? AND habit_id IN ($marks) ORDER BY habit_id, completed_on"
    );
    $statement->execute([$userId, ...$habitIds]);

    $datesByHabit = [];
    foreach ($statement->fetchAll() as $row) {
        $datesByHabit[$row['habit_id']][] = $row['completed_on'];
    }

    $yesterday = (new DateTime($today))->modify('-1 day')->format('Y-m-d');

    foreach ($datesByHabit as $habitId => $dates) {
        // Walk through the dates, counting runs of consecutive days
        $run = 0;
        $best = 0;
        $previous = null;
        foreach ($dates as $date) {
            if ($previous !== null && (new DateTime($previous))->diff(new DateTime($date))->days === 1) {
                $run++;
            } else {
                $run = 1;
            }
            $best = max($best, $run);
            $previous = $date;
        }

        // $run now holds the length of the latest run. It is "current" only if it is still alive.
        $last = end($dates);
        $alive = $last === $today || $last === $yesterday;

        $stats[$habitId] = [
            'current' => $alive ? $run : 0,
            'best'    => $best,
            'today'   => $last === $today,
            'total'   => count($dates),
        ];
    }
    return $stats;
}

// Completion dates of the last 35 days for each habit: [habit_id => ['2026-12-10' => true, ...]]
function habit_recent_dates(PDO $pdo, int $userId, array $habitIds, string $today): array
{
    $recent = [];
    if (!$habitIds) {
        return $recent;
    }
    $marks = implode(',', array_fill(0, count($habitIds), '?'));
    $from = (new DateTime($today))->modify('-34 days')->format('Y-m-d');

    $statement = $pdo->prepare(
        "SELECT habit_id, completed_on FROM habit_completions
         WHERE user_id = ? AND completed_on >= ? AND habit_id IN ($marks)"
    );
    $statement->execute([$userId, $from, ...$habitIds]);

    foreach ($statement->fetchAll() as $row) {
        $recent[$row['habit_id']][$row['completed_on']] = true;
    }
    return $recent;
}