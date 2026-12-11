<?php require("views/admin/top.php"); ?>
    <article class="finance-period">
        <div class="status-filter flex wrap">
            <a class="chip <?php echo !$filter ? "active" : ""; ?>" href="/admin/faturas">Todas</a>
            <a class="chip <?php echo $filter == "aberta" ? "active" : ""; ?>" href="/admin/faturas?situacao=aberta">Em aberto</a>
            <a class="chip <?php echo $filter == "paga" ? "active" : ""; ?>" href="/admin/faturas?situacao=paga">Pagas</a>
            <a class="chip <?php echo $filter == "cancelada" ? "active" : ""; ?>" href="/admin/faturas?situacao=cancelada">Canceladas</a>
        </div>
        <form method="POST" action="/admin/gerar"><?php echo $csrf; ?><button class="button button-secondary" type="submit">Gerar faturas do mês</button></form>
    </article>
    <div class="finance-grid">
        <article class="panel finance-orders">
            <?php $invoicesBack = "/admin/faturas".($filter ? "?situacao=".$filter : ""); require("views/admin/invoice_table.php"); ?>
            <p class="details-muted">As faturas do mês são geradas sozinhas a partir do dia de cobrança (ao abrir este painel ou pelo script diário). Ativações geram fatura na hora.</p>
        </article>
    </div>
</section>
<?php require_once("views/footer.php"); ?>
