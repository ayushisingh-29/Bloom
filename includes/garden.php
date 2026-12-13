<?php
const GARDEN_POINTS_PER_LEVEL = 100;
const GROWTH_STAGES = ['Seed', 'Sprout', 'Growing', 'Blooming'];

// Total points, added up from the server's reward records
function garden_points(PDO $pdo, int $userId): int
{
    $statement = $pdo->prepare('SELECT COALESCE(SUM(points), 0) FROM reward_transactions WHERE user_id = ?');
    $statement->execute([$userId]);
    return (int) $statement->fetchColumn();
}

function garden_level(int $points): array
{
    return [
        'level' => intdiv($points, GARDEN_POINTS_PER_LEVEL) + 1,
        'into'  => $points % GARDEN_POINTS_PER_LEVEL,
    ];
}

// 0 = seed, 1 = sprout, 2 = growing, 3 = blooming (based on points earned since it unlocked)
function growth_stage(int $points, int $unlockPoints): int
{
    $since = $points - $unlockPoints;
    return $since >= 100 ? 3 : ($since >= 60 ? 2 : ($since >= 25 ? 1 : 0));
}

// Unlocks everything the user has enough points for. Safe to run any number of times.
function garden_sync(PDO $pdo, int $userId): void
{
    $points = garden_points($pdo, $userId);

    $statement = $pdo->prepare(
        'SELECT g.id, g.code, g.name FROM garden_items g
         LEFT JOIN user_garden_items u ON u.item_id = g.id AND u.user_id = ?
         WHERE u.id IS NULL AND g.unlock_points <= ?
         ORDER BY g.unlock_points'
    );
    $statement->execute([$userId, $points]);
    $locked = $statement->fetchAll();
    if (!$locked) {
        return;
    }

    $setting = $pdo->prepare('SELECT notify_rewards FROM user_settings WHERE user_id = ?');
    $setting->execute([$userId]);
    $row = $setting->fetch();
    $notify = $row === false || (int) $row['notify_rewards'] === 1;

    $unlock = $pdo->prepare('INSERT IGNORE INTO user_garden_items (user_id, item_id) VALUES (?, ?)');
    $note = $pdo->prepare(
        'INSERT IGNORE INTO notifications (user_id, type, title, message, link, dedupe_key)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach ($locked as $item) {
        $unlock->execute([$userId, $item['id']]);
        if ($unlock->rowCount() === 1 && $notify) { // only the request that really unlocked it
            $note->execute([$userId, 'reward', 'New in your garden', $item['name'] . ' is now in your garden.',
                            'garden/', 'unlock:' . $item['code']]);
        }
    }
}

// ---- Illustrations -----------------------------------------------------------
function flower_bloom(string $code): string
{
    $radial = [ // code => [petals, rx, ry, petal colour, edge colour, centre colour, centre radius]
        'daisy'          => [12, 4, 11, '#FFFFFF', '#D9CFE6', '#F4D35E', 6],
        'sunflower'      => [16, 4, 12, '#F7D154', '#E0B531', '#7A5230', 9],
        'cherry_blossom' => [5, 8, 10, '#FCE0EA', '#EFB6C8', '#E58FB0', 4],
    ];
    if (isset($radial[$code])) {
        [$n, $rx, $ry, $fill, $edge, $centre, $cr] = $radial[$code];
        $out = '';
        for ($i = 0; $i < $n; $i++) {
            $out .= sprintf('<ellipse cx="50" cy="%d" rx="%d" ry="%d" fill="%s" stroke="%s" stroke-width="1" transform="rotate(%s 50 38)"/>',
                38 - $ry + 1, $rx, $ry, $fill, $edge, round($i * 360 / $n, 2));
        }
        return $out . sprintf('<circle cx="50" cy="38" r="%d" fill="%s"/>', $cr, $centre);
    }
    if ($code === 'tulip') {
        return '<path d="M50 54 C36 52 34 32 40 24 C46 30 50 38 50 54Z" fill="#F4B8CC"/>'
             . '<path d="M50 54 C64 52 66 32 60 24 C54 30 50 38 50 54Z" fill="#F4B8CC"/>'
             . '<path d="M50 54 C42 46 44 30 50 22 C56 30 58 46 50 54Z" fill="#E58FB0"/>';
    }
    if ($code === 'lavender') {
        $out = '';
        for ($i = 0; $i < 7; $i++) {
            $out .= sprintf('<ellipse cx="%d" cy="%d" rx="3.4" ry="4.6" fill="#B7A4EC"/>', 50 + ($i % 2 ? 3 : -3), 52 - $i * 6);
        }
        return $out . '<ellipse cx="50" cy="12" rx="3" ry="4.5" fill="#9B86D9"/>';
    }
    // rose
    return '<circle cx="50" cy="38" r="17" fill="#E58FB0"/><circle cx="50" cy="38" r="11" fill="#D9779A"/>'
         . '<circle cx="50" cy="38" r="5.5" fill="#C85F85"/>'
         . '<path d="M42 38 Q50 30 58 38" stroke="#F8C7D9" stroke-width="1.5" fill="none"/>';
}

