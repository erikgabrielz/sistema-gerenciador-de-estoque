// Garantia: retorno de aparelho já entregue, decisão da análise e aviso no cadastro de nova O.S

const WARRANTY_ICON_OK = `<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>`;
const WARRANTY_ICON_EXPIRED = `<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M12 8v5M12 16h.01"/></svg>`;

const warrantyDate = (value) => {
    if (!value) return "";
    const [year, month, day] = String(value).substring(0, 10).split("-");
    return `${day}/${month}/${year}`;
};

// Texto curto da situação: "faltam 40 dias" / "vence hoje" / "vencida há 3 dias"
const warrantyLabel = (until, daysLeft) => {
    if (!until) return "Sem garantia";
    const days = Number(daysLeft);
    if (days > 1) return `Garantia até ${warrantyDate(until)} (faltam ${days} dias)`;
    if (days === 1) return `Garantia até ${warrantyDate(until)} (vence amanhã)`;
    if (days === 0) return `Garantia até ${warrantyDate(until)} (vence hoje)`;
    return `Garantia vencida há ${Math.abs(days)} dia${Math.abs(days) > 1 ? "s" : ""} (${warrantyDate(until)})`;
};

// Modal "Retorno em garantia" de uma O.S entregue
function openWarrantyReturn(id) {
    const { escape, dateTime } = modalUtils;
    const modal = openModal({ title: `Retorno da O.S #${id}`, html: modalUtils.loading() });

    fetch(`${BASE_URL}/servicos/garantia/${id}`, { cache: "no-store" })
        .then(response => response.json())
        .then(data => {
            if (!data.found) {
                modal.body.innerHTML = `<p class="empty">Só é possível registrar retorno de uma O.S entregue.</p>`;
                return;
            }

            const o = data.order;
            const previous = o.returns.length
                ? `<ul class="details-history warranty-previous">${o.returns.map(r => `
                    <li><span>O.S #${r.id} &middot; ${escape(ORDER_STATUS[r.status])}${r.warranty_result ? ` &middot; ${WARRANTY_RESULTS[r.warranty_result] || ""}` : ""}<br><small>${escape(r.defect)}</small></span><small>${dateTime(r.created_at)}</small></li>`).join("")}</ul>`
                : "";

            const header = `
                <div class="warranty-card ${o.valid ? "valid" : "expired"}">
                    <div class="warranty-icon">${o.valid ? WARRANTY_ICON_OK : WARRANTY_ICON_EXPIRED}</div>
                    <div>
                        <strong>${o.valid ? "Dentro da garantia" : (o.warranty_until ? "Fora da garantia" : "Sem garantia")}</strong>
                        <span>${warrantyLabel(o.warranty_until, o.days_left)}</span>
                        <small>${escape(o.name)} &middot; ${escape(o.model)} &middot; entregue em ${warrantyDate(o.delivered_at)}</small>
                        <small>Serviço feito: ${escape(o.service)}</small>
                    </div>
                </div>`;

            if (o.open_return) {
                modal.body.innerHTML = `${header}
                    <p class="warranty-alert">Já existe um retorno em aberto para esta O.S: <strong>O.S #${o.open_return}</strong>.</p>
                    ${previous}
                    <div class="modal-actions">
                        <button type="button" class="button button-secondary" data-cancel>Fechar</button>
                        <button type="button" class="button button-primary" onclick="openOrderDetails(${o.open_return})">Ver O.S #${o.open_return}</button>
                    </div>`;
                modal.body.querySelector("[data-cancel]").addEventListener("click", modal.close);
                return;
            }

            modal.body.innerHTML = `${header}
                <form method="POST" action="${BASE_URL}/servicos/retornoGarantia/${o.id}" class="quick-form" id="warranty-form">
                    <label class="label" for="warranty-defect">O que o cliente relatou no retorno? *</label>
                    <textarea class="input textarea" name="defect" id="warranty-defect" rows="3" maxlength="2000" required placeholder="Ex.: a tela voltou a piscar, touch falhando no canto"></textarea>

                    <p class="form-hint">${o.valid
                        ? "Uma nova O.S é aberta para o mesmo cliente e aparelho, <strong>sem cobrança</strong> e marcada como <strong>em análise</strong>. Depois de avaliar, você marca se a garantia cobre (queda, líquido e violação normalmente não cobrem)."
                        : "A garantia já venceu. A nova O.S fica ligada à original para o histórico, mas é um <strong>serviço pago</strong>: informe o valor depois."}</p>
                    ${previous ? `<label class="label">Retornos anteriores desta O.S</label>${previous}` : ""}
                    <div class="validate-message quick-message"></div>

                    <div class="modal-actions">
                        <button type="button" class="button button-secondary" data-cancel>Cancelar</button>
                        <button type="submit" class="button button-primary">${o.valid ? "Abrir retorno em garantia" : "Abrir O.S de retorno"}</button>
                    </div>
                </form>`;

            const form = modal.body.querySelector("form");
            form.querySelector("[data-cancel]").addEventListener("click", modal.close);
            form.addEventListener("submit", (event) => {
                if (!form.defect.value.trim()) {
                    event.preventDefault();
                    form.querySelector(".quick-message").textContent = "Descreva o problema relatado.";
                    form.defect.focus();
                }
            });
            form.defect.focus();
        })
        .catch(() => modal.body.innerHTML = `<p class="empty">Não foi possível carregar a garantia.</p>`);
}

