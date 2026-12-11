// Roda na lista de O.S (aceita ?status=late etc. vindo do painel)
if (document.getElementById("orders-items") && document.getElementById("status-filter")) {
    fetch(`${BASE_URL}/servicos/getOrders`, {
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'text/html; charset=utf8',
        }
    })
    .then(response => {
        if (!response.ok) { 
            throw new Error(`Erro: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        let items = document.querySelector("#orders-items");
        let searchInput = document.querySelector("#search");
        let statusButtons = document.querySelectorAll("#status-filter .chip");
        let currentStatus = "";

        if (data.status == 204) {
            document.getElementById('item-title').innerHTML = `${data.data} <a href="${BASE_URL}/servicos/newOrder" style="text-decoration: underline;">Cadastrar a primeira</a>`;
            return;
        }

        // Evita que texto digitado pelo usuário vire HTML na tela
        const escapeHTML = (text) => String(text ?? "").replace(/[&<>"']/g, char => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        })[char]);

        const formatDate = (date) => new Date(date.replace(" ", "T")).toLocaleDateString('pt-BR');

        const formatMoney = (value) => Number(value).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

        const button = (href, icon, label, onclick = "") => `
            <a ${href ? `href="${href}"` : ""} title="${label}">
                <button class="button" type="button" ${onclick ? `onclick="${onclick}"` : ""} aria-label="${label}">
                    <img class="icon" src="${BASE_URL}/assets/media/${icon}" alt="" />
                </button>
            </a>`;

        // Botão com ícone SVG (traço branco), para as ações novas
        const svgButton = (href, path, label, onclick = "") => `
            <a ${href ? `href="${href}"` : ""} title="${label}">
                <button class="button" type="button" ${onclick ? `onclick="${onclick}"` : ""} aria-label="${label}">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${path}</svg>
                </button>
            </a>`;

        // Quanto falta receber (O.S antigas entregues contam como quitadas)
        const openBalance = (item) => item.status == "entregue" && Number(item.payment_tracked) === 0 ? 0 : Math.max(0, Math.round((Number(item.price) - Number(item.paid)) * 100) / 100);

        const ICONS = {
            // cifrão: receber pagamento
            receive: '<circle cx="12" cy="12" r="9"/><path d="M15 9.5c-.5-1-1.6-1.5-3-1.5-1.7 0-3 .8-3 2s1.3 1.7 3 2 3 .8 3 2-1.3 2-3 2c-1.4 0-2.5-.5-3-1.5M12 6.5v11"/>',
            // pacote com check: entregar ao cliente
            deliver: '<path d="M21 8 12 3 3 8v8l9 5 9-5V8z"/><path d="m3 8 9 5 9-5"/><path d="m9 15 2 2 4-4"/>',
            // check em círculo: cliente aprovou
            approve: '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
            // escudo: garantia
            warranty: '<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M12 8v4l2 2"/>',
            // escudo com lupa: analisar garantia
            analyze: '<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/>'
        };

        const formatShortDate = (date) => {
            const [year, month, day] = String(date).split("-");
            return `${day}/${month}`;
        };

        const todayISO = (() => {
            const now = new Date();
            return [now.getFullYear(), String(now.getMonth() + 1).padStart(2, "0"), String(now.getDate()).padStart(2, "0")].join("-");
        })();

        const trackingLink = (item) => `${BASE_URL}/acompanhar/${item.tracking_code}`;

        // Mensagem do WhatsApp de acordo com o status da O.S
        const whatsappLink = (item) => {
            let phone = String(item.phone || "").replace(/\D/g, "");
            if (phone.length == 10 || phone.length == 11) phone = "55" + phone;

            const firstName = String(item.name || "").trim().split(" ")[0];

            // Texto configurado em Configurações > Mensagens, com as variáveis trocadas
            const variables = {
                cliente: firstName,
                aparelho: item.model,
                os: item.id,
                valor: formatMoney(item.price),
                link: trackingLink(item),
                loja: STORE_NAME
            };
            const template = (typeof WHATSAPP_TEMPLATES !== "undefined" && WHATSAPP_TEMPLATES[item.status]) || "";
            const message = template.replace(/\{(cliente|aparelho|os|valor|link|loja)\}/g, (match, key) => variables[key]);

            return `https://wa.me/${phone}?text=${encodeURIComponent(message)}`;
        };

        const whatsappIcon = `<svg viewBox="0 0 24 24" width="20" height="20" fill="#fff" aria-hidden="true"><path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38a9.9 9.9 0 0 0 4.74 1.2c5.46 0 9.91-4.45 9.91-9.91S17.5 2 12.04 2zm5.8 14.03c-.25.69-1.44 1.33-2 1.39-.52.06-1.17.08-1.89-.12-.43-.14-1-.32-1.71-.63-3-1.3-4.97-4.32-5.12-4.52-.15-.2-1.22-1.62-1.22-3.1 0-1.47.77-2.2 1.05-2.5.27-.3.6-.37.8-.37h.57c.19 0 .43-.07.67.51.25.6.84 2.07.92 2.22.07.15.12.32.02.52-.1.2-.15.32-.3.5-.15.17-.31.39-.45.52-.15.15-.3.31-.13.61.17.3.77 1.27 1.65 2.06 1.14 1.01 2.1 1.33 2.4 1.48.3.15.47.12.65-.07.17-.2.75-.87.95-1.17.2-.3.4-.25.67-.15.27.1 1.74.82 2.04.97.3.15.5.22.57.35.08.12.08.72-.17 1.4z"/></svg>`;

        // Ações disponíveis de acordo com o status atual da O.S
        const actions = (item) => {
            let html = `
            <a href="${whatsappLink(item)}" target="_blank" rel="noopener" title="Enviar atualização pelo WhatsApp">
                <button class="button button-whatsapp" type="button" aria-label="Enviar atualização pelo WhatsApp">${whatsappIcon}</button>
            </a>
`;

            html += button("", "eye.png", "Ver detalhes", `openOrderDetails(${item.id})`);

            if (!["concluida", "entregue"].includes(item.status)) {
                html += button(`${BASE_URL}/servicos/edit/${item.id}`, "edit.png", "Editar");
            }

            if (item.status == "aguardando_aprovacao") {
                html += svgButton("", ICONS.approve, "Cliente aprovou (por telefone/pessoalmente)", `confirmAlert('approve', 'order', ${item.id})`);
                html += button("", "close.png", "Cliente recusou / cancelar", `confirmAlert('status', 'order', ${item.id}, 'cancelada')`);
            }

            if (item.status == "concluida") {
                html += svgButton("", ICONS.deliver, "Entregar e receber", `openDelivery(${item.id})`);
            }

            // Entregue com valor em aberto: receber o restante
            if (item.status == "entregue" && openBalance(item) > 0) {
                html += svgButton("", ICONS.receive, "Receber o que falta", `openOrderPayment(${item.id}, ${openBalance(item)})`);
            }

            if (item.status == "aberta") {
                html += button("", "tool.png", "Iniciar serviço", `confirmAlert('status', 'order', ${item.id}, 'em_andamento')`);
            }

            if (item.status == "aberta" || item.status == "em_andamento") {
                html += button("", "verification.png", "Concluir", `confirmAlert('status', 'order', ${item.id}, 'concluida')`);
                html += button("", "close.png", "Cancelar", `confirmAlert('status', 'order', ${item.id}, 'cancelada')`);
            }

            if (item.status == "cancelada") {
                html += button("", "add.png", "Reabrir", `confirmAlert('status', 'order', ${item.id}, 'aberta')`);
            }

            // Garantia: retorno de aparelho entregue / análise de um retorno
            if (item.status == "entregue") {
                html += svgButton("", ICONS.warranty, item.in_warranty == 1 ? "Retorno em garantia" : "Registrar retorno (garantia vencida)", `openWarrantyReturn(${item.id})`);
            }

            if (item.warranty_of && item.warranty_result == "analise" && !["concluida", "entregue", "cancelada"].includes(item.status)) {
                html += svgButton("", ICONS.analyze, "Registrar análise da garantia", `openWarrantyDecision(${item.id})`);
            }

            if (CAN.os_apagar) {
                html += button("", "trash.png", "Excluir", `confirmAlert('delete', 'order', ${item.id})`);
            }

            return html;
        };

        const renderItems = (filteredList) => {
            items.innerHTML = "";

            if (filteredList.length == 0) {
                items.innerHTML = `<div class="item flex center"><h3 class="item-title">Nenhuma O.S encontrada com esse filtro.</h3></div>`;
                return;
            }

            filteredList.forEach(item => {
                const profit = Number(item.price) - Number(item.parts_cost);

                items.innerHTML += `
                <div class="item order-card">
                    <div class="item-desc order-open" data-id="${item.id}" title="Ver detalhes da O.S" role="button" tabindex="0">
                        <h3 class="item-title">O.S #${item.id} <span class="badge badge-${item.status}">${ORDER_STATUS[item.status]}</span></h3>
                        <p class="order-line"><strong>${escapeHTML(item.name)}</strong> &middot; ${escapeHTML(item.model)}</p>
                        <p class="order-line order-muted">${escapeHTML(item.service)}</p>
                        <p class="order-tags">
                            ${item.deadline && !["concluida", "entregue", "cancelada"].includes(item.status)
                                ? `<span class="tag ${item.is_late == 1 ? "tag-late" : (item.deadline == todayISO ? "tag-today" : "")}">${item.is_late == 1 ? "Atrasada · " : (item.deadline == todayISO ? "Entrega hoje · " : "Prazo ")}${formatShortDate(item.deadline)}</span>` : ""}
                            ${item.approval == "aprovado" ? `<span class="tag tag-ok">Orçamento aprovado</span>` : ""}
                            ${item.warranty_of ? `<span class="tag tag-warranty-${item.warranty_result}">${item.warranty_result == "negada" && String(item.warranty_note).indexOf("vencida") >= 0 ? "Retorno fora da garantia" : (WARRANTY_RESULTS[item.warranty_result] || "Garantia")} &middot; O.S #${item.warranty_of}</span>` : ""}
                            ${item.status == "entregue" && item.warranty_until ? `<span class="tag ${item.in_warranty == 1 ? "tag-warranty-ok" : ""}">${item.in_warranty == 1 ? "Garantia até " + formatShortDate(item.warranty_until) : "Garantia vencida"}</span>` : ""}
                            ${item.signed_at ? `<span class="tag tag-signed" title="Assinada pelo cliente">✍ Assinada</span>` : ""}
                            ${Number(item.returns_count) > 0 ? `<span class="tag tag-late">${item.returns_count} retorno${item.returns_count > 1 ? "s" : ""}</span>` : ""}
                            ${Number(item.photos_count) > 0 ? `<span class="tag">${item.photos_count} foto${item.photos_count > 1 ? "s" : ""}</span>` : ""}
                            ${item.status == "entregue" && openBalance(item) > 0 ? `<span class="tag tag-late">A receber ${formatMoney(openBalance(item))}</span>` : ""}
                            ${!["entregue", "cancelada"].includes(item.status) && Number(item.paid) > 0 ? `<span class="tag tag-ok">Sinal ${formatMoney(item.paid)}</span>` : ""}
                            ${item.technician_name ? `<span class="tag" title="Técnico responsável">🔧 ${escapeHTML(item.technician_name)}</span>` : ""}
                            <span class="tag tag-money">${formatMoney(item.price)}${CAN.financeiro && (Number(item.parts_cost) > 0 || Number(item.price) > 0) ? ` &middot; lucro ${formatMoney(profit)}` : ""}</span>
                        </p>
                    </div>
                    <div class="item-action">${actions(item)}</div>
                </div>
                `;
            });
        };

        const updateCounters = () => {
            document.getElementById("count-all").textContent = data.length;

            Object.keys(ORDER_STATUS).forEach(status => {
                document.getElementById(`count-${status}`).textContent = data.filter(item => item.status == status).length;
            });

            document.getElementById("count-late").textContent = data.filter(item => item.is_late == 1).length;
            document.getElementById("count-warranty").textContent = data.filter(item => item.warranty_of && !["entregue", "cancelada"].includes(item.status)).length;
            const mine = document.getElementById("count-mine");
            if (mine) mine.textContent = data.filter(item => Number(item.technician) === USER_ID && !["entregue", "cancelada"].includes(item.status)).length;
        };

        const applyFilters = () => {
            const searchTerms = searchInput.value.toLowerCase().split(' ').filter(term => term.trim() !== '');

            const filteredList = data.filter(item => {
                const text = `#${item.id} ${item.id} ${item.warranty_of ? "garantia retorno" : ""} ${item.technician_name ?? ""} ${item.name} ${item.cpf} ${item.phone} ${item.model} ${item.imei} ${item.defect} ${item.service} ${item.parts_list ?? ""}`.toLowerCase();
                const matchesSearch = searchTerms.every(term => text.includes(term));
                const matchesStatus = currentStatus === "" || item.status == currentStatus || (currentStatus == "late" && item.is_late == 1)
                    || (currentStatus == "warranty" && item.warranty_of && !["entregue", "cancelada"].includes(item.status))
                    || (currentStatus == "mine" && Number(item.technician) === USER_ID && !["entregue", "cancelada"].includes(item.status));

                return matchesSearch && matchesStatus;
            });

            renderItems(filteredList);
        };

        statusButtons.forEach(chip => {
            chip.addEventListener("click", () => {
                statusButtons.forEach(other => other.classList.remove("active"));
                chip.classList.add("active");
                currentStatus = chip.dataset.status;
                applyFilters();
            });
        });

        searchInput.addEventListener("input", applyFilters);

        // Clicar no card (fora dos botões) abre os detalhes
        items.addEventListener("click", (event) => {
            const card = event.target.closest(".order-open");
            if (card && !event.target.closest("a")) openOrderDetails(card.dataset.id);
        });
        items.addEventListener("keydown", (event) => {
            const card = event.target.closest(".order-open");
            if (card && event.key === "Enter") openOrderDetails(card.dataset.id);
        });

        // O modal de detalhes usa a mesma mensagem de WhatsApp do card
        window.orderWhatsappLink = whatsappLink;

        updateCounters();

        // Filtro vindo do painel: /servicos?status=late
        const initialStatus = new URLSearchParams(window.location.search).get("status");
        const initialChip = initialStatus !== null ? document.querySelector(`#status-filter .chip[data-status="${initialStatus}"]`) : null;

        if (initialChip) {
            initialChip.click();
        } else {
            renderItems(data);
        }
    })
    .catch(error => {
        console.error('Erro na requisição:', error);
    });
}


// Copia o link da página de acompanhamento para colar onde quiser
function copyTrackingLink(button, link) {
    const done = () => {
        const original = button.innerHTML;
        button.innerHTML = "Copiado!";
        setTimeout(() => button.innerHTML = original, 1500);
    };

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(link).then(done);
    } else {
        // http sem SSL (ex.: localhost na rede) não libera a área de transferência moderna
        const field = document.createElement("textarea");
        field.value = link;
        document.body.appendChild(field);
        field.select();
        document.execCommand("copy");
        field.remove();
        done();
    }
}
