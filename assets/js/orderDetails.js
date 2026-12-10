// Modal com todos os detalhes da O.S (abre ao clicar no card da lista)
function openOrderDetails(id) {
    const modal = openModal({ title: `O.S #${id}`, html: modalUtils.loading(), wide: true });
    const { escape, money, dateTime, date, valueOrDash, whatsappNumber } = modalUtils;

    const HISTORY_LABELS = {
        aguardando_aprovacao: "Orçamento enviado ao cliente",
        orcamento_aprovado: "Orçamento aprovado",
        orcamento_recusado: "Orçamento recusado",
        aberta: "Aberta / na fila",
        em_andamento: "Serviço iniciado",
        concluida: "Pronta para retirada",
        entregue: "Entregue ao cliente",
        cancelada: "Cancelada"
    };

    // Desenho pequeno do padrão de desbloqueio ("padrao:1-5-9")
    const patternSvg = (value) => {
        const sequence = value.replace("padrao:", "").split("-").map(Number);
        const point = (n) => [15 + ((n - 1) % 3) * 30, 15 + Math.floor((n - 1) / 3) * 30];
        const dots = [1, 2, 3, 4, 5, 6, 7, 8, 9].map(n => `<circle cx="${point(n)[0]}" cy="${point(n)[1]}" r="3.5" fill="#777"/>`).join("");
        const line = sequence.map(n => point(n).join(",")).join(" ");
        const start = point(sequence[0]);
        return `<svg viewBox="0 0 90 90" width="72" height="72" class="pattern-mini">${dots}<polyline points="${line}" fill="none" stroke="#4ade80" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/><circle cx="${start[0]}" cy="${start[1]}" r="8" fill="none" stroke="#4ade80" stroke-width="2"/></svg>`;
    };

    fetch(`${BASE_URL}/servicos/detalhes/${id}`, { cache: "no-store" })
        .then(response => response.json())
        .then(data => {
            if (!data.found) {
                modal.body.innerHTML = `<p class="empty">O.S não encontrada.</p>`;
                return;
            }

            const o = data.order;
            const cost = Number(o.parts_cost);
            const profit = Number(o.price) - cost;
            const link = `${BASE_URL}/acompanhar/${o.tracking_code}`;
            const finished = ["concluida", "entregue"].includes(o.status);
            const checklist = o.checklist ? JSON.parse(o.checklist) : {};
            const defects = Object.keys(data.checklist_items).filter(key => checklist[key] == "defeito");
            const oks = Object.keys(data.checklist_items).filter(key => checklist[key] == "ok");

            // Desbloqueio
            let lock = "—";
            if (o.device_password && o.device_password.indexOf("padrao:") === 0) {
                lock = patternSvg(o.device_password);
            } else if (o.device_password) {
                lock = `<code>${escape(o.device_password)}</code>`;
            }

            const phone = whatsappNumber(o.phone);

            modal.body.innerHTML = `
                <div class="details-top">
                    <span class="badge badge-${o.status}">${ORDER_STATUS[o.status]}</span>
                    ${o.is_late == 1 ? `<span class="tag tag-late">Atrasada</span>` : ""}
                    ${o.deadline && !finished && o.status != "cancelada" ? `<span class="details-muted">Prazo ${date(o.deadline)}</span>` : ""}
                    ${o.approval == "aprovado" ? `<span class="tag tag-ok">Orçamento aprovado ${o.approval_at ? "em " + dateTime(o.approval_at) : ""}</span>` : ""}
                    <span class="details-muted">Entrada ${dateTime(o.created_at)}</span>
                </div>

                <div class="details-grid">
                    <section class="details-card">
                        <h4>Cliente</h4>
                        <p class="details-strong">${escape(o.name)}</p>
                        <p>${escape(o.phone)} ${phone ? `<a class="details-link" href="https://wa.me/${phone}" target="_blank" rel="noopener">WhatsApp</a>` : ""}</p>
                        <p class="details-muted">CPF/CNPJ: ${valueOrDash(o.cpf)}</p>
                        <p class="details-muted">E-mail: ${valueOrDash(o.email)}</p>
                    </section>

                    <section class="details-card">
                        <h4>Aparelho</h4>
                        <p class="details-strong">${escape(o.model)}</p>
                        <p class="details-muted">IMEI/Série: ${valueOrDash(o.imei)}</p>
                        <div class="details-lock"><span class="details-muted">Desbloqueio:</span> ${lock}</div>
                    </section>
                </div>

                <section class="details-section">
                    <h4>Defeito relatado</h4>
                    <p>${escape(o.defect).replace(/\n/g, "<br>")}</p>
                    <h4>Serviço</h4>
                    <p>${escape(o.service).replace(/\n/g, "<br>")}</p>
                    ${o.notes ? `<h4>Observações internas</h4><p>${escape(o.notes).replace(/\n/g, "<br>")}</p>` : ""}
                </section>

                ${Object.keys(checklist).length ? `
                <section class="details-section">
                    <h4>Checklist de entrada</h4>
                    <div class="details-checklist">
                        ${Object.entries(data.checklist_items).map(([key, label]) => `
                            <span class="check check-${checklist[key] || "na"}">${checklist[key] == "ok" ? "✓" : (checklist[key] == "defeito" ? "✗" : "–")} ${label}</span>`).join("")}
                    </div>
                    <p class="details-muted">${oks.length} OK · ${defects.length} com defeito</p>
                    ${checklist._obs ? `<p><strong>Estado físico:</strong> ${escape(checklist._obs)}</p>` : ""}
                </section>` : ""}

                ${data.photos.length ? `
                <section class="details-section">
                    <h4>Fotos (${data.photos.length})</h4>
                    <div class="details-photos">
                        ${data.photos.map(src => `<a href="${src}" target="_blank" rel="noopener"><img src="${src}" alt="Foto do aparelho" loading="lazy" /></a>`).join("")}
                    </div>
                </section>` : ""}

                <section class="details-section">
                    <h4>Peças e valores</h4>
                    ${data.parts.length ? `
                    <table class="details-table">
                        ${data.parts.map(part => `
                            <tr>
                                <td>${part.quantity}x ${escape(part.description)} ${part.stock_id == 0 ? `<small class="part-tag">fora do estoque</small>` : ""}</td>
                                <td class="right">${money(part.cost * part.quantity)}</td>
                            </tr>`).join("")}
                    </table>` : `<p class="details-muted">Nenhuma peça vinculada.</p>`}
                    <div class="order-totals details-totals">
                        <div><span>Custo das peças</span><strong>${money(cost)}</strong></div>
                        <div><span>Lucro</span><strong class="${profit < 0 ? "negative" : "positive"}">${money(profit)}</strong></div>
                        <div><span>Total cobrado</span><strong>${money(o.price)}</strong></div>
                    </div>
                </section>

                <div class="details-grid">
                    <section class="details-section">
                        <h4>Acompanhamento do cliente</h4>
                        <p><a class="details-link" href="${link}" target="_blank" rel="noopener">${link}</a></p>
                        <p class="details-muted">Código: <strong>${escape(o.tracking_code)}</strong></p>
                    </section>

                    <section class="details-section">
                        <h4>Histórico</h4>
                        ${data.history.length ? `
                        <ul class="details-history">
                            ${data.history.map(item => `<li><span>${HISTORY_LABELS[item.status] || item.status}</span><small>${dateTime(item.created_at)}</small></li>`).join("")}
                        </ul>` : `<p class="details-muted">Sem registros (O.S anterior ao histórico).</p>`}
                    </section>

                    ${data.whatsapp && data.whatsapp.length ? `
                    <section class="details-section">
                        <h4>Mensagens automáticas no WhatsApp</h4>
                        <ul class="details-history">
                            ${data.whatsapp.map(item => `<li><span>${escape(ORDER_STATUS[item.status] || item.status)} &middot; ${Number(item.ok) ? `<strong class="text-ok">enviada</strong>` : `<strong class="text-error" title="${escape(item.error)}">falhou</strong> <small>${escape(item.error)}</small>`}</span><small>${dateTime(item.created)}</small></li>`).join("")}
                        </ul>
                    </section>` : ""}
                </div>

                <div class="modal-actions details-actions">
                    <a class="button button-secondary" href="${BASE_URL}/servicos/imprimir/${o.id}">Imprimir</a>
                    ${!finished ? `<a class="button button-secondary" href="${BASE_URL}/servicos/edit/${o.id}">Editar</a>` : ""}
                    <button type="button" class="button button-secondary" onclick="copyTrackingLink(this, '${link}')">Copiar link</button>
                    ${phone ? `<a class="button button-whatsapp" href="${window.orderWhatsappLink ? window.orderWhatsappLink(o) : "https://wa.me/" + phone}" target="_blank" rel="noopener">Enviar no WhatsApp</a>` : ""}
                </div>
            `;
        })
        .catch(() => {
            modal.body.innerHTML = `<p class="empty">Não foi possível carregar a O.S. Tente novamente.</p>`;
        });
}
