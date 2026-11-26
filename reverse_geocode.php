<?php

session_start();
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

if (!isset($_SESSION["user_id"]) || !in_array(strtolower(trim((string) ($_SESSION["role"] ?? ""))), ["applicant", "user"], true)) {
    http_response_code(401);
    echo json_encode(["error" => "Applicant sign-in is required."]);
    exit;
}

$latitude = filter_input(INPUT_GET, "lat", FILTER_VALIDATE_FLOAT);
$longitude = filter_input(INPUT_GET, "lon", FILTER_VALIDATE_FLOAT);
if ($latitude === false || $latitude === null || $latitude < -90 || $latitude > 90
    || $longitude === false || $longitude === null || $longitude < -180 || $longitude > 180) {
    http_response_code(400);
    echo json_encode(["error" => "A valid latitude and longitude are required."]);
    exit;
}

$query = http_build_query([
    "format" => "jsonv2",
    "lat" => $latitude,
    "lon" => $longitude,
    "zoom" => 18,
    "addressdetails" => 1,
    "accept-language" => "en",
]);
$curl = curl_init("https://nominatim.openstreetmap.org/reverse?" . $query);
curl_setopt_array($curl, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_TIMEOUT => 8,
    CURLOPT_USERAGENT => "BIZEASE-Isabela/1.0",
    CURLOPT_HTTPHEADER => ["Accept: application/json"],
]);
$response = curl_exec($curl);
$status_code = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
curl_close($curl);

if ($response === false || $status_code !== 200) {
    http_response_code(502);
    echo json_encode(["error" => "Address lookup is temporarily unavailable."]);
    exit;
}

$location = json_decode($response, true);
if (!is_array($location) || !isset($location["address"])) {
    http_response_code(404);
    echo json_encode(["error" => "No address could be found for this location."]);
    exit;
}

echo json_encode([
    "display_name" => $location["display_name"] ?? "",
    "address" => $location["address"],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
