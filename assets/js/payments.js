// Pagamentos: linhas de forma de pagamento (usadas na entrega da O.S, no pagamento avulso e no PDV)
const PAYMENT_METHODS = {
    pix: "Pix", dinheiro: "Dinheiro", debito: "Cartão de débito", credito: "Cartão de crédito",
    transferencia: "Transferência", boleto: "Boleto", outro: "Outro"
};

const payMoney = (value) => Number(value || 0).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
const payCents = (text) => Number(String(text || "").replace(/\D/g, "") || 0) / 100;

// Cria o bloco de pagamento dentro de `container`. getTotal() = quanto falta pagar.
// Retorna { total(): soma informada, refresh() }
function paymentLines(container, { getTotal, prefix = "pay", allowOpen = false, onChange = null } = {}) {
    container.innerHTML = `
        <div class="pay-lines"></div>
        <button type="button" class="link-button pay-add">+ Dividir em outra forma</button>
        <div class="pay-summary">
            <div><span>Falta pagar</span><strong data-due></strong></div>
            <div><span>Informado</span><strong data-given></strong></div>
            <div data-change-row hidden><span>Troco</span><strong data-change></strong></div>
            <div data-left-row hidden><span>Fica a receber</span><strong class="negative" data-left></strong></div>
        </div>
        ${allowOpen ? `<label class="switch-row pay-open"><span><strong>O cliente vai pagar depois</strong><small>Entrega agora e o restante fica em "a receber".</small></span><input type="checkbox" class="switch" name="leave_open" value="1" /></label>` : ""}`;

    const list = container.querySelector(".pay-lines");

    const addLine = (method = "pix", amount = 0) => {
        const row = document.createElement("div");
        row.className = "pay-line";
        row.innerHTML = `
            <select class="input" name="${prefix}_method[]">${Object.entries(PAYMENT_METHODS).map(([k, l]) => `<option value="${k}" ${k === method ? "selected" : ""}>${l}</option>`).join("")}</select>
            <input class="input pay-amount" name="${prefix}_amount[]" inputmode="numeric" placeholder="R$ 0,00" value="${amount > 0 ? payMoney(amount) : ""}" />
            <select class="input pay-installments" name="${prefix}_installments[]" title="Parcelas">${Array.from({ length: 12 }, (_, i) => `<option value="${i + 1}">${i + 1}x</option>`).join("")}</select>
            <input class="input pay-cash" inputmode="numeric" placeholder="Recebido em dinheiro" title="Quanto o cliente entregou (para calcular o troco)" />
            <button type="button" class="icon-button pay-remove" title="Remover" aria-label="Remover">&times;</button>`;
        list.appendChild(row);

        const amountInput = row.querySelector(".pay-amount");
        const cashInput = row.querySelector(".pay-cash");
        [amountInput, cashInput].forEach(input => input.addEventListener("input", () => {
            const digits = input.value.replace(/\D/g, "").replace(/^0+/, "");
            input.value = digits ? payMoney(Number(digits) / 100) : "";
            refresh();
        }));
        row.querySelector("select").addEventListener("change", refresh);
        row.querySelector(".pay-remove").addEventListener("click", () => { row.remove(); refresh(); });
        refresh();
        return row;
    };

    const total = () => [...list.querySelectorAll(".pay-amount")].reduce((sum, input) => sum + payCents(input.value), 0);

    function refresh() {
        const due = getTotal();
        const given = total();
        let change = 0;

        list.querySelectorAll(".pay-line").forEach((row, index) => {
            const method = row.querySelector("select").value;
            row.querySelector(".pay-installments").hidden = method !== "credito";
            row.querySelector(".pay-cash").hidden = method !== "dinheiro";
            row.querySelector(".pay-remove").hidden = list.children.length === 1;
            if (method === "dinheiro") {
                const handed = payCents(row.querySelector(".pay-cash").value);
                const value = payCents(row.querySelector(".pay-amount").value);
                if (handed > value) change += handed - value;
            }
        });

        container.querySelector("[data-due]").textContent = payMoney(due);
        container.querySelector("[data-given]").textContent = payMoney(given);
        container.querySelector("[data-change-row]").hidden = change <= 0;
        container.querySelector("[data-change]").textContent = payMoney(change);
        const left = Math.round((due - given) * 100) / 100;
        container.querySelector("[data-left-row]").hidden = left <= 0;
        container.querySelector("[data-left]").textContent = payMoney(left);
        if (onChange) onChange({ due, given, left });
    }

    container.querySelector(".pay-add").addEventListener("click", () => {
        const left = Math.max(0, Math.round((getTotal() - total()) * 100) / 100);
        addLine("dinheiro", left).querySelector(".pay-amount").focus();
    });

    addLine("pix", getTotal());
    return { total, refresh, container };
}

