<?php
    require_once("views/header.php");
?>

<section class="container">
    <article class="title-container client-title order-title">
        <div class="flex justify center title">
            <div>
                <h1>Nova ordem de serviço</h1>
                <p class="subtitle-muted">Campos com * são obrigatórios.</p>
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

    <?php
        $action = BASE_URL."/servicos/addOrder";
        $submitText = "Cadastrar O.S";
        require_once("views/orders/form.php");
    ?>
</section>

<?php
    require_once("views/footer.php");
?>
