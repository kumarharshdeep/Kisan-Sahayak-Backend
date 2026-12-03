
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

header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(204);
    exit;
}

require_once "db.php";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $data = json_decode(file_get_contents("php://input"), true);

    if (!is_array($data)) {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Invalid request data"
        ]);
        exit;
    }

    $user_id = filter_var($data["user_id"] ?? null, FILTER_VALIDATE_INT);
    $farm_name = trim($data["farm_name"] ?? "");
    $state = trim($data["state"] ?? "");
    $district = trim($data["district"] ?? "");
    $village = trim($data["village"] ?? "");
    $land_area = $data["land_area"] ?? null;
    $land_unit = trim($data["land_unit"] ?? "");
    $soil_type = trim($data["soil_type"] ?? "");
    $irrigation_source = trim($data["irrigation_source"] ?? "");

    if (!$user_id || $farm_name === "" || $state === "" || $district === "") {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "User ID, farm name, state and district are required"
        ]);
        exit;
    }

    if (!is_numeric($land_area) || $land_area <= 0) {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Enter a valid land area"
        ]);
        exit;
    }

    try {

        $checkUser = $conn->prepare("SELECT id FROM users WHERE id = ?");
        $checkUser->execute([$user_id]);

        if (!$checkUser->fetch()) {
            http_response_code(404);
            echo json_encode([
                "success" => false,
                "message" => "Farmer not found"
            ]);
            exit;
        }

        $checkFarm = $conn->prepare("SELECT id FROM farms WHERE user_id = ?");
        $checkFarm->execute([$user_id]);

        $existingFarm = $checkFarm->fetch(PDO::FETCH_ASSOC);

        if ($existingFarm) {

            $sql = "UPDATE farms SET
                    farm_name = ?,
                    state = ?,
                    district = ?,
                    village = ?,
                    land_area = ?,
                    land_unit = ?,
                    soil_type = ?,
                    irrigation_source = ?
                    WHERE user_id = ?";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                $farm_name,
                $state,
                $district,
                $village,
                $land_area,
                $land_unit,
                $soil_type,
                $irrigation_source,
                $user_id
            ]);

            $message = "Farm profile updated successfully";

        } else {

            $sql = "INSERT INTO farms (
                    user_id,
                    farm_name,
                    state,
                    district,
                    village,
                    land_area,
                    land_unit,
                    soil_type,
                    irrigation_source
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $stmt = $conn->prepare($sql);

            $stmt->execute([
                $user_id,
                $farm_name,
                $state,
                $district,
                $village,
                $land_area,
                $land_unit,
                $soil_type,
                $irrigation_source
            ]);

            $message = "Farm profile saved successfully";
        }

        echo json_encode([
            "success" => true,
            "message" => $message
        ]);

    } catch (PDOException $e) {

        http_response_code(500);

        echo json_encode([
            "success" => false,
            "message" => "Unable to save farm profile"
        ]);
    }

    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "GET") {

    $user_id = filter_var($_GET["user_id"] ?? null, FILTER_VALIDATE_INT);

    if (!$user_id) {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Valid user ID is required"
        ]);
        exit;
    }

    try {

        $stmt = $conn->prepare(
            "SELECT * FROM farms WHERE user_id = ?"
        );

        $stmt->execute([$user_id]);

        $farm = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$farm) {
            http_response_code(404);
            echo json_encode([
                "success" => false,
                "message" => "Farm profile not found"
            ]);
            exit;
        }

        echo json_encode([
            "success" => true,
            "farm" => $farm
        ]);

    } catch (PDOException $e) {

        http_response_code(500);

        echo json_encode([
            "success" => false,
            "message" => "Unable to fetch farm profile"
        ]);
    }

    exit;
}

http_response_code(405);

echo json_encode([
    "success" => false,
    "message" => "Method not allowed"
]);

?>
