<?php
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
}
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit;
}

function sendResponse($success, $message = "", $data = null, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data" => $data
    ]);
    exit;
}

try {
    require_once __DIR__ . "/db.php";

    // Your db.php uses $conn, not $pdo.
    if (!isset($conn) || !($conn instanceof PDO)) {
        throw new Exception("Database connection variable $conn is not available. Check db.php.");
    }

    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Create the table automatically if it does not already exist.
    $conn->exec("
        CREATE TABLE IF NOT EXISTS soil_water (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL UNIQUE,
            soil_test_available VARCHAR(10) DEFAULT 'No',
            soil_type VARCHAR(100) DEFAULT '',
            soil_ph DECIMAL(5,2) DEFAULT NULL,
            nitrogen DECIMAL(10,2) DEFAULT NULL,
            phosphorus DECIMAL(10,2) DEFAULT NULL,
            potassium DECIMAL(10,2) DEFAULT NULL,
            organic_carbon DECIMAL(6,3) DEFAULT NULL,
            electrical_conductivity DECIMAL(8,3) DEFAULT NULL,
            water_available VARCHAR(20) DEFAULT '',
            irrigation_source VARCHAR(100) DEFAULT '',
            water_availability VARCHAR(100) DEFAULT '',
            pond_available VARCHAR(10) DEFAULT '',
            electricity VARCHAR(10) DEFAULT '',
            soil_image LONGTEXT DEFAULT NULL,
            soil_image_name VARCHAR(255) DEFAULT '',
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    if ($_SERVER["REQUEST_METHOD"] === "GET") {
        $userId = filter_input(INPUT_GET, "user_id", FILTER_VALIDATE_INT);
        if (!$userId) {
            sendResponse(false, "Valid user_id is required.", null, 400);
        }

        $stmt = $conn->prepare("SELECT * FROM soil_water WHERE user_id = :user_id LIMIT 1");
        $stmt->execute([":user_id" => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            sendResponse(true, "No Soil & Water information saved yet.", null);
        }

        $data = [
            "soilTestAvailable" => $row["soil_test_available"],
            "soilType" => $row["soil_type"],
            "soilPH" => $row["soil_ph"],
            "nitrogen" => $row["nitrogen"],
            "phosphorus" => $row["phosphorus"],
            "potassium" => $row["potassium"],
            "organicCarbon" => $row["organic_carbon"],
            "electricalConductivity" => $row["electrical_conductivity"],
            "waterAvailable" => $row["water_available"],
            "irrigationSource" => $row["irrigation_source"],
            "waterAvailability" => $row["water_availability"],
            "pondAvailable" => $row["pond_available"],
            "electricity" => $row["electricity"],
            "soilImage" => $row["soil_image"],
            "soilImageName" => $row["soil_image_name"],
            "updatedAt" => $row["updated_at"]
        ];
        sendResponse(true, "Soil & Water information loaded successfully.", $data);
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $input = json_decode(file_get_contents("php://input"), true);
        if (!is_array($input)) {
            sendResponse(false, "Invalid JSON request body.", null, 400);
        }

        $userId = filter_var($input["user_id"] ?? null, FILTER_VALIDATE_INT);
        if (!$userId) {
            sendResponse(false, "Valid user_id is required.", null, 400);
        }

        $userCheck = $conn->prepare("SELECT id FROM users WHERE id = :user_id LIMIT 1");
        $userCheck->execute([":user_id" => $userId]);
        if (!$userCheck->fetch(PDO::FETCH_ASSOC)) {
            sendResponse(false, "User account was not found.", null, 404);
        }

        $soilImage = $input["soilImage"] ?? null;
        if ($soilImage !== null && $soilImage !== "" && strlen($soilImage) > 4500000) {
            sendResponse(false, "Soil image is too large. Please upload an image smaller than 3 MB.", null, 400);
        }

        $sql = "
            INSERT INTO soil_water (
                user_id, soil_test_available, soil_type, soil_ph,
                nitrogen, phosphorus, potassium, organic_carbon,
                electrical_conductivity, water_available,
                irrigation_source, water_availability, pond_available,
                electricity, soil_image, soil_image_name
            ) VALUES (
                :user_id, :soil_test_available, :soil_type, :soil_ph,
                :nitrogen, :phosphorus, :potassium, :organic_carbon,
                :electrical_conductivity, :water_available,
                :irrigation_source, :water_availability, :pond_available,
                :electricity, :soil_image, :soil_image_name
            )
            ON DUPLICATE KEY UPDATE
                soil_test_available = VALUES(soil_test_available),
                soil_type = VALUES(soil_type),
                soil_ph = VALUES(soil_ph),
                nitrogen = VALUES(nitrogen),
                phosphorus = VALUES(phosphorus),
                potassium = VALUES(potassium),
                organic_carbon = VALUES(organic_carbon),
                electrical_conductivity = VALUES(electrical_conductivity),
                water_available = VALUES(water_available),
                irrigation_source = VALUES(irrigation_source),
                water_availability = VALUES(water_availability),
                pond_available = VALUES(pond_available),
                electricity = VALUES(electricity),
                soil_image = VALUES(soil_image),
                soil_image_name = VALUES(soil_image_name)
        ";
        $stmt = $conn->prepare($sql);

        $numberOrNull = function ($value) {
            if ($value === null || $value === "") return null;
            return is_numeric($value) ? $value : null;
        };

        $stmt->execute([
            ":user_id" => $userId,
            ":soil_test_available" => $input["soilTestAvailable"] ?? "No",
            ":soil_type" => $input["soilType"] ?? "",
            ":soil_ph" => $numberOrNull($input["soilPH"] ?? null),
            ":nitrogen" => $numberOrNull($input["nitrogen"] ?? null),
            ":phosphorus" => $numberOrNull($input["phosphorus"] ?? null),
            ":potassium" => $numberOrNull($input["potassium"] ?? null),
            ":organic_carbon" => $numberOrNull($input["organicCarbon"] ?? null),
            ":electrical_conductivity" => $numberOrNull($input["electricalConductivity"] ?? null),
            ":water_available" => $input["waterAvailable"] ?? "",
            ":irrigation_source" => $input["irrigationSource"] ?? "",
            ":water_availability" => $input["waterAvailability"] ?? "",
            ":pond_available" => $input["pondAvailable"] ?? "",
            ":electricity" => $input["electricity"] ?? "",
            ":soil_image" => $soilImage,
            ":soil_image_name" => $input["soilImageName"] ?? ""
        ]);

        sendResponse(true, "Soil & Water information saved successfully.", null);
    }

    sendResponse(false, "Method not allowed.", null, 405);

} catch (Throwable $e) {
    error_log("Soil Water API Error: " . $e->getMessage());
    sendResponse(false, "Server error while processing Soil & Water information. Check the PHP error log.", null, 500);
}
?>
