if (window.location.href == `${BASE_URL}/servicos` || window.location.href == `${BASE_URL}/servicos/`) {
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

        const trackingLink = (item) => `${BASE_URL}/acompanhar/${item.tracking_code}`;

        // Mensagem do WhatsApp de acordo com o status da O.S
        const whatsappLink = (item) => {
            let phone = String(item.phone || "").replace(/\D/g, "");
            if (phone.length == 10 || phone.length == 11) phone = "55" + phone;

            const firstName = String(item.name || "").trim().split(" ")[0];
            const link = trackingLink(item);
            const messages = {
                aberta: `Olá ${firstName}! Recebemos seu ${item.model} aqui na ${STORE_NAME} (O.S #${item.id}). Você pode acompanhar o serviço em tempo real por este link: ${link}`,
                em_andamento: `Olá ${firstName}! Seu ${item.model} já está em manutenção. Acompanhe por aqui: ${link}`,
                concluida: `Olá ${firstName}! Seu ${item.model} está pronto para retirada!${Number(item.price) > 0 ? ` Valor: ${formatMoney(item.price)}.` : ""} Detalhes: ${link}`,
                cancelada: `Olá ${firstName}, o serviço do seu ${item.model} (O.S #${item.id}) foi cancelado. Qualquer dúvida, estamos à disposição.`
            };

            return `https://wa.me/${phone}?text=${encodeURIComponent(messages[item.status])}`;
        };

        const whatsappIcon = `<svg viewBox="0 0 24 24" width="20" height="20" fill="#fff" aria-hidden="true"><path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38a9.9 9.9 0 0 0 4.74 1.2c5.46 0 9.91-4.45 9.91-9.91S17.5 2 12.04 2zm5.8 14.03c-.25.69-1.44 1.33-2 1.39-.52.06-1.17.08-1.89-.12-.43-.14-1-.32-1.71-.63-3-1.3-4.97-4.32-5.12-4.52-.15-.2-1.22-1.62-1.22-3.1 0-1.47.77-2.2 1.05-2.5.27-.3.6-.37.8-.37h.57c.19 0 .43-.07.67.51.25.6.84 2.07.92 2.22.07.15.12.32.02.52-.1.2-.15.32-.3.5-.15.17-.31.39-.45.52-.15.15-.3.31-.13.61.17.3.77 1.27 1.65 2.06 1.14 1.01 2.1 1.33 2.4 1.48.3.15.47.12.65-.07.17-.2.75-.87.95-1.17.2-.3.4-.25.67-.15.27.1 1.74.82 2.04.97.3.15.5.22.57.35.08.12.08.72-.17 1.4z"/></svg>`;

        // Ações disponíveis de acordo com o status atual da O.S
        const actions = (item) => {
            let html = `
            <a href="${whatsappLink(item)}" target="_blank" rel="noopener" title="Enviar atualização pelo WhatsApp">
                <button class="button button-whatsapp" type="button" aria-label="Enviar atualização pelo WhatsApp">${whatsappIcon}</button>
            </a>
            <a title="Copiar link de acompanhamento">
                <button class="button" type="button" aria-label="Copiar link de acompanhamento" onclick="copyTrackingLink(this, '${trackingLink(item)}')">
                    <img class="icon" src="${BASE_URL}/assets/media/clipboard.png" alt="" />
                </button>
            </a>`;

            html += button(`${BASE_URL}/servicos/imprimir/${item.id}`, "eye.png", "Visualizar / imprimir");

            if (item.status != "concluida") {
                html += button(`${BASE_URL}/servicos/edit/${item.id}`, "edit.png", "Editar");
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

            html += button("", "trash.png", "Excluir", `confirmAlert('delete', 'order', ${item.id})`);

            return html;
        };

        const renderItems = (filteredList) => {
            items.innerHTML = "";

            if (filteredList.length == 0) {
                items.innerHTML = `<div class="item flex center"><h3 class="item-title">Nenhuma O.S encontrada com esse filtro.</h3></div>`;
                return;
            }

            filteredList.forEach(item => {
                items.innerHTML += `
                <div class="item">
                    <div class="item-desc">
                        <h3 class="item-title">O.S #${item.id} <span class="badge badge-${item.status}">${ORDER_STATUS[item.status]}</span></h3>
                        <p><strong>${escapeHTML(item.name)}</strong> &middot; ${escapeHTML(item.phone)}</p>
                        <p>Aparelho: ${escapeHTML(item.model)}${item.imei ? ` &middot; IMEI ${escapeHTML(item.imei)}` : ""}</p>
                        <p>Defeito: ${escapeHTML(item.defect)}</p>
                        <p>Serviço: ${escapeHTML(item.service)}</p>
                        ${item.parts_list ? `<p>Peças: ${escapeHTML(item.parts_list)}</p>` : ""}
                        <p>Entrada em ${formatDate(item.created_at)} &middot; Acompanhamento: <a class="tracking-link" href="${trackingLink(item)}" target="_blank" rel="noopener">${item.tracking_code}</a></p>
                        <div class="order-totals">
                            <div><span>Custo das peças</span><strong>${formatMoney(item.parts_cost)}</strong></div>
                            <div><span>Lucro</span><strong class="${Number(item.price) - Number(item.parts_cost) < 0 ? "negative" : "profit"}">${formatMoney(Number(item.price) - Number(item.parts_cost))}</strong></div>
                            <div><span>Total cobrado</span><strong>${formatMoney(item.price)}</strong></div>
                        </div>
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
        };

        const applyFilters = () => {
            const searchTerms = searchInput.value.toLowerCase().split(' ').filter(term => term.trim() !== '');

            const filteredList = data.filter(item => {
                const text = `#${item.id} ${item.id} ${item.name} ${item.cpf} ${item.phone} ${item.model} ${item.imei} ${item.defect} ${item.service} ${item.parts_list ?? ""}`.toLowerCase();
                const matchesSearch = searchTerms.every(term => text.includes(term));
                const matchesStatus = currentStatus === "" || item.status == currentStatus;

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

        updateCounters();
        renderItems(data);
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
