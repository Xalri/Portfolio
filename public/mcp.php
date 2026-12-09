<?php

declare(strict_types=1);

$site = require __DIR__ . '/../config/site.php';

$token = getenv('MCP_TOKEN') ?: ($_SERVER['MCP_TOKEN'] ?? null);
if ($token === null || $token === '') { http_response_code(500); exit('MCP_TOKEN not set'); }

$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!hash_equals("Bearer $token", $auth)) { http_response_code(401); exit('Unauthorized'); }

$method = $_SERVER['REQUEST_METHOD'];

// --- DB ---
$db = new PDO("sqlite:{$site['blog']['db']}", options: [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$db->exec('PRAGMA journal_mode = WAL');
$db->exec("CREATE TABLE IF NOT EXISTS posts (
    slug        TEXT PRIMARY KEY CHECK(slug GLOB '[a-z0-9-]*'),
    title_en    TEXT NOT NULL,
    title_fr    TEXT NOT NULL,
    summary_en  TEXT NOT NULL DEFAULT '',
    summary_fr  TEXT NOT NULL DEFAULT '',
    body_en     TEXT NOT NULL DEFAULT '',
    body_fr     TEXT NOT NULL DEFAULT '',
    date        TEXT NOT NULL CHECK(date GLOB '[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]'),
    tags        TEXT NOT NULL DEFAULT '[]',
    draft       INTEGER NOT NULL DEFAULT 0,
    cover       TEXT,
    created_at  TEXT NOT NULL DEFAULT '',
    updated_at  TEXT NOT NULL DEFAULT ''
)");

// --- MCP tools ---
function tool_list_posts(PDO $db, array $args): array {
    $rows = $db->query('SELECT slug, title_en, title_fr, summary_en, summary_fr, date, tags, draft, cover FROM posts ORDER BY date DESC, slug DESC')->fetchAll();
    $posts = array_map(fn($r) => [
        'slug' => $r['slug'],
        'title' => ['en' => $r['title_en'], 'fr' => $r['title_fr']],
        'summary' => ['en' => $r['summary_en'], 'fr' => $r['summary_fr']],
        'date' => $r['date'],
        'tags' => json_decode($r['tags'], true) ?: [],
        'draft' => (bool) $r['draft'],
        'cover' => $r['cover'],
    ], $rows);
    return ['content' => [['type' => 'text', 'text' => json_encode($posts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)]]];
}

function tool_get_post(PDO $db, array $args): array {
    $slug = $args['slug'] ?? '';
    $stmt = $db->prepare('SELECT * FROM posts WHERE slug = ?');
    $stmt->execute([$slug]);
    $r = $stmt->fetch();
    if (!$r) return ['content' => [['type' => 'text', 'text' => "Post \"$slug\" not found"]], 'isError' => true];
    $post = [
        'slug' => $r['slug'],
        'title' => ['en' => $r['title_en'], 'fr' => $r['title_fr']],
        'summary' => ['en' => $r['summary_en'], 'fr' => $r['summary_fr']],
        'body' => ['en' => $r['body_en'], 'fr' => $r['body_fr']],
        'date' => $r['date'],
        'tags' => json_decode($r['tags'], true) ?: [],
        'draft' => (bool) $r['draft'],
        'cover' => $r['cover'],
    ];
    return ['content' => [['type' => 'text', 'text' => json_encode($post, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)]]];
}

function tool_create_post(PDO $db, array $args): array {
    $slug = $args['slug'] ?? '';
    $check = $db->prepare('SELECT 1 FROM posts WHERE slug = ?');
    $check->execute([$slug]);
    if ($check->fetch()) return ['content' => [['type' => 'text', 'text' => "Slug \"$slug\" already exists"]], 'isError' => true];

    $now = gmdate('Y-m-d H:i:s');
    $stmt = $db->prepare('INSERT INTO posts (slug, title_en, title_fr, summary_en, summary_fr, body_en, body_fr, date, tags, draft, cover, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $slug,
        $args['title_en'] ?? '',
        $args['title_fr'] ?? '',
        $args['summary_en'] ?? '',
        $args['summary_fr'] ?? '',
        $args['body_en'] ?? '',
        $args['body_fr'] ?? '',
        $args['date'] ?? date('Y-m-d'),
        json_encode($args['tags'] ?? []),
        ($args['draft'] ?? false) ? 1 : 0,
        $args['cover'] ?? null,
        $now, $now,
    ]);
    return ['content' => [['type' => 'text', 'text' => "Created: /blog/$slug"]]];
}

function tool_update_post(PDO $db, array $args): array {
    $slug = $args['slug'] ?? '';
    $check = $db->prepare('SELECT 1 FROM posts WHERE slug = ?');
    $check->execute([$slug]);
    if (!$check->fetch()) return ['content' => [['type' => 'text', 'text' => "Post \"$slug\" not found"]], 'isError' => true];

    $fields = ['title_en', 'title_fr', 'summary_en', 'summary_fr', 'body_en', 'body_fr', 'date', 'cover'];
    $sets = [];
    $params = [];
    foreach ($fields as $f) {
        if (array_key_exists($f, $args)) {
            $sets[] = "$f = ?";
            $params[] = $args[$f];
        }
    }
    if (array_key_exists('tags', $args)) { $sets[] = 'tags = ?'; $params[] = json_encode($args['tags']); }
    if (array_key_exists('draft', $args)) { $sets[] = 'draft = ?'; $params[] = $args['draft'] ? 1 : 0; }

    if ($sets === []) return ['content' => [['type' => 'text', 'text' => 'Nothing to update']]];
    $sets[] = "updated_at = ?"; $params[] = gmdate('Y-m-d H:i:s');
    $params[] = $slug;
    $db->prepare('UPDATE posts SET ' . implode(', ', $sets) . ' WHERE slug = ?')->execute($params);
    return ['content' => [['type' => 'text', 'text' => "Updated: /blog/$slug"]]];
}

function tool_delete_post(PDO $db, array $args): array {
    $slug = $args['slug'] ?? '';
    $check = $db->prepare('SELECT 1 FROM posts WHERE slug = ?');
    $check->execute([$slug]);
    if (!$check->fetch()) return ['content' => [['type' => 'text', 'text' => "Post \"$slug\" not found"]], 'isError' => true];
    $db->prepare('DELETE FROM posts WHERE slug = ?')->execute([$slug]);
    return ['content' => [['type' => 'text', 'text' => "Deleted: $slug"]]];
}

$tools = [
    'list_posts' => [
        'description' => 'List all blog posts (slug, title, date, tags, draft)',
        'inputSchema' => ['type' => 'object', 'properties' => new \stdClass()],
        'fn' => 'tool_list_posts',
    ],
    'get_post' => [
        'description' => "Get a blog post's full content",
        'inputSchema' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string', 'description' => 'Post slug']], 'required' => ['slug']],
        'fn' => 'tool_get_post',
    ],
    'create_post' => [
        'description' => 'Create a new blog post',
        'inputSchema' => ['type' => 'object', 'properties' => [
            'slug' => ['type' => 'string', 'pattern' => '^[a-z0-9-]+$', 'description' => 'URL slug'],
            'title_en' => ['type' => 'string'], 'title_fr' => ['type' => 'string'],
            'summary_en' => ['type' => 'string', 'description' => 'One sentence'], 'summary_fr' => ['type' => 'string', 'description' => 'One sentence'],
            'body_en' => ['type' => 'string', 'description' => 'English markdown'], 'body_fr' => ['type' => 'string', 'description' => 'French markdown'],
            'date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'YYYY-MM-DD, defaults to today'],
            'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
            'draft' => ['type' => 'boolean'],
            'cover' => ['type' => 'string'],
        ], 'required' => ['slug', 'title_en', 'title_fr', 'summary_en', 'summary_fr', 'body_en', 'body_fr']],
        'fn' => 'tool_create_post',
    ],
    'update_post' => [
        'description' => 'Update a blog post (only pass fields to change)',
        'inputSchema' => ['type' => 'object', 'properties' => [
            'slug' => ['type' => 'string'],
            'title_en' => ['type' => 'string'], 'title_fr' => ['type' => 'string'],
            'summary_en' => ['type' => 'string'], 'summary_fr' => ['type' => 'string'],
            'body_en' => ['type' => 'string'], 'body_fr' => ['type' => 'string'],
            'date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
            'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
            'draft' => ['type' => 'boolean'],
            'cover' => ['type' => 'string', 'nullable' => true],
        ], 'required' => ['slug']],
        'fn' => 'tool_update_post',
    ],
    'delete_post' => [
        'description' => 'Delete a blog post',
        'inputSchema' => ['type' => 'object', 'properties' => ['slug' => ['type' => 'string']], 'required' => ['slug']],
        'fn' => 'tool_delete_post',
    ],
];

// --- JSON-RPC handler ---
function jsonrpc_response(string|int|null $id, mixed $result): array {
    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
}

function jsonrpc_error(string|int|null $id, int $code, string $message): array {
    return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
}

// Session tracking via a simple file-token; stateless enough for single-pod
$sessionId = $_SERVER['HTTP_MCP_SESSION_ID'] ?? null;
$dataDir = sys_get_temp_dir() . '/mcp-sessions';
if (!is_dir($dataDir)) @mkdir($dataDir, 0700, true);

if ($method === 'DELETE') {
    if ($sessionId && is_file("$dataDir/$sessionId")) @unlink("$dataDir/$sessionId");
    http_response_code(200);
    exit;
}

if ($method === 'GET') {
    // SSE endpoint for server-to-client notifications; we don't push anything, just hold open briefly
    if (!$sessionId || !is_file("$dataDir/$sessionId")) { http_response_code(400); exit('No session'); }
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    echo "event: endpoint\ndata: /mcp\n\n";
    flush();
    exit;
}

if ($method !== 'POST') { http_response_code(405); exit; }

$body = json_decode(file_get_contents('php://input'), true);
if ($body === null) { http_response_code(400); exit('Invalid JSON'); }

// Handle both single and batch
$isBatch = array_is_list($body);
$messages = $isBatch ? $body : [$body];
$responses = [];

foreach ($messages as $msg) {
    $rpcMethod = $msg['method'] ?? '';
    $id = $msg['id'] ?? null;
    $params = $msg['params'] ?? [];

    // Notifications (no id) — just acknowledge
    if ($id === null) continue;

    switch ($rpcMethod) {
        case 'initialize':
            $newSession = bin2hex(random_bytes(16));
            @file_put_contents("$dataDir/$newSession", time());
            header("Mcp-Session-Id: $newSession");
            $responses[] = jsonrpc_response($id, [
                'protocolVersion' => '2025-03-26',
                'capabilities' => ['tools' => new \stdClass()],
                'serverInfo' => ['name' => 'portfolio-blog', 'version' => '1.0.0'],
            ]);
            break;

        case 'tools/list':
            $toolList = [];
            foreach ($tools as $name => $t) {
                $toolList[] = ['name' => $name, 'description' => $t['description'], 'inputSchema' => $t['inputSchema']];
            }
            $responses[] = jsonrpc_response($id, ['tools' => $toolList]);
            break;

        case 'tools/call':
            $toolName = $params['name'] ?? '';
            $toolArgs = $params['arguments'] ?? [];
            if (!isset($tools[$toolName])) {
                $responses[] = jsonrpc_error($id, -32601, "Unknown tool: $toolName");
            } else {
                $result = ($tools[$toolName]['fn'])($db, $toolArgs);
                $responses[] = jsonrpc_response($id, $result);
            }
            break;

        case 'ping':
            $responses[] = jsonrpc_response($id, new \stdClass());
            break;

        default:
            $responses[] = jsonrpc_error($id, -32601, "Unknown method: $rpcMethod");
    }
}

if ($responses === []) {
    http_response_code(202);
    exit;
}

header('Content-Type: application/json');
echo json_encode($isBatch ? $responses : $responses[0], JSON_UNESCAPED_UNICODE);
