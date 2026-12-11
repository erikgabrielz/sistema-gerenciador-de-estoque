<?php
    require_once("views/header.php");
?>

<section class="container">
    <article class="title-container">
        <div class="flex justify center title">
            <h1>Editar O.S #<?php echo $order[0]['id']; ?></h1>
            <span class="badge badge-<?php echo $order[0]['status']; ?>"><?php echo ORDER_STATUS[$order[0]['status']]; ?></span>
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
        $current = $order[0];
        $action = BASE_URL."/servicos/update/".$order[0]['id'];
        $submitText = "Salvar alterações";
        require_once("views/orders/form.php");
    ?>
</section>

<?php
    require_once("views/footer.php");
?>
