// Caixa do dia: campos de dinheiro, sangria/suprimento e fechamento com conferência
document.addEventListener("DOMContentLoaded", () => {
    const brl = (v) => Number(v || 0).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
    const cents = (t) => Number(String(t || "").replace(/\D/g, "") || 0) / 100;
    const mask = (input, cb) => input.addEventListener("input", () => {
        const d = input.value.replace(/\D/g, "").replace(/^0+/, "");
        input.value = d ? brl(Number(d) / 100) : "";
        if (cb) cb();
    });
    const esc = (t) => String(t ?? "").replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

    document.querySelectorAll(".money-field").forEach(input => mask(input));
    if (typeof CAIXA === "undefined") return;

    document.querySelectorAll("[data-move]").forEach(button => button.addEventListener("click", () => {
        const type = button.dataset.move;
        const modal = openModal({
            title: type === "sangria" ? "Sangria (tirar dinheiro da gaveta)" : "Suprimento (colocar troco na gaveta)",
            html: `
            <form method="POST" action="${BASE_URL}/caixa/movimento" class="caixa-form">
                <input type="hidden" name="csrf_token" value="${esc(CAIXA.csrf)}" />
                <input type="hidden" name="type" value="${type}" />
                <label class="label" for="move-amount">Valor</label>
                <input class="input" id="move-amount" name="amount" inputmode="numeric" placeholder="R$ 0,00" required />
                <label class="label" for="move-reason">Motivo</label>
                <input class="input" id="move-reason" name="reason" maxlength="200" placeholder="${type === "sangria" ? "Ex.: depósito no banco, levado para o cofre" : "Ex.: troco do banco"}" />
                ${type === "sangria" ? `<p class="details-muted">Na gaveta agora: ${brl(CAIXA.expectedCash)}. A sangria não é despesa: o dinheiro só sai da gaveta.</p>` : ""}
                <div class="modal-actions"><button type="submit" class="button button-primary">Registrar</button></div>
            </form>`
        });
        mask(modal.body.querySelector("#move-amount"));
        modal.body.querySelector("#move-amount").focus();
    }));

    const close = document.getElementById("caixa-close");
    if (close) close.addEventListener("click", () => {
        const others = Object.entries(CAIXA.methods).filter(([k, m]) => k !== "dinheiro" && m.total !== 0);
        const modal = openModal({
            title: "Fechar o caixa",
            html: `
            <form method="POST" action="${BASE_URL}/caixa/fechar" class="caixa-form">
                <input type="hidden" name="csrf_token" value="${esc(CAIXA.csrf)}" />
                <label class="label" for="counted-cash">Quanto tem de dinheiro na gaveta? (conte agora)</label>
                <input class="input" id="counted-cash" name="counted_dinheiro" inputmode="numeric" placeholder="R$ 0,00" required />
                <div class="caixa-check">
                    <div><span>Esperado</span><strong>${brl(CAIXA.expectedCash)}</strong></div>
                    <div><span>Contado</span><strong data-counted>R$ 0,00</strong></div>
                    <div><span>Diferença</span><strong data-diff>—</strong></div>
                </div>
                ${others.length ? `
                <details class="caixa-others">
                    <summary>Conferir também cartão e Pix (opcional)</summary>
                    ${others.map(([k, m]) => `
                        <div class="caixa-other">
                            <span>${esc(m.label)} <small>sistema: ${brl(m.total)}</small></span>
                            <input class="input" name="counted_${k}" inputmode="numeric" placeholder="Valor do extrato / maquininha" />
                        </div>`).join("")}
                </details>` : ""}
                <label class="label" for="close-notes">Observação</label>
                <input class="input" id="close-notes" name="notes" maxlength="500" placeholder="Ex.: faltou R$ 5,00 de troco dado errado" />
                <div class="modal-actions"><button type="submit" class="button button-danger">Fechar caixa</button></div>
            </form>`
        });
        const counted = modal.body.querySelector("#counted-cash");
        mask(counted, () => {
            const value = cents(counted.value);
            const diff = Math.round((value - CAIXA.expectedCash) * 100) / 100;
            modal.body.querySelector("[data-counted]").textContent = brl(value);
            const el = modal.body.querySelector("[data-diff]");
            el.textContent = diff === 0 ? "Bateu" : (diff > 0 ? "Sobra de " : "Falta de ") + brl(Math.abs(diff));
            el.className = diff === 0 ? "positive" : "negative";
        });
        modal.body.querySelectorAll(".caixa-other input").forEach(input => mask(input));
        counted.focus();
    });
});
