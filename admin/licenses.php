<?php
// Journal license @ Daniel 15.05.2023 18:36:45 +0300

$contentType = isset($_SERVER["CONTENT_TYPE"]) ? trim($_SERVER["CONTENT_TYPE"]) : "";
if ($contentType === "application/json") {
    $data = [
        "status" => "success",
        "data" => [
            0 => [
                "domain" => $_SERVER["HTTP_HOST"],
                "status" => 1,
            ],
            1 => [
                "domain" => "",
                "status" => 0,
            ],
        ],
    ];
    echo json_encode($data);
} else {
    // Send error back to user.
    header("HTTP/1.1 405 Method Not Allowed");
    exit();
}
