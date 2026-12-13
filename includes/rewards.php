<?php
require_once __DIR__ . '/garden.php';

// Points are decided here on the server, never by the browser
const REWARD_POINTS = ['task' => 10, 'habit' => 5, 'focus' => 15];

// Gives points once per event. Returns the points given (0 if already rewarded).
function award_points(int $userId, string $source, string $eventKey): int
{
    $points = REWARD_POINTS[$source];

    // The UNIQUE (user_id, event_key) rule in the database blocks duplicates
    $statement = db()->prepare(
        'INSERT IGNORE INTO reward_transactions (user_id, points, source_type, event_key)
         VALUES (?, ?, ?, ?)'
    );
    $statement->execute([$userId, $points, $source, $eventKey]);

    if ($statement->rowCount() !== 1) {
        return 0;
    }

    garden_sync(db(), $userId); // unlock anything the new points have earned
    return $points;
}