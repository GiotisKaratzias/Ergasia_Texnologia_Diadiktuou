<?php
session_start();
require __DIR__ . '/db_connect.php'; // $pdo (PDO)

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'DB connection error';
    exit;
}

function user_uid(string $username, string $passwordHash): string {
    return hash('sha256', $username . ':' . $passwordHash);
}

function yq(string $s): string {
    $s = str_replace(["\\", "\""], ["\\\\", "\\\""], $s);
    $s = str_replace(["\r\n", "\n", "\r"], "\\n", $s);
    return '"' . $s . '"';
}

try {
    $users = [];
    $st = $pdo->query("SELECT id, username, password_hash FROM users");
    foreach ($st as $row) {
        $users[(int)$row['id']] = [
            'uid'   => user_uid((string)$row['username'], (string)$row['password_hash']),
            'lists' => []
        ];
    }

    $sql = "
        SELECT
          l.id          AS list_id,
          l.user_id     AS owner_id,
          l.title       AS list_title,
          l.description AS list_desc,
          l.is_public   AS list_public,
          l.created_at  AS list_created,
          i.id          AS item_id,
          i.title       AS item_title,
          i.youtube_id  AS item_yid,
          i.youtube_url AS item_url,
          i.created_at  AS item_created
        FROM lists l
        LEFT JOIN list_items i ON i.list_id = l.id
        ORDER BY l.user_id, l.id, i.created_at DESC, i.id DESC
    ";
    $st = $pdo->query($sql);

    foreach ($st as $r) {
        $ownerId = (int)$r['owner_id'];
        if (!isset($users[$ownerId])) continue;

        $listId = (int)$r['list_id'];
        if (!isset($users[$ownerId]['lists'][$listId])) {
            $users[$ownerId]['lists'][$listId] = [
                'id'          => $listId,
                'title'       => (string)$r['list_title'],
                'description' => (string)($r['list_desc'] ?? ''),
                'is_public'   => ((int)$r['list_public'] === 1),
                'created_at'  => (string)$r['list_created'],
                'items'       => []
            ];
        }
        if (!is_null($r['item_id'])) {
            $users[$ownerId]['lists'][$listId]['items'][] = [
                'title'      => (string)$r['item_title'],
                'youtube_id' => (string)($r['item_yid'] ?? ''),
                'youtube_url'=> (string)$r['item_url'],
                'created_at' => (string)$r['item_created'],
            ];
        }
    }

    header('Content-Type: text/yaml; charset=utf-8');

    echo "open_data:\n";
    echo "  generated_at: " . yq(gmdate('c')) . "\n";
    echo "  users:\n";
    foreach ($users as $u) {
        echo "    - uid: " . yq($u['uid']) . "\n";
        echo "      lists:\n";
        $lists = array_values($u['lists']);
        if (empty($lists)) {
            echo "        []\n";
            continue;
        }
        foreach ($lists as $L) {
            echo "        - id: " . (int)$L['id'] . "\n";
            echo "          title: " . yq($L['title']) . "\n";
            echo "          description: " . yq($L['description']) . "\n";
            echo "          is_public: " . ($L['is_public'] ? "true" : "false") . "\n";
            echo "          created_at: " . yq($L['created_at']) . "\n";
            echo "          items:\n";
            if (empty($L['items'])) {
                echo "            []\n";
            } else {
                foreach ($L['items'] as $it) {
                    echo "            - title: " . yq($it['title']) . "\n";
                    echo "              youtube_id: " . yq($it['youtube_id']) . "\n";
                    echo "              youtube_url: " . yq($it['youtube_url']) . "\n";
                    echo "              created_at: " . yq($it['created_at']) . "\n";
                }
            }
        }
    }
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Export error: ' . $e->getMessage();
    exit;
}
