// Modal com todos os detalhes da O.S (abre ao clicar no card da lista)
function openOrderDetails(id) {
    const modal = openModal({ title: `O.S #${id}`, html: modalUtils.loading(), wide: true });
    const { escape, money, dateTime, date, valueOrDash, whatsappNumber } = modalUtils;

    const HISTORY_LABELS = {
        aguardando_aprovacao: "Orçamento enviado ao cliente",
        orcamento_aprovado: "Orçamento aprovado",
        orcamento_recusado: "Orçamento recusado",
        orcamento_reenviado: "Novo orçamento enviado ao cliente",
        aberta: "Aberta / na fila",
        em_andamento: "Serviço iniciado",
        concluida: "Pronta para retirada",
        entregue: "Entregue ao cliente",
        cancelada: "Cancelada",
        garantia_coberta: "Análise: garantia coberta",
        garantia_negada: "Análise: garantia não cobre",
        assinada: "O.S assinada pelo cliente",
        assinada_tecnico: "O.S assinada pelo técnico"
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
                    ${o.technician_name ? `<span class="details-muted">Técnico: ${escape(o.technician_name)}</span>` : ""}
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
                        ${CAN.financeiro ? `<div><span>Lucro</span><strong class="${profit < 0 ? "negative" : "positive"}">${money(profit)}</strong></div>` : ""}
                        <div><span>Total cobrado</span><strong>${money(o.price)}</strong></div>
                    </div>
                </section>

                <section class="details-section">
                    <h4>Pagamentos</h4>
                    ${data.payments.length ? `
                    <table class="details-table pay-history">
                        ${data.payments.map(p => `
                            <tr class="${p.canceled_at ? "pay-canceled" : ""}">
                                <td>${dateTime(p.paid_at)}<br><small>${escape({ sinal: "Sinal", entrega: "Na entrega", posterior: "Recebido depois", venda: "Venda" }[p.stage] || p.stage)} · ${escape(p.user_name || "")}</small></td>
                                <td>${escape(PAYMENT_METHODS[p.method] || p.method)}${Number(p.installments) > 1 ? ` ${p.installments}x` : ""}${p.canceled_at ? `<br><small>Estornado: ${escape(p.cancel_reason)}</small>` : ""}</td>
                                <td class="right">${money(p.amount)}${!p.canceled_at && CAN.estornar ? `<br><button type="button" class="link-button" onclick="openRefund(${p.id}, '${escape(PAYMENT_METHODS[p.method] || p.method)} ${money(p.amount)}')">estornar</button>` : ""}</td>
                            </tr>`).join("")}
                    </table>` : `<p class="details-muted">${Number(o.payment_tracked) === 0 && o.status == "entregue" ? "O.S de antes do controle de pagamentos: considerada paga na entrega." : "Nenhum pagamento registrado."}</p>`}
                    <div class="order-totals details-totals">
                        <div><span>Pago</span><strong class="positive">${money(o.paid)}</strong></div>
                        <div><span>Falta receber</span><strong class="${Number(data.balance) > 0 ? "negative" : ""}">${money(data.balance)}</strong></div>
                    </div>
                    ${Number(data.balance) > 0 && o.status != "cancelada" ? `
                    <div class="details-actions">
                        ${o.status == "concluida"
                            ? `<button type="button" class="button button-primary" onclick="openDelivery(${o.id})">Entregar e receber</button>`
                            : `<button type="button" class="button button-secondary" onclick="openOrderPayment(${o.id}, ${Number(data.balance)}, '${o.status == "entregue" ? "Restante que ficou a receber" : "Sinal / adiantamento"}')">${o.status == "entregue" ? "Receber o que falta" : "Receber sinal"}</button>`}
                    </div>` : ""}
                </section>

                <div class="details-grid">
                    ${o.warranty_of ? `
                    <section class="details-section details-warranty warranty-${escape(o.warranty_result)}">
                        <h4>Retorno de garantia</h4>
                        <p>Retorno da <button type="button" class="link-button details-link" onclick="openOrderDetails(${Number(o.warranty_of)})">O.S #${Number(o.warranty_of)}</button> &middot; <strong>${WARRANTY_RESULTS[o.warranty_result] || "Garantia"}</strong>${o.warranty_note ? ` &middot; ${escape(o.warranty_note)}` : ""}</p>
                        ${o.warranty_result == "analise" && !finished && o.status != "cancelada" ? `<button type="button" class="button button-primary button-text" onclick="openWarrantyDecision(${o.id})">Registrar análise</button>` : ""}
                    </section>` : ""}

                    ${o.status == "entregue" ? `
                    <section class="details-section details-warranty">
                        <h4>Garantia</h4>
                        <p class="${o.in_warranty == 1 ? "text-ok" : "details-muted"}">${o.warranty_until ? warrantyLabel(o.warranty_until, Math.round((new Date(o.warranty_until + "T00:00:00") - new Date(new Date().toDateString())) / 86400000)) : "Sem garantia"}</p>
                        ${o.delivered_at ? `<p class="details-muted">Entregue em ${dateTime(o.delivered_at)}</p>` : ""}
                        ${data.returns && data.returns.length ? `<ul class="details-history">${data.returns.map(r => `<li><span><button type="button" class="link-button details-link" onclick="openOrderDetails(${r.id})">Retorno O.S #${r.id}</button> &middot; ${escape(ORDER_STATUS[r.status])}${r.warranty_result ? ` &middot; ${WARRANTY_RESULTS[r.warranty_result]}` : ""}</span><small>${dateTime(r.created_at)}</small></li>`).join("")}</ul>` : ""}
                        <button type="button" class="button button-secondary button-text" onclick="openWarrantyReturn(${o.id})">Registrar retorno${o.in_warranty == 1 ? " em garantia" : ""}</button>
                    </section>` : ""}

                    <section class="details-section details-signature">
                        <h4>Via do cliente e assinatura</h4>
                        ${data.signature ? `
                            <div class="signature-preview"><img src="${data.signature.image}" alt="Assinatura" /></div>
                            <p><strong class="text-ok">Assinada</strong> por ${escape(data.signature.name)} em ${dateTime(data.signature.created)}</p>
                            <p class="details-muted">IP ${escape(data.signature.ip)} &middot; código ${escape(data.signature.code)}</p>
                            ${data.signature.valid ? "" : `<p class="text-error">A O.S foi alterada depois da assinatura.</p>`}
                            ${data.signature.tech ? `
                                <div class="signature-preview"><img src="${data.signature.tech.image}" alt="Assinatura do técnico" /></div>
                                <p><strong class="text-ok">Assinada pelo técnico</strong> ${escape(data.signature.tech.name)} em ${dateTime(data.signature.tech.signed_at)}</p>
                            ` : (data.signature.can_tech_sign ? (data.signature.has_own_signature
                                ? `<button type="button" class="button button-primary button-text" onclick="confirmAndGo({ title: 'Assinar como técnico', message: 'Assinar a O.S #${o.id} com a sua assinatura cadastrada?', confirmText: 'Assinar' }, '${BASE_URL}/servicos/assinarTecnico/${o.id}')">Assinar como técnico</button>`
                                : `<p class="details-muted">Falta a assinatura do técnico. <a class="details-link" href="${BASE_URL}/configuracoes#minha-assinatura">Cadastre a sua assinatura</a> uma vez para assinar as O.S.</p>`)
                              : `<p class="details-muted">Aguardando a assinatura do técnico responsável.</p>`)}
                            <div class="details-buttons">
                                <a class="button button-secondary button-text" href="${BASE_URL}/acompanhar/os/${o.tracking_code}" target="_blank" rel="noopener">Ver via assinada</a>
                                <button type="button" class="link-button details-link" onclick="confirmAndGo({ title: 'Remover assinatura', message: 'Apagar a assinatura do cliente desta O.S? Ele vai precisar assinar de novo.', confirmText: 'Remover', danger: true }, '${BASE_URL}/servicos/apagarAssinatura/${o.id}')">Remover assinatura</button>
                            </div>` : `
                            <p class="details-muted">${o.status == "cancelada" ? "O.S cancelada." : "Ainda não assinada pelo cliente."}</p>
                            ${o.status != "cancelada" ? `
                            <div class="details-buttons">
                                <button type="button" class="button button-whatsapp button-text" onclick="sendOrderCopy(${o.id}, this)" ${lockedAttr("acompanhamento")}>Enviar via no WhatsApp</button>
                                ${MODULES.acompanhamento
                                    ? `<a class="button button-secondary button-text" href="${BASE_URL}/acompanhar/os/${o.tracking_code}" target="_blank" rel="noopener" title="Abre a via para o cliente assinar neste aparelho (tablet/celular da loja)">Assinar no balcão</a>`
                                    : `<button type="button" class="button button-secondary button-text" ${lockedAttr("acompanhamento")}>Assinar no balcão</button>`}
                            </div>` : ""}`}
                    </section>

                    <section class="details-section">
                        <h4>Acompanhamento do cliente</h4>
                        ${MODULES.acompanhamento ? `<p><a class="details-link" href="${link}" target="_blank" rel="noopener">${link}</a></p>` : `<p class="details-muted">🔒 Módulo Acompanhamento em tempo real não está ativo nesta loja.</p>`}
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
                            ${data.whatsapp.map(item => `<li><span>${escape(ORDER_STATUS[item.status] || (item.status == "alteracao" ? "Alteração na O.S" : (item.status == "parceria" ? "Aviso à loja parceira (peça)" : (item.status || "Teste"))))} &middot; ${Number(item.ok) ? `<strong class="text-ok">enviada</strong>` : `<strong class="text-error" title="${escape(item.error)}">falhou</strong> <small>${escape(item.error)}</small>`}</span><small>${dateTime(item.created)}</small></li>`).join("")}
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


// Envia a via da O.S (link para assinar) pelo WhatsApp automático; sem ele, abre o WhatsApp com o texto pronto
function sendOrderCopy(id, button) {
    const label = button.textContent;
    button.disabled = true;
    button.textContent = "Enviando...";

    fetch(`${BASE_URL}/servicos/enviarVia/${id}`, { method: "POST" })
        .then(response => response.json())
        .then(result => {
            if (result.ok) {
                showToast("Via da O.S enviada no WhatsApp do cliente.", "success");
                return;
            }

            if (result.error === "manual") {
                // Envio automático desligado: abre o WhatsApp com a mensagem pronta
                return fetch(`${BASE_URL}/servicos/detalhes/${id}`).then(r => r.json()).then(data => {
                    const o = data.order;
                    const phone = modalUtils.whatsappNumber(o.phone);
                    if (!phone) { showToast("O cliente não tem telefone cadastrado.", "error"); return; }
                    const first = String(o.name || "").trim().split(" ")[0];
                    const text = `Olá ${first}! Aqui está a sua via da O.S #${o.id} (${o.model}). Confira os dados, assine pelo celular e, se quiser, salve em PDF: ${BASE_URL}/acompanhar/os/${o.tracking_code}`;
                    window.open(`https://wa.me/${phone}?text=${encodeURIComponent(text)}`, "_blank", "noopener");
                });
            }

            showToast("Não foi possível enviar: " + result.error, "error");
        })
        .catch(() => showToast("Erro de conexão. Tente novamente.", "error"))
        .finally(() => {
            button.disabled = false;
            button.textContent = label;
        });
}
