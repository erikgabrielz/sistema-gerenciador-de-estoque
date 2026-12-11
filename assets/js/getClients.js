if (window.location.pathname == "/clientes" || window.location.pathname == "/clientes/") {
    fetch(`${BASE_URL}/clientes/getClients`, {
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

        let items = document.querySelector("#home-items");
        let searchInput = document.querySelector("#search");

        if (data.status == 204) {
            document.getElementById('item-title').innerHTML = data.data;
            return;
        }

        const { escape, valueOrDash, whatsappNumber } = modalUtils;

        // Card compacto: nome, telefone e cidade. O resto fica no modal.
        const renderItems = (filteredList) => {
            if (filteredList.length == 0) {
                items.innerHTML = `<div class="item flex center"><h3 class="item-title">Nenhum cliente encontrado.</h3></div>`;
                return;
            }

            items.innerHTML = filteredList.map(item => {
                const phone = whatsappNumber(item.phone);
                const city = valueOrDash(item.city) != "—" ? `${escape(item.city)}/${escape(item.uf)}` : "";

                return `
                <div class="item client-card">
                    <div class="item-desc client-open" data-id="${item.id}" title="Ver detalhes do cliente" role="button" tabindex="0">
                        <h3 class="item-title">${escape(item.name)}</h3>
                        <p class="order-line">${escape(item.phone)}${city ? ` &middot; ${city}` : ""}</p>
                    </div>
                    <div class="item-action">
                        ${phone ? `<a href="https://wa.me/${phone}" target="_blank" rel="noopener" title="Conversar no WhatsApp"><button class="button button-whatsapp" aria-label="WhatsApp"><svg viewBox="0 0 24 24" width="18" height="18" fill="#fff" aria-hidden="true"><path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38a9.9 9.9 0 0 0 4.74 1.2c5.46 0 9.91-4.45 9.91-9.91S17.5 2 12.04 2zm5.8 14.03c-.25.69-1.44 1.33-2 1.39-.52.06-1.17.08-1.89-.12-.43-.14-1-.32-1.71-.63-3-1.3-4.97-4.32-5.12-4.52-.15-.2-1.22-1.62-1.22-3.1 0-1.47.77-2.2 1.05-2.5.27-.3.6-.37.8-.37h.57c.19 0 .43-.07.67.51.25.6.84 2.07.92 2.22.07.15.12.32.02.52-.1.2-.15.32-.3.5-.15.17-.31.39-.45.52-.15.15-.3.31-.13.61.17.3.77 1.27 1.65 2.06 1.14 1.01 2.1 1.33 2.4 1.48.3.15.47.12.65-.07.17-.2.75-.87.95-1.17.2-.3.4-.25.67-.15.27.1 1.74.82 2.04.97.3.15.5.22.57.35.08.12.08.72-.17 1.4z"/></svg></button></a>` : ""}
                        <a title="Ver detalhes"><button class="button" aria-label="Ver detalhes" onclick="openClientDetails(${item.id})"><img class="icon" src="${BASE_URL}/assets/media/eye.png" alt="" /></button></a>
                        <a href="${BASE_URL}/servicos/newOrder/${item.id}" title="Nova O.S para este cliente"><button class="button" aria-label="Nova O.S"><img class="icon" src="${BASE_URL}/assets/media/clipboard.png" alt="" /></button></a>
                        <a href="${BASE_URL}/clientes/edit/${item.id}" title="Editar cliente"><button class="button" aria-label="Editar cliente"><img class="icon" src="${BASE_URL}/assets/media/edit.png" alt="" /></button></a>
                        ${CAN.clientes_apagar ? `<a title="Excluir cliente"><button class="button" aria-label="Excluir cliente" data-delete="${item.id}"><img class="icon" src="${BASE_URL}/assets/media/trash.png" alt="" /></button></a>` : ""}
                    </div>
                </div>`;
            }).join("");
        };

        renderItems(data);

        items.addEventListener("click", (event) => {
            const deleteButton = event.target.closest("[data-delete]");
            if (deleteButton) {
                const client = data.find(item => item.id == deleteButton.dataset.delete);
                confirmAlert('delete', 'client', client.id, client.name);
                return;
            }

            const card = event.target.closest(".client-open");
            if (card) openClientDetails(card.dataset.id);
        });

        items.addEventListener("keydown", (event) => {
            const card = event.target.closest(".client-open");
            if (card && event.key === "Enter") openClientDetails(card.dataset.id);
        });

        searchInput.addEventListener("input", () => {
            const searchTerms = searchInput.value.toLowerCase().split(' ').filter(term => term.trim() !== '');

            const filteredList = data.filter(item => {
                const text = `${item.name} ${item.cpf} ${item.email} ${item.phone} ${item.city}`.toLowerCase();
                return searchTerms.every(term => text.includes(term));
            });

            renderItems(filteredList);
        });
    })
    .catch(error => {
        console.error("Requisição não realizada!", error);
    });
}

// Modal do cliente: dados completos + histórico de O.S
function openClientDetails(id) {
    const modal = openModal({ title: "Cliente", html: modalUtils.loading(), wide: true });
    const { escape, money, dateTime, valueOrDash, whatsappNumber } = modalUtils;

    fetch(`${BASE_URL}/clientes/detalhes/${id}`, { cache: "no-store" })
        .then(response => response.json())
        .then(data => {
            if (!data.found) {
                modal.body.innerHTML = `<p class="empty">Cliente não encontrado.</p>`;
                return;
            }

            const c = data.client;
            const phone = whatsappNumber(c.phone);
            modal.element.querySelector("h3").textContent = c.name;

            const address = [c.street, c.number, c.district].map(valueOrDash).filter(v => v != "—").join(", ");
            const city = valueOrDash(c.city) != "—" ? `${escape(c.city)}/${escape(c.uf)}` : "";

            modal.body.innerHTML = `
                <div class="details-grid">
                    <section class="details-card">
                        <h4>Contato</h4>
                        <p class="details-strong">${escape(c.phone)}</p>
                        <p class="details-muted">E-mail: ${valueOrDash(c.email)}</p>
                        <p class="details-muted">CPF/CNPJ: ${valueOrDash(c.cpf)}</p>
                        <p class="details-muted">Cliente desde ${dateTime(c.created_at).split(" ")[0]}</p>
                    </section>

                    <section class="details-card">
                        <h4>Endereço</h4>
                        <p>${address || "—"}</p>
                        <p class="details-muted">${city}${valueOrDash(c.cep) != "—" ? ` &middot; CEP ${escape(c.cep)}` : ""}</p>
                    </section>
                </div>

                <div class="client-stats">
                    <div><span>Ordens de serviço</span><strong>${data.orders.length}</strong></div>
                    <div><span>Total gasto</span><strong>${money(data.total_spent)}</strong></div>
                    <div><span>Última visita</span><strong>${data.orders.length ? dateTime(data.orders[0].created_at).split(" ")[0] : "—"}</strong></div>
                </div>

                <section class="details-section">
                    <h4>Histórico de O.S</h4>
                    ${data.orders.length ? `
                    <div class="client-orders">
                        ${data.orders.map(order => `
                            <button type="button" class="client-order" onclick="openOrderDetails(${order.id})">
                                <div>
                                    <strong>#${order.id} &middot; ${escape(order.model)}</strong>
                                    <span>${escape(order.service)}</span>
                                </div>
                                <div class="right">
                                    <span class="badge badge-${order.status}">${data.status_labels[order.status]}</span>
                                    <span>${money(order.price)} &middot; ${dateTime(order.created_at).split(" ")[0]}</span>
                                </div>
                            </button>`).join("")}
                    </div>` : `<p class="details-muted">Nenhuma O.S para este cliente ainda.</p>`}
                </section>

                <div class="modal-actions details-actions">
                    <a class="button button-secondary" href="${BASE_URL}/clientes/edit/${c.id}">Editar</a>
                    ${phone ? `<a class="button button-whatsapp" href="https://wa.me/${phone}" target="_blank" rel="noopener">WhatsApp</a>` : ""}
                    <a class="button button-primary" href="${BASE_URL}/servicos/newOrder/${c.id}">+ Nova O.S</a>
                </div>
            `;
        })
        .catch(() => {
            modal.body.innerHTML = `<p class="empty">Não foi possível carregar o cliente.</p>`;
        });
}
