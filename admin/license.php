<?php
// Journal license @ Daniel 15.05.2023 18:36:27 +0300

$contentType = isset($_SERVER["CONTENT_TYPE"]) ? trim($_SERVER["CONTENT_TYPE"]) : "";

if ($contentType === "application/json") {
    $content = trim(file_get_contents("php://input"));
    $decoded = json_decode($content, true);

    if (is_array($decoded)) {
        $data = [
            "status" => "success",
            "data" => [
                "domain" => $decoded["domain"],
                "status" => 1,
                "license_user" => $decoded["license_user"],
                "license_key" => $decoded["license_key"],
                "license_type" => "Regular License",
                "purchase_date" => date("Y-m-d\\TH:i:s.u", strtotime("now")),
                "supported_until" => date("Y-m-d\\TH:i:s.u", strtotime("+1 years")),
                "support_active" => true,
            ],
        ];
        echo json_encode($data);
    }
} else {
    // Send error back to user.
    header("HTTP/1.1 405 Method Not Allowed");
    exit();
}
