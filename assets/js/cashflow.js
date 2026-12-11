// Fluxo de caixa: lançar entrada/saída, editar, dar baixa, saldo inicial e filtro do extrato
document.addEventListener("DOMContentLoaded", () => {
    if (typeof CASH === "undefined") return;

    const esc = (text) => String(text ?? "").replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const toMoney = (value) => Number(value || 0).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });

    // "12345" -> "R$ 123,45" enquanto digita
    const moneyInput = (input) => {
        const format = () => {
            const digits = input.value.replace(/\D/g, "").replace(/^0+/, "");
            input.value = digits ? toMoney(Number(digits) / 100) : "";
        };
        input.addEventListener("input", format);
        format();
    };

    const hidden = (extra = {}) => Object.entries({ csrf_token: CASH.csrf, back: CASH.back, ...extra })
        .map(([name, value]) => `<input type="hidden" name="${name}" value="${esc(value)}" />`).join("");

    const methodOptions = (selected = "") => Object.entries(CASH.methods)
        .map(([key, label]) => `<option value="${key}" ${key === selected ? "selected" : ""}>${label}</option>`).join("");

    // ---------- Novo / editar lançamento ----------
    const openEntry = (kind, entry = null) => {
        const isEdit = !!entry;
        const paid = isEdit ? !!entry.paid_at : true;
        const modal = openModal({
            title: isEdit ? "Editar lançamento" : (kind === "entrada" ? "Nova entrada" : "Nova saída"),
            html: `
            <form method="POST" action="${BASE_URL}/financeiro/caixaSalvar" class="cash-form">
                ${hidden(isEdit ? { id: entry.id } : {})}
                <div class="cash-kind">
                    <label><input type="radio" name="kind" value="saida" ${kind === "saida" ? "checked" : ""} /> <span>Saída</span></label>
                    <label><input type="radio" name="kind" value="entrada" ${kind === "entrada" ? "checked" : ""} /> <span>Entrada</span></label>
                </div>

                <label class="label" for="cash-amount">Valor</label>
                <input class="input" id="cash-amount" name="amount" inputmode="numeric" placeholder="R$ 0,00" value="${isEdit ? toMoney(entry.amount) : ""}" required />

                <label class="label" for="cash-category">Categoria</label>
                <select class="input" id="cash-category" name="category" required></select>

                ${CASH.branches && CASH.branches.length ? `
                <label class="label" for="cash-branch">Filial</label>
                <select class="input" id="cash-branch" name="branch_id">
                    <option value="" ${isEdit && !entry.branch_id ? "selected" : ""}>Geral (empresa toda)</option>
                    ${CASH.branches.map(b => `<option value="${b.id}" ${(isEdit ? Number(entry.branch_id) === b.id : b.id === CASH.currentBranch) ? "selected" : ""}>${esc(b.name)}</option>`).join("")}
                </select>` : ""}

                <label class="label" for="cash-description">Descrição (opcional)</label>
                <input class="input" id="cash-description" name="description" maxlength="150" placeholder="Ex.: fornecedor, nº do boleto, mês de referência" value="${isEdit ? esc(entry.description) : ""}" />

                <label class="switch-row cash-paid-row">
                    <span><strong>Já foi pago / recebido</strong><small>Desmarque para lançar uma conta que ainda vai vencer.</small></span>
                    <input type="checkbox" class="switch" name="paid" value="1" ${paid ? "checked" : ""} />
                </label>

                <div class="cash-two">
                    <div class="cash-when-paid">
                        <label class="label" for="cash-paid-at">Data do pagamento</label>
                        <input class="input input-date" type="date" id="cash-paid-at" name="paid_at" max="${CASH.today}" value="${isEdit && entry.paid_at ? entry.paid_at : CASH.today}" />
                    </div>
                    <div class="cash-when-open">
                        <label class="label" for="cash-due">Vencimento</label>
                        <input class="input input-date" type="date" id="cash-due" name="due_date" value="${isEdit ? entry.due_date : CASH.today}" />
                    </div>
                    <div class="cash-when-paid">
                        <label class="label" for="cash-method">Forma de pagamento</label>
                        <select class="input" id="cash-method" name="method"><option value="">Escolha</option>${methodOptions(isEdit ? entry.method : "pix")}</select>
                    </div>
                    ${isEdit ? "" : `
                    <div>
                        <label class="label" for="cash-repeat">Repetir todo mês</label>
                        <select class="input" id="cash-repeat" name="repeat">
                            <option value="1">Não repetir</option>
                            ${[2, 3, 4, 6, 10, 12, 18, 24, 36].map(n => `<option value="${n}">${n} meses</option>`).join("")}
                        </select>
                    </div>`}
                </div>
                <p class="details-muted cash-repeat-hint" hidden>Cria uma conta por mês, no mesmo dia. Só a primeira fica paga; as outras aparecem em "Contas a pagar e a receber".</p>

                <div class="modal-actions">
                    ${isEdit ? `<button type="button" class="button button-secondary cash-delete">Apagar</button>` : ""}
                    <button type="submit" class="button button-primary">${isEdit ? "Salvar" : "Lançar"}</button>
                </div>
            </form>`
        });

        const form = modal.body.querySelector("form");
        const category = form.querySelector("#cash-category");
        const paidBox = form.querySelector("[name=paid]");
        const repeat = form.querySelector("#cash-repeat");

        const fillCategories = () => {
            const current = form.querySelector("[name=kind]:checked").value;
            category.innerHTML = `<option value="">Escolha</option>` + Object.entries(CASH.categories[current])
                .map(([key, label]) => `<option value="${key}" ${isEdit && entry.category === key ? "selected" : ""}>${label}</option>`).join("");
        };

        const toggle = () => {
            const isPaid = paidBox.checked;
            form.querySelectorAll(".cash-when-paid").forEach(el => el.hidden = !isPaid);
            form.querySelector("[for=cash-due]").textContent = isPaid ? "Vencimento (opcional)" : "Vencimento";
            form.querySelector(".cash-when-open").hidden = isPaid && !(repeat && Number(repeat.value) > 1) && !isEdit;
            if (repeat) form.querySelector(".cash-repeat-hint").hidden = Number(repeat.value) <= 1;
        };

        form.querySelectorAll("[name=kind]").forEach(radio => radio.addEventListener("change", fillCategories));
        paidBox.addEventListener("change", toggle);
        if (repeat) repeat.addEventListener("change", toggle);
        moneyInput(form.querySelector("#cash-amount"));
        fillCategories();
        toggle();

        form.addEventListener("submit", (event) => {
            // Pago sem vencimento informado: vence no dia do pagamento
            if (paidBox.checked && form.querySelector(".cash-when-open").hidden) {
                form.querySelector("#cash-due").value = form.querySelector("#cash-paid-at").value;
            }
            if (!category.value) { event.preventDefault(); showToast("Escolha a categoria.", "error"); return; }
            if (!form.querySelector("#cash-amount").value) { event.preventDefault(); showToast("Informe o valor.", "error"); return; }
            if (paidBox.checked && !form.querySelector("#cash-method").value) { event.preventDefault(); showToast("Escolha a forma de pagamento.", "error"); }
        });

        const remove = form.querySelector(".cash-delete");
        if (remove) {
            remove.addEventListener("click", () => {
                const series = entry.series && !entry.paid_at;
                modal.close();
                const confirm = openModal({
                    title: "Apagar lançamento",
                    html: `
                    <form method="POST" action="${BASE_URL}/financeiro/caixaApagar/${entry.id}">
                        ${hidden()}
                        <p>Apagar <strong>${esc(CASH.categories[entry.kind][entry.category] || entry.category)}</strong> de <strong>${toMoney(entry.amount)}</strong>? Isso não pode ser desfeito.</p>
                        ${series ? `<label class="switch-row"><span><strong>Apagar também os próximos meses</strong><small>As parcelas seguintes ainda em aberto desta repetição.</small></span><input type="checkbox" class="switch" name="future" value="1" /></label>` : ""}
                        <div class="modal-actions">
                            <button type="button" class="button button-secondary" data-cancel>Cancelar</button>
                            <button type="submit" class="button button-danger">Apagar</button>
                        </div>
                    </form>`
                });
                confirm.body.querySelector("[data-cancel]").addEventListener("click", confirm.close);
            });
        }
    };

    document.querySelectorAll(".cash-new").forEach(button => button.addEventListener("click", () => openEntry(button.dataset.kind)));
    document.querySelectorAll(".cash-edit").forEach(button => button.addEventListener("click", () => {
        const entry = JSON.parse(button.dataset.entry);
        openEntry(entry.kind, entry);
    }));

    // ---------- Dar baixa ----------
    document.querySelectorAll(".cash-pay").forEach(button => button.addEventListener("click", () => {
        const income = button.dataset.kind === "entrada";
        openModal({
            title: income ? "Registrar recebimento" : "Registrar pagamento",
            html: `
            <form method="POST" action="${BASE_URL}/financeiro/caixaPagar/${button.dataset.id}">
                ${hidden()}
                <p>${esc(button.dataset.text)}</p>
                <div class="cash-two">
                    <div>
                        <label class="label" for="pay-date">${income ? "Recebido em" : "Pago em"}</label>
                        <input class="input input-date" type="date" id="pay-date" name="paid_at" max="${CASH.today}" value="${CASH.today}" required />
                    </div>
                    <div>
                        <label class="label" for="pay-method">Forma</label>
                        <select class="input" id="pay-method" name="method" required><option value="">Escolha</option>${methodOptions("pix")}</select>
                    </div>
                </div>
                <div class="modal-actions">
                    <button type="submit" class="button button-primary">Confirmar</button>
                </div>
            </form>`
        });
    }));

    // ---------- Saldo inicial ----------
    const openOpening = () => {
        const value = Number(CASH.opening.value || 0);
        const modal = openModal({
            title: "Saldo inicial do caixa",
            html: `
            <form method="POST" action="${BASE_URL}/financeiro/caixaSaldo">
                ${hidden()}
                <p class="details-muted">Some o dinheiro da gaveta com o saldo da conta da loja (e da maquininha, se usar) em uma data. Dica: use o dia de hoje.</p>
                <div class="cash-two">
                    <div>
                        <label class="label" for="op-value">Saldo</label>
                        <input class="input" id="op-value" inputmode="numeric" value="${value ? toMoney(Math.abs(value)) : ""}" placeholder="R$ 0,00" />
                        <input type="hidden" name="value" />
                    </div>
                    <div>
                        <label class="label" for="op-date">Em qual data</label>
                        <input class="input input-date" type="date" id="op-date" name="date" max="${CASH.today}" value="${CASH.opening.date || CASH.today}" required />
                    </div>
                </div>
                <label class="switch-row">
                    <span><strong>Saldo negativo</strong><small>Conta no vermelho / cheque especial.</small></span>
                    <input type="checkbox" class="switch" id="op-negative" ${value < 0 ? "checked" : ""} />
                </label>
                <p class="details-muted">Movimentos antes dessa data deixam de contar no saldo (continuam no extrato).</p>
                <div class="modal-actions">
                    <button type="submit" class="button button-primary">Salvar</button>
                </div>
            </form>`
        });
        const form = modal.body.querySelector("form");
        moneyInput(form.querySelector("#op-value"));
        form.addEventListener("submit", () => {
            const digits = form.querySelector("#op-value").value.replace(/\D/g, "") || "0";
            form.querySelector("[name=value]").value = (form.querySelector("#op-negative").checked ? "-" : "") + digits;
        });
    };
    ["cash-opening-open", "cash-opening-open2"].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.addEventListener("click", openOpening);
    });

    // ---------- Filtro do extrato ----------
    const filter = document.getElementById("cash-filter");
    if (filter) {
        filter.addEventListener("click", (event) => {
            const chip = event.target.closest(".chip");
            if (!chip) return;
            filter.querySelectorAll(".chip").forEach(other => other.classList.toggle("active", other === chip));
            const value = chip.dataset.filter;
            const rows = document.querySelectorAll(".cash-statement > li");
            let header = null, visible = 0;
            rows.forEach(row => {
                if (row.hasAttribute("data-day")) {
                    if (header) header.hidden = visible === 0;
                    header = row; visible = 0; return;
                }
                const show = !value || row.dataset.kind === value || (value === "manual" && row.dataset.source === "manual");
                row.hidden = !show;
                if (show) visible++;
            });
            if (header) header.hidden = visible === 0;
        });
    }
});
