<?php
// Kisan Sahayak - Agmarknet mandi prices proxy
// Save as: C:\xampp\htdocs\kisan-sahayak-api\market.php
// Add your data.gov.in API key below. Never put this key in React code.

header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: http://localhost:5174");
header("Vary: Origin");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(204);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Only GET requests are allowed."]);
    exit;
}

$apiKey = "PASTE_YOUR_DATA_GOV_IN_API_KEY_HERE";
$resourceId = "9ef84268-d588-465a-a308-a864a43d0070";

if ($apiKey === "PASTE_YOUR_DATA_GOV_IN_API_KEY_HERE" || trim($apiKey) === "") {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "data.gov.in API key configure nahi hai. market.php mein API key paste karein."
    ]);
    exit;
}

$state = trim($_GET["state"] ?? "");
$district = trim($_GET["district"] ?? "");

$params = [
    "api-key" => $apiKey,
    "format" => "json",
    "limit" => 1000
];

// Agmarknet resource fields are state, district, market, commodity,
// variety, arrival_date, min_price, max_price and modal_price.
if ($state !== "") {
    $params["filters[state]"] = $state;
}
if ($district !== "") {
    $params["filters[district]"] = $district;
}

$url = "https://api.data.gov.in/resource/" . $resourceId . "?" . http_build_query($params);

if (!function_exists("curl_init")) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "PHP cURL extension enabled nahi hai. XAMPP php.ini mein extension=curl enable karein."
    ]);
    exit;
}

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_HTTPHEADER => ["Accept: application/json"],
    CURLOPT_FOLLOWLOCATION => true
]);

$response = curl_exec($ch);
$curlError = curl_error($ch);
$statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($response === false || $statusCode < 200 || $statusCode >= 300) {
    http_response_code(502);
    echo json_encode([
        "success" => false,
        "message" => "Government mandi API se data nahi mil paaya.",
        "details" => $curlError !== "" ? $curlError : ("HTTP " . $statusCode)
    ]);
    exit;
}

$payload = json_decode($response, true);
if (!is_array($payload) || !isset($payload["records"]) || !is_array($payload["records"])) {
    http_response_code(502);
    echo json_encode([
        "success" => false,
        "message" => "Government API ka response expected format mein nahi hai."
    ]);
    exit;
}

$records = [];
foreach ($payload["records"] as $row) {
    $records[] = [
        "state" => $row["state"] ?? "",
        "district" => $row["district"] ?? "",
        "market" => $row["market"] ?? "",
        "commodity" => $row["commodity"] ?? "",
        "variety" => $row["variety"] ?? "",
        "arrival_date" => $row["arrival_date"] ?? "",
        "min_price" => $row["min_price"] ?? null,
        "max_price" => $row["max_price"] ?? null,
        "modal_price" => $row["modal_price"] ?? null
    ];
}

echo json_encode([
    "success" => true,
    "source" => "data.gov.in - Agmarknet",
    "fetched_at" => date("d-m-Y H:i:s"),
    "state_filter" => $state,
    "district_filter" => $district,
    "total_records" => count($records),
    "records" => $records
], JSON_UNESCAPED_UNICODE);
?>
