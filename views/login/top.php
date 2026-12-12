<?php
    // Topo das telas fora do sistema (esqueci a senha / nova senha). Defina $title antes.
    $e = function($v){ return htmlspecialchars((string) $v, ENT_QUOTES, "UTF-8"); };
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title><?php echo $title; ?></title>

    <link rel="shortcut icon" href="<?php echo BASE_URL; ?>/assets/media/tool.png" />

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/variables.css"); ?>">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/login.css"); ?>">
</head>
<body class="auth-body">
    <?php if(isset($_SESSION['message']) && !empty($_SESSION['message'])): ?>
        <article id="home-msg" class="alert-msg <?php echo $_SESSION['message']['status'] == "success" ? "success" : "error"; ?>">
            <div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div>
        </article>
    <?php endif; ?>

    <main class="auth">
        <div class="auth-brand">
            <div class="auth-logo"><img src="<?php echo BASE_URL; ?>/assets/media/tool.png" alt="" /></div>
            <h1><?php echo APP_NAME; ?></h1>
        </div>

        <section class="auth-card">