// Resultado da análise de um retorno em garantia
function openWarrantyDecision(id) {
    const reasons = Object.entries(WARRANTY_DENY_REASONS).map(([key, label]) => `<option value="${key}">${label}</option>`).join("");

    const modal = openModal({
        title: `Análise da garantia · O.S #${id}`,
        html: `
            <form method="POST" action="${BASE_URL}/servicos/decisaoGarantia/${id}" class="quick-form" id="warranty-decision">
                <p class="form-hint">Depois de avaliar o aparelho, informe se o retorno é coberto pela garantia.</p>

                <div class="warranty-choice">
                    <label>
                        <input type="radio" name="result" value="coberta" />
                        <span><strong>Coberta pela garantia</strong><small>Mesmo defeito do serviço feito. O cliente não paga.</small></span>
                    </label>
                    <label>
                        <input type="radio" name="result" value="negada" />
                        <span><strong>Não coberta</strong><small>Mau uso ou outro defeito. Vira um serviço pago.</small></span>
                    </label>
                </div>

                <div class="warranty-deny" hidden>
                    <label class="label" for="warranty-reason">Motivo *</label>
                    <select class="input" name="reason" id="warranty-reason">
                        <option value="">Selecione</option>
                        ${reasons}
                    </select>
                    <label class="label" for="warranty-note">Detalhes (aparece para o cliente no acompanhamento)</label>
                    <input class="input" type="text" name="note" id="warranty-note" maxlength="150" placeholder="Ex.: marcas de queda na lateral, oxidação na placa" />
                </div>

                <div class="validate-message quick-message"></div>

                <div class="modal-actions">
                    <button type="button" class="button button-secondary" data-cancel>Cancelar</button>
                    <button type="submit" class="button button-primary">Salvar análise</button>
                </div>
            </form>`
    });

    const form = modal.body.querySelector("form");
    const deny = form.querySelector(".warranty-deny");
    const message = form.querySelector(".quick-message");

    form.querySelector("[data-cancel]").addEventListener("click", modal.close);
    form.querySelectorAll('[name="result"]').forEach(radio => radio.addEventListener("change", () => {
        deny.hidden = form.result.value !== "negada";
        message.textContent = "";
    }));

    form.addEventListener("submit", (event) => {
        if (!form.result.value) {
            event.preventDefault();
            message.textContent = "Escolha se a garantia cobre ou não.";
        } else if (form.result.value === "negada" && !form.reason.value) {
            event.preventDefault();
            message.textContent = "Escolha o motivo.";
            form.reason.focus();
        }
    });
}

// Nova O.S: ao escolher o cliente, avisa se ele tem aparelho na garantia
(() => {
    const select = document.getElementById("client");
    const banner = document.getElementById("warranty-banner");
    if (!select || !banner) return;

    const { escape } = modalUtils;

    const check = () => {
        const client = select.value;
        banner.hidden = true;
        if (!client) return;

        fetch(`${BASE_URL}/servicos/garantiasCliente/${client}`, { cache: "no-store" })
            .then(response => response.json())
            .then(list => {
                if (select.value !== client || !list.length) return;

                banner.innerHTML = `
                    <div class="warranty-banner-icon">${WARRANTY_ICON_OK}</div>
                    <div class="warranty-banner-text">
                        <strong>Este cliente tem ${list.length > 1 ? `${list.length} serviços` : "um serviço"} recente${list.length > 1 ? "s" : ""}. É um retorno?</strong>
                        ${list.map(item => `
                            <div class="warranty-banner-item">
                                <span>O.S #${item.id} &middot; ${escape(item.model)} &middot; ${escape(item.service)}<br><small class="${Number(item.days_left) >= 0 ? "text-ok" : "text-error"}">${warrantyLabel(item.warranty_until, item.days_left)}</small></span>
                                <button type="button" class="button button-secondary" onclick="openWarrantyReturn(${item.id})">${Number(item.days_left) >= 0 ? "Registrar retorno em garantia" : "Registrar retorno"}</button>
                            </div>`).join("")}
                        <small>Se for um serviço novo, é só continuar preenchendo.</small>
                    </div>`;
                banner.hidden = false;
            })
            .catch(() => {});
    };

    // select2 dispara "change" pelo jQuery
    if (window.jQuery) jQuery(select).on("change", check);
    select.addEventListener("change", check);
    check();
})();
