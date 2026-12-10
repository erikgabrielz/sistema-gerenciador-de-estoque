<?php
    require_once __DIR__."/../controllers/desktopController.php";

    $controller = new desktopController();
    $method = new ReflectionMethod("desktopController", "tokenHash");
    $method->setAccessible(true);
    $token = str_repeat("a", 64);
    $expected = hash("sha256", $token);

    foreach([
        ["HTTP_AUTHORIZATION" => "Bearer ".$token],
        ["REDIRECT_HTTP_AUTHORIZATION" => "Bearer ".$token],
        ["HTTP_X_DESKTOP_TOKEN" => $token]
    ] as $serverHeaders){
        $_SERVER = $serverHeaders;
        if($method->invoke($controller) !== $expected){
            fwrite(STDERR, "Token header was not parsed correctly.\n");
            exit(1);
        }
    }

    $deviceMethod = new ReflectionMethod("desktopController", "deviceHash");
    $deviceMethod->setAccessible(true);
    $device = str_repeat("b", 64);
    $_SERVER = ["HTTP_X_DESKTOP_DEVICE" => $device];
    if($deviceMethod->invoke($controller) !== $device){
        fwrite(STDERR, "Device header was not parsed correctly.\n");
        exit(1);
    }

    echo "Desktop token and device headers passed.\n";
?>
