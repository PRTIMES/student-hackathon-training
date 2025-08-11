<?php
require_once 'config.php'; // 設定ファイルを読み込み

// レスポンスのヘッダーを設定
// JSON形式で返すためのヘッダー
header("Content-Type: application/json");

$method = $_SERVER['REQUEST_METHOD'];

// Strip out query parameters by getting only the path
$requestUri = $_SERVER['REQUEST_URI']; // This strips out the query string

// Now $requestUri will only have the path, and no query parameters
global $pdo;

$routes = [
    'GET' => [
        '#^/todos$#' => 'handleGetTodos',  // Match only `/todos` with no query params or other path
        '#^/health$#' => 'handleHealthCheck',
        '#^/todos/(\d+)$#' => 'handleGetTodoById',
        '#^/todos/cause-error$#' => 'handleCauseError',
    ],
    'POST' => [
        '#^/todos$#' => 'handleCreateTodo',
    ],
    'PUT' => [
        '#^/todos$#' => 'handleUpdateTodo',
    ],
    'DELETE' => [
        '#^/todos/(\d+)$#' => 'handleDeleteTodo',
    ]
];

if (isset($routes[$method])) {
    foreach ($routes[$method] as $pattern => $handler) {
        if (preg_match($pattern, $requestUri, $matches)) {
            array_shift($matches);
            call_user_func_array($handler, array_merge([$pdo], $matches));
            exit;
        }
    }
}

/**
 * `/health` エンドポイントを処理します。
 *
 * @param PDO $pdo データベース接続のためのPDOインスタンス
 * @return void
 */
function handleHealthCheck(PDO $pdo): void
{
    try {
        // データベース接続を確認
        $stmt = $pdo->query("SELECT 1");
        $result = $stmt->fetchColumn();

        if ($result == 1) {
            // データベース接続が正常の場合のレスポンス
            echo json_encode(['status' => 'ok', 'database' => 'connected']);
        } else {
            // データベース応答なしの場合のエラーレスポンス
            throw new RuntimeException('Database connection failed');
        }
    } catch (Exception $e) {
        // クエリエラー時のレスポンス
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => 'Database connection failed',
            'error' => $e->getMessage()
        ]);
    }
    exit;
}

/**
 * `/todos` エンドポイントを処理します。
 *
 * @param PDO $pdo データベース接続のためのPDOインスタンス
 * @return void
 */
function handleGetTodos(PDO $pdo): void
{
    try {
        // データベースからTodoリストを取得
        $stmt = $pdo->query("SELECT todos.id, todos.title, statuses.name FROM todos JOIN statuses ON todos.status_id = statuses.id;");
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // レスポンスを返却
        echo json_encode(['status' => 'ok', 'data' => $result]);
    } catch (Exception $e) {
        // クエリエラー時のレスポンス
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to get todos',
            'error' => $e->getMessage()
        ]);
    }
    exit;
}

/**
 * `/todos/{id}` エンドポイントを処理します。
 *
 * @param PDO $pdo データベース接続のためのPDOインスタンス
 * @param int $id TodoのID
 * @return void
 */
function handleGetTodoById(PDO $pdo, $id): void
{
    try {
        $stmt = $pdo->prepare("SELECT todos.id, todos.title, statuses.name FROM todos JOIN statuses ON todos.status_id = statuses.id WHERE todos.id = :id");
        $stmt->execute([':id' => $id]);
        $todo = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($todo) {
            http_response_code(200);
            echo json_encode(['status' => 'ok', 'data' => $todo]);
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'Todoが見つかりません']);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

function handleCreateTodo(PDO $pdo): void
{
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!isset($input['title'])) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'titleは必須です']);
            exit;
        }

        $stmt = $pdo->prepare("INSERT INTO todos (title, status_id) VALUES (:title, 1)");
        $stmt->execute([':title' => $input['title']]);
        $newId = $pdo->lastInsertId();

        // 統一したレスポンス構造
        http_response_code(201);
        echo json_encode([
            'status' => 'ok',
            'data' => [
                'id' => $newId,
                'title' => $input['title'],
                'status_id' => 1,
            ],
        ]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

function handleDeleteTodo(PDO $pdo, int $id): void
{
    try {
        // 削除対象を取得
        $stmt = $pdo->prepare("SELECT id, title, status_id FROM todos WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $todo = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$todo) {
            http_response_code(404);
            echo json_encode(['error' => 'Todoが見つかりません']);
            exit;
        }

        // 削除実行
        $stmt = $pdo->prepare("DELETE FROM todos WHERE id = :id");
        $stmt->execute([':id' => $id]);

        http_response_code(200);
        echo json_encode([
            'status' => 'ok',
            'data' => $todo
        ]);
        exit; 
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage()]);
        exit;
    }
}

function handleUpdateTodo(PDO $pdo): void
{
    // クエリパラメータのidを取得
    parse_str($_SERVER['QUERY_STRING'], $query);
    if (!isset($query['id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'id is required']);
        exit;
    }
    $id = (int)$query['id'];
    $input = json_decode(file_get_contents('php://input'), true);

    // 更新処理例（titleやstatusがあれば更新）
    $fields = [];
    $params = [':id' => $id];
    if (isset($input['title'])) {
        $fields[] = 'title = :title';
        $params[':title'] = $input['title'];
    }
    if (isset($input['status'])) {
        // ステータス名からidを取得する処理が必要
        // とりあえずstatus_id=2としとく
        $fields[] = 'status_id = 2';
    }

    if (count($fields) === 0) {
        http_response_code(400);
        echo json_encode(['error' => 'No fields to update']);
        exit;
    }

    $sql = "UPDATE todos SET " . implode(',', $fields) . " WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    // 更新後のTodoを返す簡易版
    echo json_encode(['status' => 'ok', 'data' => ['id' => $id]]);
    exit;
}

/**
 * `/todos/cause-error` エンドポイントを処理します。
 * 意図的に500エラーを発生させます。
 *
 * @param PDO $pdo データベース接続のためのPDOインスタンス
 * @return void
 */
function handleCauseError(PDO $pdo): void
{
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Intentional server error for testing purposes'
    ]);
    exit;
}
