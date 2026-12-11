// PDV: busca, carrinho, desconto e pagamento
document.addEventListener("DOMContentLoaded", () => {
    if (typeof PDV === "undefined") return;
    const brl = (v) => Number(v || 0).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
    const esc = (t) => String(t ?? "").replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const norm = (t) => String(t).normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase();

    const search = document.getElementById("pdv-search");
    const results = document.getElementById("pdv-results");
    const lines = document.getElementById("pdv-lines");
    const cart = [];

    const discountValue = document.getElementById("pdv-discount-value");
    const discountType = document.getElementById("pdv-discount-type");

    const subtotal = () => cart.reduce((s, l) => s + l.quantity * l.price, 0);
    const discount = () => {
        const sub = subtotal();
        const raw = discountValue.value.replace(",", ".").replace(/[^0-9.]/g, "");
        const value = Number(raw || 0);
        const d = discountType.value === "pct" ? sub * Math.min(100, value) / 100 : value;
        return Math.round(Math.min(sub, Math.max(0, d)) * 100) / 100;
    };
    const total = () => Math.round((subtotal() - discount()) * 100) / 100;

    const widget = paymentLines(document.getElementById("pdv-pay"), { getTotal: total, onChange: () => updateButton() });

    function updateButton() {
        const ok = cart.length > 0 && Math.abs(widget.total() - total()) < 0.005;
        document.getElementById("pdv-submit").disabled = !ok;
    }

    const renderResults = () => {
        const terms = norm(search.value).split(" ").filter(Boolean);
        const list = PDV.items.filter(item => terms.every(t => norm(item.name + " " + item.detail).includes(t))).slice(0, 40);
        results.innerHTML = list.length ? list.map(item => `
            <button type="button" class="pdv-item ${item.quantity <= 0 ? "out" : ""}" data-id="${item.id}" ${item.quantity <= 0 ? "disabled" : ""}>
                <span><strong>${esc(item.name)}</strong><small>${esc(item.detail)}</small></span>
                <span class="pdv-item-side"><strong>${brl(item.price)}</strong><small>${item.quantity > 0 ? item.quantity + " em estoque" : "sem estoque"}${item.has_price ? "" : " · sem preço de venda"}</small></span>
            </button>`).join("") : `<p class="empty">Nada encontrado.</p>`;
    };

    const add = (id) => {
        const item = PDV.items.find(i => i.id === id);
        if (!item || item.quantity <= 0) return;
        const line = cart.find(l => l.id === id);
        if (line) {
            if (line.quantity >= item.quantity) { showToast(`Só tem ${item.quantity} em estoque.`, "error"); return; }
            line.quantity++;
        } else {
            cart.push({ id, name: item.name, detail: item.detail, price: item.price, quantity: 1, max: item.quantity });
        }
        render();
    };

    function render() {
        lines.innerHTML = cart.length ? cart.map((l, i) => `
            <div class="pdv-line">
                <div class="pdv-line-name"><strong>${esc(l.name)}</strong><small>${esc(l.detail)}</small></div>
                <div class="pdv-qty">
                    <button type="button" data-dec="${i}" aria-label="Menos">−</button>
                    <span>${l.quantity}</span>
                    <button type="button" data-inc="${i}" aria-label="Mais">+</button>
                </div>
                <input class="input pdv-price" data-price="${i}" value="${brl(l.price)}" inputmode="numeric" title="Preço unitário (dá para mudar)" />
                <strong class="pdv-line-total">${brl(l.price * l.quantity)}</strong>
                <button type="button" class="icon-button" data-del="${i}" aria-label="Remover">&times;</button>
            </div>`).join("") : `<p class="empty">Busque um item e clique para adicionar.</p>`;

        document.getElementById("pdv-subtotal").textContent = brl(subtotal());
        document.getElementById("pdv-discount-show").textContent = "− " + brl(discount());
        document.getElementById("pdv-total").textContent = brl(total());
        document.getElementById("pdv-discount").value = Math.round(discount() * 100);
        document.getElementById("pdv-items").value = JSON.stringify(cart.map(l => ({ id: l.id, quantity: l.quantity, price: l.price })));

        // Uma forma só: acompanha o total
        const amounts = document.querySelectorAll("#pdv-pay .pay-amount");
        if (amounts.length === 1) amounts[0].value = total() > 0 ? brl(total()) : "";
        widget.refresh();
        updateButton();
    }

    lines.addEventListener("click", (e) => {
        const t = e.target.closest("button");
        if (!t) return;
        if (t.dataset.inc) { const l = cart[t.dataset.inc]; if (l.quantity < l.max) l.quantity++; else showToast(`Só tem ${l.max} em estoque.`, "error"); }
        if (t.dataset.dec) { const l = cart[t.dataset.dec]; l.quantity = Math.max(1, l.quantity - 1); }
        if (t.dataset.del) cart.splice(Number(t.dataset.del), 1);
        render();
    });
    lines.addEventListener("change", (e) => {
        if (e.target.dataset.price === undefined) return;
        cart[e.target.dataset.price].price = Number(e.target.value.replace(/\D/g, "") || 0) / 100;
        render();
    });
    lines.addEventListener("input", (e) => {
        if (e.target.dataset.price === undefined) return;
        const d = e.target.value.replace(/\D/g, "").replace(/^0+/, "");
        e.target.value = d ? brl(Number(d) / 100) : "";
    });

    results.addEventListener("click", (e) => {
        const b = e.target.closest(".pdv-item");
        if (b) add(Number(b.dataset.id));
    });
    search.addEventListener("input", renderResults);
    search.addEventListener("keydown", (e) => {
        if (e.key === "Enter") { e.preventDefault(); const first = results.querySelector(".pdv-item:not([disabled])"); if (first) add(Number(first.dataset.id)); }
    });
    [discountValue, discountType].forEach(el => el.addEventListener("input", render));
    document.getElementById("pdv-clear").addEventListener("click", () => { cart.length = 0; render(); });

    document.getElementById("pdv-form").addEventListener("submit", (e) => {
        if (!cart.length) { e.preventDefault(); showToast("Carrinho vazio.", "error"); return; }
        if (Math.abs(widget.total() - total()) > 0.005) { e.preventDefault(); showToast("O pagamento precisa fechar com o total.", "error"); }
    });

    document.querySelectorAll(".pdv-cancel").forEach(b => b.addEventListener("click", () => {
        const modal = openModal({
            title: `Cancelar venda #${b.dataset.id}`,
            html: `
            <form method="POST" action="${BASE_URL}/caixa/cancelarVenda/${b.dataset.id}">
                <input type="hidden" name="csrf_token" value="${esc(PDV.csrf)}" />
                <p>Os itens voltam para o estoque e o pagamento de ${esc(b.dataset.total)} é estornado.</p>
                <label class="label" for="cancel-reason">Motivo</label>
                <input class="input" id="cancel-reason" name="reason" maxlength="200" required placeholder="Ex.: cliente desistiu, produto com defeito" />
                <div class="modal-actions"><button type="submit" class="button button-danger">Cancelar venda</button></div>
            </form>`
        });
    }));

    if (typeof $ !== "undefined" && $.fn.select2) $("#pdv-client").select2({ width: "100%" });

    renderResults();
    if (PDV.preselect) add(PDV.preselect);
    render();
    search.focus();
});
