<?php
    // Início comum das telas de configuração: título, mensagem e menu lateral. Defina $settingsActive antes.
    require_once("views/header.php");
?>
<section class="container">
    <article class="title-container">
        <div class="flex justify center title">
            <h1>Configurações</h1>
        </div>
    </article>

    <?php if(isset($_SESSION['message']) && !empty($_SESSION['message']) && $_SESSION['message']['status'] == "success"): ?>
        <article id="home-msg" class="alert-msg success">
            <div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div>
        </article>
    <?php elseif(isset($_SESSION['message']) && !empty($_SESSION['message']) && $_SESSION['message']['status'] == "error"): ?>
        <article id="home-msg" class="alert-msg error">
            <div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div>
        </article>
    <?php endif; ?>

    <div class="settings-layout">
        <?php require("views/config/nav.php"); ?>
        <div class="settings-content">
