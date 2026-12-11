<?php
    require_once("views/header.php");
    $e = function($v){ return htmlspecialchars((string) $v); };
?>
<section class="container finance-page">
    <article class="title-container">
        <div class="flex justify center title wrap">
            <div>
                <h1>Registrar compra</h1>
                <p class="subtitle-muted">Soma no estoque, atualiza o custo médio e lança a despesa no fluxo de caixa</p>
            </div>
            <a class="button button-secondary button-text" href="/compras">Voltar</a>
        </div>
    </article>

    <?php if(isset($_SESSION['message']) && !empty($_SESSION['message'])): ?>
        <article id="home-msg" class="alert-msg <?php echo $_SESSION['message']['status'] == "success" ? "success" : "error"; ?>"><div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div></article>
    <?php endif; ?>

    <form method="POST" action="/compras/salvar" id="purchase-form" class="pdv">
        <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>" />
        <input type="hidden" name="items" id="purchase-items" />

        <article class="panel">
            <h2>Itens</h2>
            <select class="input" id="purchase-add">
                <option value="">Adicionar item do estoque...</option>
                <?php foreach($items as $item): ?>
                    <option value="<?php echo $item['id']; ?>"><?php echo $e($item['name']); ?> (tem <?php echo $item['quantity']; ?>)</option>
                <?php endforeach; ?>
            </select>
            <p class="details-muted">Peça nova que ainda não existe? Cadastre primeiro em <a href="/home/add" style="color:#93c5fd">Estoque &gt; Adicionar</a> com quantidade 0.</p>
            <div id="purchase-lines"><p class="empty">Nenhum item adicionado.</p></div>
            <div class="pay-totals"><div class="total"><span>Total da compra</span><strong id="purchase-total">R$ 0,00</strong></div></div>
        </article>

        <article class="panel">
            <h2>Dados da compra</h2>
            <label class="label" for="supplier">Fornecedor</label>
            <select class="input" name="supplier" id="supplier">
                <option value="">Não informar</option>
                <?php foreach($suppliers as $s): ?><option value="<?php echo (int) $s['id']; ?>"><?php echo $e($s['value']); ?></option><?php endforeach; ?>
            </select>
            <div class="cash-two">
                <div>
                    <label class="label" for="invoice">Nº da nota / pedido</label>
                    <input class="input" name="invoice" id="invoice" maxlength="60" />
                </div>
                <div>
                    <label class="label" for="date">Data da compra</label>
                    <input class="input input-date" type="date" name="date" id="date" value="<?php echo date("Y-m-d"); ?>" max="<?php echo date("Y-m-d"); ?>" />
                </div>
            </div>

            <label class="switch-row">
                <span><strong>Já foi pago</strong><small>Desmarque se for pagar depois (boleto, fiado com o fornecedor).</small></span>
                <input type="checkbox" class="switch" name="paid" id="purchase-paid" value="1" checked />
            </label>
            <div class="cash-two">
                <div id="purchase-method-box">
                    <label class="label" for="method">Forma de pagamento</label>
                    <select class="input" name="method" id="method">
                        <?php foreach(CashFlow::METHODS as $k => $l): ?><option value="<?php echo $k; ?>" <?php echo $k == "pix" ? "selected" : ""; ?>><?php echo $l; ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div id="purchase-due-box" hidden>
                    <label class="label" for="due_date">Vencimento</label>
                    <input class="input input-date" type="date" name="due_date" id="due_date" value="<?php echo date("Y-m-d", strtotime("+28 days")); ?>" />
                </div>
            </div>

            <label class="label" for="notes">Observação</label>
            <input class="input" name="notes" id="notes" maxlength="200" />

            <button type="submit" class="button button-primary pdv-submit" id="purchase-submit" disabled>Registrar compra</button>
        </article>
    </form>
</section>

<script>
document.addEventListener("DOMContentLoaded", () => {
    const ITEMS = <?php echo json_encode($items); ?>;
    const PRESELECT = <?php echo json_encode($preselect); ?>;
    const brl = (v) => Number(v || 0).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
    const esc = (t) => String(t ?? "").replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const lines = [];
    const box = document.getElementById("purchase-lines");

    const render = () => {
        box.innerHTML = lines.length ? lines.map((l, i) => {
            const next = l.stock > 0 ? (l.stock * l.oldCost + l.quantity * l.cost) / (l.stock + l.quantity) : l.cost;
            return `
            <div class="pdv-line purchase-line">
                <div class="pdv-line-name"><strong>${esc(l.name)}</strong><small>tem ${l.stock} · custo atual ${brl(l.oldCost)} → médio ${brl(next)}</small></div>
                <input class="input" type="number" min="1" max="10000" value="${l.quantity}" data-qty="${i}" title="Quantidade" />
                <input class="input" inputmode="numeric" value="${brl(l.cost)}" data-cost="${i}" title="Custo unitário" />
                <strong class="pdv-line-total">${brl(l.cost * l.quantity)}</strong>
                <button type="button" class="icon-button" data-del="${i}" aria-label="Remover">&times;</button>
            </div>`;
        }).join("") : `<p class="empty">Nenhum item adicionado.</p>`;
        const total = lines.reduce((s, l) => s + l.cost * l.quantity, 0);
        document.getElementById("purchase-total").textContent = brl(total);
        document.getElementById("purchase-items").value = JSON.stringify(lines.map(l => ({ id: l.id, quantity: l.quantity, cost: l.cost })));
        document.getElementById("purchase-submit").disabled = !lines.length;
    };

    const add = (id, quantity = 1) => {
        const item = ITEMS.find(i => i.id === id);
        if (!item || lines.find(l => l.id === id)) return;
        lines.push({ id, name: item.name, stock: Math.max(0, item.quantity), oldCost: item.cost, cost: item.cost, quantity });
        if (lines.length === 1 && item.supplier) document.getElementById("supplier").value = String(item.supplier);
        render();
    };

    document.getElementById("purchase-add").addEventListener("change", (e) => { add(Number(e.target.value)); e.target.value = ""; });
    box.addEventListener("change", (e) => {
        if (e.target.dataset.qty !== undefined) lines[e.target.dataset.qty].quantity = Math.max(1, Number(e.target.value) || 1);
        if (e.target.dataset.cost !== undefined) lines[e.target.dataset.cost].cost = Number(e.target.value.replace(/\D/g, "") || 0) / 100;
        render();
    });
    box.addEventListener("input", (e) => {
        if (e.target.dataset.cost === undefined) return;
        const d = e.target.value.replace(/\D/g, "").replace(/^0+/, "");
        e.target.value = d ? brl(Number(d) / 100) : "";
    });
    box.addEventListener("click", (e) => { const b = e.target.closest("[data-del]"); if (b) { lines.splice(Number(b.dataset.del), 1); render(); } });

    const paid = document.getElementById("purchase-paid");
    const toggle = () => {
        document.getElementById("purchase-method-box").hidden = !paid.checked;
        document.getElementById("purchase-due-box").hidden = paid.checked;
    };
    paid.addEventListener("change", toggle);
    toggle();
    if (typeof $ !== "undefined" && $.fn.select2) $("#purchase-add").select2({ width: "100%" }).on("select2:select", (e) => { add(Number(e.params.data.id)); $("#purchase-add").val("").trigger("change.select2"); });

    PRESELECT.forEach(p => add(p.id, p.quantity));
    render();
});
</script>
<?php require_once("views/footer.php"); ?>