function item_svg(string $code, string $type, int $stage, string $label): string
{
    $head = '<svg viewBox="0 0 100 115" role="img" aria-label="' . htmlspecialchars($label, ENT_QUOTES) . '">';
    $stem = '#6FB88A';
    $body = '';

    if ($type === 'decoration') {
        $grey = '#C9C3D2';
        if ($code === 'stone_path') {
            $body = "<ellipse cx='32' cy='98' rx='16' ry='6' fill='$grey'/><ellipse cx='58' cy='90' rx='14' ry='5' fill='#D8D2E0'/>"
                  . "<ellipse cx='74' cy='103' rx='15' ry='5.5' fill='$grey'/><ellipse cx='42' cy='108' rx='12' ry='4' fill='#D8D2E0'/>";
        } elseif ($code === 'bird_bath') {
            $body = "<ellipse cx='50' cy='103' rx='18' ry='6' fill='$grey'/><rect x='46' y='64' width='8' height='38' fill='$grey'/>"
                  . "<path d='M24 56 Q50 84 76 56Z' fill='#DCD2F7' stroke='$grey' stroke-width='2'/>"
                  . "<ellipse cx='50' cy='57' rx='24' ry='5' fill='#D8E8FA'/>";
        } elseif ($code === 'fairy_lights') {
            $body = "<path d='M6 26 Q28 62 50 36 T94 26' stroke='#8B7F9B' stroke-width='1.5' fill='none'/>"
                  . "<circle cx='20' cy='46' r='5' fill='#F4B8CC'/><circle cx='36' cy='53' r='5' fill='#F7E08A'/>"
                  . "<circle cx='52' cy='38' r='5' fill='#D8E8FA'/><circle cx='68' cy='36' r='5' fill='#CDE8D5'/>"
                  . "<circle cx='84' cy='30' r='5' fill='#DCD2F7'/>";
        } else { // garden_bench
            $body = "<rect x='22' y='50' width='56' height='9' rx='3' fill='#C98F6B'/><rect x='18' y='68' width='64' height='9' rx='3' fill='#B97F5B'/>"
                  . "<rect x='24' y='77' width='6' height='24' fill='#9B6A4A'/><rect x='70' y='77' width='6' height='24' fill='#9B6A4A'/>"
                  . "<rect x='26' y='59' width='5' height='10' fill='#9B6A4A'/><rect x='69' y='59' width='5' height='10' fill='#9B6A4A'/>";
        }
        return $head . $body . '</svg>';
    }

    $body = '<ellipse cx="50" cy="102" rx="32" ry="8" fill="#B98F6B"/>';
    if ($stage === 0) {
        $body .= '<ellipse cx="50" cy="97" rx="7" ry="4.5" fill="#7A5A3C"/><ellipse cx="48.5" cy="95.8" rx="2.5" ry="1.5" fill="#9B7A58"/>';
    } elseif ($stage === 1) {
        $body .= "<path d='M50 100 L50 80' stroke='$stem' stroke-width='3' stroke-linecap='round'/>"
               . "<ellipse cx='43' cy='83' rx='8' ry='4' fill='$stem' transform='rotate(-30 43 83)'/>"
               . "<ellipse cx='57' cy='80' rx='8' ry='4' fill='$stem' transform='rotate(30 57 80)'/>";
    } elseif ($stage === 2) {
        $body .= "<path d='M50 100 L50 58' stroke='$stem' stroke-width='3.5' stroke-linecap='round'/>"
               . "<ellipse cx='40' cy='86' rx='11' ry='5' fill='$stem' transform='rotate(-30 40 86)'/>"
               . "<ellipse cx='60' cy='76' rx='11' ry='5' fill='$stem' transform='rotate(30 60 76)'/>"
               . "<circle cx='50' cy='54' r='7' fill='#F4B8CC'/><circle cx='50' cy='54' r='3.5' fill='#E58FB0'/>";
    } else {
        $body .= "<path d='M50 100 L50 50' stroke='$stem' stroke-width='3.5' stroke-linecap='round'/>"
               . "<ellipse cx='39' cy='84' rx='12' ry='5' fill='$stem' transform='rotate(-30 39 84)'/>"
               . "<ellipse cx='61' cy='72' rx='12' ry='5' fill='$stem' transform='rotate(30 61 72)'/>"
               . flower_bloom($code);
    }
    return $head . $body . '</svg>';
}