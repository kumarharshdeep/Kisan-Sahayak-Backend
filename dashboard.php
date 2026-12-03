
<?php

header("Content-Type: application/json");

$allowed_origins = [
    "http://localhost:5173",
    "http://localhost:5174",
    "http://127.0.0.1:5173",
    "http://127.0.0.1:5174"
];

$origin = $_SERVER["HTTP_ORIGIN"] ?? "";

if (in_array($origin, $allowed_origins)) {
    header("Access-Control-Allow-Origin: " . $origin);
}

header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(204);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Only GET method is allowed"
    ]);
    exit;
}

require_once "db.php";

$user_id = $_GET["user_id"] ?? "";

if (!is_numeric($user_id) || (int)$user_id <= 0) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Valid user ID is required"
    ]);
    exit;
}

try {

    $sql = "SELECT
                users.id,
                users.full_name,
                users.email,
                users.phone,
                farms.farm_name,
                farms.state,
                farms.district,
                farms.village,
                farms.land_area,
                farms.land_unit,
                farms.soil_type,
                farms.irrigation_source
            FROM users
            LEFT JOIN farms ON users.id = farms.user_id
            WHERE users.id = ?
            LIMIT 1";

    $stmt = $conn->prepare($sql);
    $stmt->execute([(int)$user_id]);

    $dashboard = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$dashboard) {
        http_response_code(404);
        echo json_encode([
            "success" => false,
            "message" => "User not found"
        ]);
        exit;
    }

    echo json_encode([
        "success" => true,
        "message" => "Dashboard data fetched successfully",
        "dashboard" => $dashboard
    ]);

} catch (PDOException $e) {

    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Dashboard data fetch failed"
    ]);

}

?>
