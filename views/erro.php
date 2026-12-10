<?php
    require_once("views/header.php");
    $logged = isset($_SESSION['user-logged']) && $_SESSION['user-logged'];
?>

<section class="container">
    <article class="error-page">
        <div class="error-code">404</div>
        <h1>Página não encontrada</h1>
        <p>O endereço que você abriu não existe ou foi movido.</p>
        <div class="error-actions">
            <a class="button button-secondary" href="javascript:history.back()">Voltar</a>
            <a class="button button-primary" href="<?php echo $logged ? "/painel" : "/"; ?>"><?php echo $logged ? "Ir para o painel" : "Ir para o início"; ?></a>
        </div>
    </article>
</section>

<?php
    require_once("views/footer.php");
?>
