<?php
    require_once("views/header.php");
?>

<section class="container">
    <article class="title-container">
        <div class="flex justify center title">
            <h1>Editar <?php echo $tableName; ?></h1>
        </div>
    </article>

    <article id="form">
        <form id="form-database" action="<?php echo BASE_URL."/database/update/".$table."/".$item["id"]; ?>" method="POST">
            <?php if($inUse > 0): ?>
                <p class="form-hint">Este valor está em uso em <?php echo $inUse; ?> registro(s). A alteração vale para todos eles.</p>
            <?php endif; ?>

            <label class="label" for="value"><?php echo $tableName; ?></label>
            <input class="input" type="text" id="value" name="value" value="<?php echo htmlspecialchars($value); ?>" required autofocus />

            <div class="flex justify add-button">
                <a class="button button-secondary" href="/database">Cancelar</a>
                <input class="button" type="submit" value="Salvar" />
            </div>
        </form>
    </article>
</section>

<?php
    require_once("views/footer.php");
?>
