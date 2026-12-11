<?php
    require_once("views/header.php");
    $e = function($v){ return htmlspecialchars((string) $v); };
?>
<section class="container finance-page">
    <article class="title-container">
        <div class="flex justify center title wrap">
            <div>
                <h1>Transferir peças</h1>
                <p class="subtitle-muted">Saindo de <strong><?php echo $e($current['name']); ?></strong> (filial atual)</p>
            </div>
            <a class="button button-secondary button-text" href="/">Voltar ao estoque</a>
        </div>
    </article>
    <?php if(isset($_SESSION['message']) && !empty($_SESSION['message'])): ?>
        <article id="home-msg" class="alert-msg <?php echo $_SESSION['message']['status'] == "success" ? "success" : "error"; ?>"><div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div></article>
    <?php endif; ?>

    <form method="POST" action="/filiais/transferirSalvar" id="transfer-form" class="pdv">
        <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>" />
        <input type="hidden" name="items" id="transfer-items" />
        <article class="panel">
            <h2>Peças</h2>
            <select class="input" id="transfer-add">
                <option value="">Adicionar peça desta filial...</option>
                <?php foreach($items as $item): ?><option value="<?php echo $item['id']; ?>"><?php echo $e($item['name']); ?> (tem <?php echo $item['quantity']; ?>)</option><?php endforeach; ?>
            </select>
            <div id="transfer-lines"><p class="empty">Nenhuma peça adicionada.</p></div>
        </article>
        <article class="panel">
            <h2>Destino</h2>
            <label class="label" for="to">Para a filial</label>
            <select class="input" name="to" id="to" required>
                <?php foreach($destinations as $b): ?><option value="<?php echo (int) $b['id']; ?>"><?php echo $e($b['name']); ?></option><?php endforeach; ?>
            </select>
            <label class="label" for="notes">Observação</label>
            <input class="input" name="notes" id="notes" maxlength="200" placeholder="Ex.: levado pelo motoboy" />
            <p class="details-muted">A peça sai do estoque desta filial e entra no da outra, com o mesmo custo e preço de venda. Se a outra filial ainda não tiver esse item, ele é criado.</p>
            <button type="submit" class="button button-primary pdv-submit" id="transfer-submit" disabled>Transferir</button>
        </article>
    </form>

    <div class="finance-grid">
        <article class="panel finance-orders">
            <h2>Últimas transferências</h2>
            <?php if(empty($transfers)): ?><p class="empty">Nenhuma transferência ainda.</p><?php else: ?>
                <ul class="cash-list cash-statement">
                    <?php foreach($transfers as $t): ?>
                        <li>
                            <div class="cash-desc"><strong>#<?php echo (int) $t['id']; ?> · <?php echo $e($t['from_name']); ?> → <?php echo $e($t['to_name']); ?></strong><small><?php echo date("d/m/Y H:i", strtotime($t['created'])); ?> · <?php echo $e($t['user_name']); ?> · <?php echo $e($t['items']); ?><?php echo $t['notes'] ? " · ".$e($t['notes']) : ""; ?></small></div>
                            <div class="cash-amount"><?php echo (int) $t['units']; ?> un.</div><div></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </article>
    </div>
</section>
<script>
document.addEventListener("DOMContentLoaded", () => {
    const ITEMS = <?php echo json_encode($items); ?>;
    const esc = (t) => String(t ?? "").replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const lines = [];
    const box = document.getElementById("transfer-lines");
    const render = () => {
        box.innerHTML = lines.length ? lines.map((l, i) => `
            <div class="pdv-line" style="grid-template-columns: 1fr 90px 30px">
                <div class="pdv-line-name"><strong>${esc(l.name)}</strong><small>tem ${l.max}</small></div>
                <input class="input" type="number" min="1" max="${l.max}" value="${l.quantity}" data-qty="${i}" />
                <button type="button" class="icon-button" data-del="${i}" aria-label="Remover">&times;</button>
            </div>`).join("") : `<p class="empty">Nenhuma peça adicionada.</p>`;
        document.getElementById("transfer-items").value = JSON.stringify(lines.map(l => ({ id: l.id, quantity: l.quantity })));
        document.getElementById("transfer-submit").disabled = !lines.length;
    };
    const add = (id) => {
        const item = ITEMS.find(i => i.id === id);
        if (!item || lines.find(l => l.id === id)) return;
        lines.push({ id, name: item.name, max: item.quantity, quantity: 1 });
        render();
    };
    document.getElementById("transfer-add").addEventListener("change", e => { add(Number(e.target.value)); e.target.value = ""; });
    box.addEventListener("change", e => { if (e.target.dataset.qty !== undefined) { const l = lines[e.target.dataset.qty]; l.quantity = Math.min(l.max, Math.max(1, Number(e.target.value) || 1)); render(); } });
    box.addEventListener("click", e => { const b = e.target.closest("[data-del]"); if (b) { lines.splice(Number(b.dataset.del), 1); render(); } });
    if (typeof $ !== "undefined" && $.fn.select2) $("#transfer-add").select2({ width: "100%" }).on("select2:select", e => { add(Number(e.params.data.id)); $("#transfer-add").val("").trigger("change.select2"); });
    <?php if($preselect): ?>add(<?php echo (int) $preselect; ?>);<?php endif; ?>
    render();
});
</script>
<?php require_once("views/footer.php"); ?>
