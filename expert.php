<?php
// Kisan Sahayak - Expert Consultation API
header("Content-Type: application/json; charset=UTF-8");
$allowedOrigins = ["http://localhost:5173", "http://127.0.0.1:5173", "http://localhost:5174", "http://127.0.0.1:5174"];
$origin = $_SERVER["HTTP_ORIGIN"] ?? "";
if (in_array($origin, $allowedOrigins, true)) header("Access-Control-Allow-Origin: " . $origin);
header("Vary: Origin");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") { http_response_code(204); exit; }
require_once "db.php";
function respond($success, $message, $extra = [], $code = 200) {
    http_response_code($code);
    echo json_encode(array_merge(["success" => $success, "message" => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS expert_queries (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        query_code VARCHAR(30) NOT NULL UNIQUE,
        user_id INT NOT NULL,
        crop VARCHAR(100) NOT NULL,
        problem_type VARCHAR(100) NOT NULL,
        description TEXT NOT NULL,
        urgency ENUM('Normal','Important','Urgent') NOT NULL DEFAULT 'Normal',
        expert_id INT NULL,
        expert_name VARCHAR(160) NOT NULL DEFAULT 'Expert will be assigned',
        status ENUM('Pending','In Review','Answered','Closed') NOT NULL DEFAULT 'Pending',
        response TEXT NULL,
        image_name VARCHAR(255) NULL,
        image_path VARCHAR(500) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_expert_user_created (user_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    if ($_SERVER["REQUEST_METHOD"] === "GET") {
        $userId = filter_input(INPUT_GET, "user_id", FILTER_VALIDATE_INT);
        if (!$userId || $userId < 1) respond(false, "A valid user_id is required.", [], 400);
        $stmt = $conn->prepare("SELECT query_code, crop, problem_type, description, urgency, expert_name, status, response, image_name, image_path, created_at FROM expert_queries WHERE user_id = ? ORDER BY created_at DESC, id DESC");
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $queries = array_map(function($row) {
            return [
                "id" => $row["query_code"], "crop" => $row["crop"],
                "problemType" => $row["problem_type"], "description" => $row["description"],
                "urgency" => $row["urgency"], "expert" => $row["expert_name"],
                "status" => $row["status"], "response" => $row["response"] ?? "",
                "imageName" => $row["image_name"] ?? "", "imageUrl" => $row["image_path"] ?? "",
                "createdAt" => date("d M Y, h:i A", strtotime($row["created_at"]))
            ];
        }, $rows);
        respond(true, "Expert queries loaded.", ["queries" => $queries]);
    }

    if ($_SERVER["REQUEST_METHOD"] !== "POST") respond(false, "Method not allowed.", [], 405);
    $userId = filter_var($_POST["user_id"] ?? null, FILTER_VALIDATE_INT);
    $crop = trim($_POST["crop"] ?? "");
    $problemType = trim($_POST["problem_type"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $urgency = $_POST["urgency"] ?? "Normal";
    $expertId = filter_var($_POST["expert_id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["default" => null]]);
    $expertName = trim($_POST["expert_name"] ?? "");
    if (!$userId || $userId < 1) respond(false, "Please log in again. User session is missing.", [], 400);
    if ($crop === "" || $problemType === "" || $description === "") respond(false, "Crop, problem type and description are required.", [], 400);
    if (!in_array($urgency, ["Normal", "Important", "Urgent"], true)) $urgency = "Normal";
    if ($expertName === "") $expertName = "Expert will be assigned";

    // Confirm that the supplied farmer account exists.
    $userCheck = $conn->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
    $userCheck->execute([$userId]);
    if (!$userCheck->fetchColumn()) respond(false, "The logged-in user was not found. Please sign in again.", [], 404);

    $imageName = null; $imagePath = null;
    if (isset($_FILES["image"]) && $_FILES["image"]["error"] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES["image"];
        if ($file["error"] !== UPLOAD_ERR_OK) respond(false, "Image upload failed. Please try again.", [], 400);
        if ($file["size"] > 5 * 1024 * 1024) respond(false, "Image must be 5 MB or smaller.", [], 400);
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file["tmp_name"]);
        $extensions = ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp"];
        if (!isset($extensions[$mime])) respond(false, "Only JPG, PNG and WEBP images are allowed.", [], 400);
        $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . "uploads" . DIRECTORY_SEPARATOR . "expert";
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) respond(false, "Unable to create image upload directory.", [], 500);
        $safeName = bin2hex(random_bytes(16)) . "." . $extensions[$mime];
        if (!move_uploaded_file($file["tmp_name"], $uploadDir . DIRECTORY_SEPARATOR . $safeName)) respond(false, "Unable to save the uploaded image.", [], 500);
        $imageName = basename($file["name"]);
        $imagePath = "uploads/expert/" . $safeName;
    }

    $queryCode = "KSQ-" . strtoupper(bin2hex(random_bytes(4)));
    $status = $expertName === "Expert will be assigned" ? "Pending" : "In Review";
    $insert = $conn->prepare("INSERT INTO expert_queries (query_code, user_id, crop, problem_type, description, urgency, expert_id, expert_name, status, image_name, image_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $insert->execute([$queryCode, $userId, $crop, $problemType, $description, $urgency, $expertId ?: null, $expertName, $status, $imageName, $imagePath]);
    respond(true, "Your expert request has been submitted successfully.", ["query_id" => $queryCode]);
} catch (PDOException $e) {
    error_log("Expert API database error: " . $e->getMessage());
    respond(false, "Database error while processing your expert request. Check that the database connection is working.", [], 500);
} catch (Throwable $e) {
    error_log("Expert API error: " . $e->getMessage());
    respond(false, "Unable to process the expert request right now.", [], 500);
}
?>
