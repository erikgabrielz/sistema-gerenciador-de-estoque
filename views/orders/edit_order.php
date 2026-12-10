<?php
    require_once("views/header.php");
?>

<section class="container">
    <article class="title-container client-title order-title">
        <div class="flex justify center title">
            <div>
                <h1>Editar O.S #<?php echo $order[0]['id']; ?> <span class="badge badge-<?php echo $order[0]['status']; ?>"><?php echo ORDER_STATUS[$order[0]['status']]; ?></span></h1>
                <p class="subtitle-muted"><?php echo htmlspecialchars($order[0]['name']." · ".$order[0]['model']); ?></p>
            </div>
            <a class="label-link" href="/servicos">&larr; Voltar para serviços</a>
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

    <?php if(!empty($order[0]['warranty_of'])): ?>
        <?php
            $result = $order[0]['warranty_result'];
            $labels = ["analise" => "Em análise", "coberta" => "Coberta pela garantia (sem cobrança)", "negada" => "Não coberta"];
        ?>
        <article class="warranty-strip warranty-<?php echo htmlspecialchars($result); ?>">
            <div>
                <strong>Retorno <?php echo $result == "negada" && strpos($order[0]['warranty_note'], "vencida") !== false ? "fora da garantia" : "em garantia"; ?> da <button type="button" class="link-button" onclick="openOrderDetails(<?php echo (int) $order[0]['warranty_of']; ?>)">O.S #<?php echo (int) $order[0]['warranty_of']; ?></button></strong>
                <span><?php echo isset($labels[$result]) ? $labels[$result] : ""; ?><?php echo $order[0]['warranty_note'] !== "" ? " · ".htmlspecialchars($order[0]['warranty_note']) : ""; ?></span>
            </div>
            <?php if($result == "analise"): ?>
                <button type="button" class="button button-primary" onclick="openWarrantyDecision(<?php echo (int) $order[0]['id']; ?>)">Registrar análise</button>
            <?php endif; ?>
        </article>
    <?php endif; ?>

    <?php
        $current = $order[0];
        $action = BASE_URL."/servicos/update/".$order[0]['id'];
        $submitText = "Salvar alterações";
        require_once("views/orders/form.php");
    ?>
</section>

<?php
    require_once("views/footer.php");
?>
