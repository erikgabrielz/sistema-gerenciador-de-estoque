<?php
    require_once("views/header.php");
    $row = $item[0];
?>

<section class="container">
    <article class="title-container client-title">
        <div class="flex justify center title">
            <div>
                <h1>Editar item</h1>
                <p class="subtitle-muted">Atualize os dados, a quantidade ou o valor.</p>
            </div>
            <a class="label-link" href="/">&larr; Voltar para o estoque</a>
        </div>
    </article>

    <div class="client-page">
        <?php
            $action = BASE_URL."/home/update";
            // Ids das opções escolhidas (dois modelos podem ter o mesmo nome)
            $current = $row;
            $current['_ids'] = $raw;
            $isEdit = true;
            require_once("views/home/form.php");
        ?>
    </div>
</section>

<?php
    require_once("views/footer.php");
?>
