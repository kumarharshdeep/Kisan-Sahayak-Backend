<?php
declare(strict_types=1);

/*
 * Kisan Sahayak - Finance Transactions API
 * Uses the existing db.php PDO connection: $conn
 */

header("Content-Type: application/json; charset=UTF-8");

$allowed_origins = [
    "http://localhost:5173",
    "http://localhost:5174",
    "http://127.0.0.1:5173",
    "http://127.0.0.1:5174"
];

$origin = $_SERVER["HTTP_ORIGIN"] ?? "";
if (in_array($origin, $allowed_origins, true)) {
    header("Access-Control-Allow-Origin: " . $origin);
    header("Vary: Origin");
}

header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

function sendJson(int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(204);
    exit;
}

require_once __DIR__ . "/db.php";

if (!isset($conn) || !($conn instanceof PDO)) {
    sendJson(500, ["success" => false, "message" => "Database connection is not available. Check db.php."]);
}

try {
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Create the table safely if it does not exist.
    $conn->exec("
        CREATE TABLE IF NOT EXISTS finance_transactions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            type ENUM('income', 'expense') NOT NULL,
            category VARCHAR(80) NOT NULL,
            description VARCHAR(255) NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            transaction_date DATE NOT NULL,
            crop VARCHAR(100) DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_finance_user_date (user_id, transaction_date),
            CONSTRAINT fk_finance_user
                FOREIGN KEY (user_id) REFERENCES users(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $method = $_SERVER["REQUEST_METHOD"];
    $input = json_decode(file_get_contents("php://input"), true);
    if (!is_array($input)) {
        $input = [];
    }

    if ($method === "GET") {
        $userId = filter_var($_GET["user_id"] ?? null, FILTER_VALIDATE_INT);
        if (!$userId || $userId < 1) {
            sendJson(400, ["success" => false, "message" => "A valid user_id is required."]);
        }

        $stmt = $conn->prepare("
            SELECT id, type, category, description, amount,
                   DATE_FORMAT(transaction_date, '%Y-%m-%d') AS date,
                   crop, created_at, updated_at
            FROM finance_transactions
            WHERE user_id = :user_id
            ORDER BY transaction_date DESC, id DESC
        ");
        $stmt->execute([":user_id" => $userId]);
        sendJson(200, [
            "success" => true,
            "message" => "Finance records loaded successfully.",
            "data" => $stmt->fetchAll(PDO::FETCH_ASSOC)
        ]);
    }

    if ($method === "POST") {
        $userId = filter_var($input["user_id"] ?? null, FILTER_VALIDATE_INT);
        $type = $input["type"] ?? "";
        $category = trim((string)($input["category"] ?? ""));
        $description = trim((string)($input["description"] ?? ""));
        $amount = filter_var($input["amount"] ?? null, FILTER_VALIDATE_FLOAT);
        $date = $input["date"] ?? "";
        $crop = trim((string)($input["crop"] ?? ""));

        if (!$userId || $userId < 1 || !in_array($type, ["income", "expense"], true)
            || $category === "" || $description === "" || $amount === false
            || $amount <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$date)) {
            sendJson(422, ["success" => false, "message" => "Please provide valid transaction details."]);
        }

        $stmt = $conn->prepare("
            INSERT INTO finance_transactions
                (user_id, type, category, description, amount, transaction_date, crop)
            VALUES
                (:user_id, :type, :category, :description, :amount, :transaction_date, :crop)
        ");
        $stmt->execute([
            ":user_id" => $userId,
            ":type" => $type,
            ":category" => $category,
            ":description" => $description,
            ":amount" => $amount,
            ":transaction_date" => $date,
            ":crop" => $crop
        ]);

        $id = (int)$conn->lastInsertId();
        sendJson(201, [
            "success" => true,
            "message" => "Transaction saved successfully.",
            "data" => [
                "id" => $id,
                "type" => $type,
                "category" => $category,
                "description" => $description,
                "amount" => number_format((float)$amount, 2, ".", ""),
                "date" => $date,
                "crop" => $crop
            ]
        ]);
    }

    if ($method === "PUT") {
        $userId = filter_var($input["user_id"] ?? null, FILTER_VALIDATE_INT);
        $id = filter_var($input["id"] ?? null, FILTER_VALIDATE_INT);
        $type = $input["type"] ?? "";
        $category = trim((string)($input["category"] ?? ""));
        $description = trim((string)($input["description"] ?? ""));
        $amount = filter_var($input["amount"] ?? null, FILTER_VALIDATE_FLOAT);
        $date = $input["date"] ?? "";
        $crop = trim((string)($input["crop"] ?? ""));

        if (!$userId || $userId < 1 || !$id || $id < 1
            || !in_array($type, ["income", "expense"], true)
            || $category === "" || $description === "" || $amount === false
            || $amount <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$date)) {
            sendJson(422, ["success" => false, "message" => "Please provide valid transaction details for update."]);
        }

        $stmt = $conn->prepare("
            UPDATE finance_transactions
            SET type = :type, category = :category, description = :description,
                amount = :amount, transaction_date = :transaction_date, crop = :crop
            WHERE id = :id AND user_id = :user_id
        ");
        $stmt->execute([
            ":type" => $type,
            ":category" => $category,
            ":description" => $description,
            ":amount" => $amount,
            ":transaction_date" => $date,
            ":crop" => $crop,
            ":id" => $id,
            ":user_id" => $userId
        ]);

        if ($stmt->rowCount() === 0) {
            $check = $conn->prepare("SELECT id FROM finance_transactions WHERE id = :id AND user_id = :user_id");
            $check->execute([":id" => $id, ":user_id" => $userId]);
            if (!$check->fetch()) {
                sendJson(404, ["success" => false, "message" => "Transaction not found for this user."]);
            }
        }

        sendJson(200, ["success" => true, "message" => "Transaction updated successfully."]);
    }

    if ($method === "DELETE") {
        $userId = filter_var($_GET["user_id"] ?? null, FILTER_VALIDATE_INT);
        $id = isset($_GET["id"]) ? filter_var($_GET["id"], FILTER_VALIDATE_INT) : null;

        if (!$userId || $userId < 1) {
            sendJson(400, ["success" => false, "message" => "A valid user_id is required."]);
        }

        if ($id !== null && $id !== false) {
            $stmt = $conn->prepare("DELETE FROM finance_transactions WHERE id = :id AND user_id = :user_id");
            $stmt->execute([":id" => $id, ":user_id" => $userId]);
            if ($stmt->rowCount() === 0) {
                sendJson(404, ["success" => false, "message" => "Transaction not found for this user."]);
            }
            sendJson(200, ["success" => true, "message" => "Transaction deleted successfully."]);
        }

        $stmt = $conn->prepare("DELETE FROM finance_transactions WHERE user_id = :user_id");
        $stmt->execute([":user_id" => $userId]);
        sendJson(200, ["success" => true, "message" => "All finance records deleted successfully."]);
    }

    sendJson(405, ["success" => false, "message" => "Method not allowed."]);
} catch (PDOException $error) {
    error_log("Finance API database error: " . $error->getMessage());
    sendJson(500, ["success" => false, "message" => "A database error occurred while processing finance records."]);
} catch (Throwable $error) {
    error_log("Finance API error: " . $error->getMessage());
    sendJson(500, ["success" => false, "message" => "An unexpected server error occurred."]);
}
?>
