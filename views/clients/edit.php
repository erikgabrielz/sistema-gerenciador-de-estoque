<?php
    require_once("views/header.php");
    $c = $client[0];
    $e = function($v){ return htmlspecialchars((string) $v); };
    $phone = preg_replace("/\D/", "", $c['phone']);
    if(strlen($phone) == 10 || strlen($phone) == 11) $phone = "55".$phone;
?>

<section class="container">
    <article class="title-container client-title">
        <div class="flex justify center title">
            <div>
                <h1>Editar cliente</h1>
                <p class="subtitle-muted">Cliente desde <?php echo date("d/m/Y", strtotime($c['created_at'])); ?></p>
            </div>
            <a class="label-link" href="/clientes">&larr; Voltar para clientes</a>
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

    <div class="client-page">
        <article class="settings-card client-summary">
            <div class="avatar"><?php echo $e(mb_strtoupper(mb_substr(trim($c['name']), 0, 1))); ?></div>
            <div class="client-summary-info">
                <h2><?php echo $e($c['name']); ?></h2>
                <p class="form-hint"><?php echo $e($c['phone']); ?></p>
            </div>
            <div class="client-summary-stats">
                <div><span>O.S</span><strong><?php echo $orders_count; ?></strong></div>
                <div><span>Total gasto</span><strong>R$ <?php echo number_format($total_spent, 2, ",", "."); ?></strong></div>
            </div>
            <div class="client-summary-actions">
                <button type="button" class="button button-secondary" onclick="openClientDetails(<?php echo (int) $c['id']; ?>)">Ver histórico</button>
                <?php if($phone): ?>
                    <a class="button button-whatsapp" href="https://wa.me/<?php echo $phone; ?>" target="_blank" rel="noopener">WhatsApp</a>
                <?php endif; ?>
            </div>
        </article>

        <?php
            $action = BASE_URL."/clientes/update/".(int) $c['id'];
            $current = $c;
            $isEdit = true;
            require_once("views/clients/form.php");
        ?>
    </div>
</section>

<?php
    require_once("views/footer.php");
?>