// Entregar a O.S recebendo o que falta
function openDelivery(id) {
    const modal = openModal({ title: `Entregar O.S #${id}`, html: modalUtils.loading() });

    fetch(`${BASE_URL}/servicos/detalhes/${id}`, { cache: "no-store" }).then(r => r.json()).then(data => {
        if (!data.found) { modal.body.innerHTML = `<p class="empty">O.S não encontrada.</p>`; return; }
        const o = data.order;
        const balance = Number(data.balance);
        const paid = Number(o.paid);

        modal.body.innerHTML = `
            <form method="POST" action="${BASE_URL}/servicos/entregar/${id}" class="pay-form">
                <p><strong>${modalUtils.escape(o.name)}</strong> · ${modalUtils.escape(o.model)}<br><small class="details-muted">${modalUtils.escape(o.service)}</small></p>
                <div class="pay-totals">
                    <div><span>Valor da O.S</span><strong>${payMoney(o.price)}</strong></div>
                    ${paid > 0 ? `<div><span>Já pago (sinal)</span><strong class="positive">− ${payMoney(paid)}</strong></div>` : ""}
                    <div class="total"><span>A receber agora</span><strong>${payMoney(balance)}</strong></div>
                </div>
                ${balance > 0 ? `<div class="pay-box"></div>` : `<p class="details-muted">Nada a receber. É só confirmar a entrega.</p>`}
                <div class="modal-actions">
                    <button type="button" class="button button-secondary" data-cancel>Cancelar</button>
                    <button type="submit" class="button button-primary">Entregar${balance > 0 ? " e receber" : ""}</button>
                </div>
            </form>`;

        modal.body.querySelector("[data-cancel]").addEventListener("click", modal.close);
        const form = modal.body.querySelector("form");
        let widget = null;
        if (balance > 0) widget = paymentLines(form.querySelector(".pay-box"), { getTotal: () => balance, allowOpen: true });

        form.addEventListener("submit", (event) => {
            if (!widget) return;
            const given = widget.total();
            const open = form.querySelector("[name=leave_open]").checked;
            if (given - balance > 0.001) { event.preventDefault(); showToast("O valor informado passa do que falta. Para troco, use o campo \"Recebido em dinheiro\".", "error"); return; }
            if (balance - given > 0.001 && !open) { event.preventDefault(); showToast(`Faltam ${payMoney(balance - given)}. Complete ou marque "vai pagar depois".`, "error"); }
        });
    });
}

// Receber um valor da O.S fora da entrega (sinal depois de aberta, ou o restante de quem ficou devendo)
function openOrderPayment(id, balance, label = "") {
    const modal = openModal({
        title: `Receber pagamento · O.S #${id}`,
        html: `
        <form method="POST" action="${BASE_URL}/servicos/pagamento/${id}" class="pay-form">
            ${label ? `<p>${label}</p>` : ""}
            <div class="pay-totals"><div class="total"><span>Falta receber</span><strong>${payMoney(balance)}</strong></div></div>
            <div class="pay-box"></div>
            <div class="modal-actions">
                <button type="submit" class="button button-primary">Registrar</button>
            </div>
        </form>`
    });
    const widget = paymentLines(modal.body.querySelector(".pay-box"), { getTotal: () => balance });
    modal.body.querySelector("form").addEventListener("submit", (event) => {
        const given = widget.total();
        if (given <= 0) { event.preventDefault(); showToast("Informe o valor.", "error"); return; }
        if (given - balance > 0.001) { event.preventDefault(); showToast("O valor passa do que falta receber.", "error"); }
    });
}

function openRefund(paymentId, text) {
    const modal = openModal({
        title: "Estornar pagamento",
        html: `
        <form method="POST" action="${BASE_URL}/servicos/estornarPagamento/${paymentId}">
            <p>${modalUtils.escape(text)}</p>
            <label class="label" for="refund-reason">Motivo</label>
            <input class="input" id="refund-reason" name="reason" maxlength="200" required placeholder="Ex.: lançado errado, devolvido ao cliente" />
            <div class="modal-actions">
                <button type="button" class="button button-secondary" data-cancel>Voltar</button>
                <button type="submit" class="button button-danger">Estornar</button>
            </div>
        </form>`
    });
    modal.body.querySelector("[data-cancel]").addEventListener("click", modal.close);
}
