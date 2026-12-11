// Lista do estoque: indicadores, filtros e cards compactos
if (document.getElementById("stock-filter")) {
    fetch(`${BASE_URL}/home/getStock`, {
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
        const items = document.querySelector("#home-items");
        const searchInput = document.querySelector("#search");
        const filterButtons = document.querySelectorAll("#stock-filter .chip");
        const logged = typeof STOCK_LOGGED !== "undefined" && STOCK_LOGGED;
        const limit = typeof LOW_STOCK_LIMIT !== "undefined" ? LOW_STOCK_LIMIT : 1;
        let currentFilter = "";

        if (data.status == 204) {
            items.innerHTML = `
                <div class="empty-state">
                    <strong>Nenhum item no estoque ainda.</strong>
                    ${logged ? `<a class="button button-primary button-text" href="${BASE_URL}/home/add">+ Adicionar o primeiro item</a>` : ""}
                </div>`;
            return;
        }

        const { escape, money } = modalUtils;

        // "Não se aplica" não precisa aparecer
        const relevant = (value) => value && !/^n.{1,3}o se aplica$/i.test(String(value).trim());

        // Mínimo do próprio item ou o alerta geral da loja
        const minimum = (item) => item.min_quantity !== null && item.min_quantity !== undefined ? Number(item.min_quantity) : limit;
        const stockState = (item) => item.quantity <= 0 ? "out" : (item.quantity <= minimum(item) ? "low" : "ok");
        const salePrice = (item) => item.sale_price !== null && item.sale_price !== undefined ? Number(item.sale_price) : null;

        const updateCounters = () => {
            document.getElementById("count-all").textContent = data.length;
            document.getElementById("count-available").textContent = data.filter(item => item.quantity > 0).length;
            document.getElementById("count-out").textContent = data.filter(item => item.quantity <= 0).length;
            const low = document.getElementById("count-low");
            if (low) low.textContent = data.filter(item => stockState(item) == "low").length;

            if (document.getElementById("kpi-items")) {
                const units = data.reduce((total, item) => total + Number(item.quantity), 0);
                const value = data.reduce((total, item) => total + Math.max(0, Number(item.quantity)) * Number(item.price), 0);
                const out = data.filter(item => item.quantity <= 0).length;
                const lowCount = data.filter(item => stockState(item) == "low").length;

                document.getElementById("kpi-items").textContent = data.length;
                document.getElementById("kpi-units").textContent = units;
                document.getElementById("kpi-value").textContent = money(value);
                document.getElementById("kpi-out").textContent = out;
                document.getElementById("kpi-low").textContent = `${lowCount} com estoque baixo`;
            }
        };

        const renderItems = (list) => {
            if (list.length == 0) {
                items.innerHTML = `<div class="empty-state"><strong>Nada encontrado com esse filtro.</strong></div>`;
                return;
            }

            items.innerHTML = list.map(item => {
                const state = stockState(item);
                const tags = [
                    `<span class="tag">${escape(item.brand)}</span>`,
                    relevant(item.type) ? `<span class="tag">${escape(item.type)}</span>` : "",
                    relevant(item.extra) ? `<span class="tag">${escape(item.extra)}</span>` : "",
                    relevant(item.supplier) && logged ? `<span class="tag tag-soft">${escape(item.supplier)}</span>` : ""
                ].join("");

                return `
                <div class="stock-card stock-${state}">
                    <div class="stock-info">
                        <h3>${escape(item.category)} ${escape(item.product)}</h3>
                        <p class="order-tags">${tags}</p>
                    </div>
                    <div class="stock-numbers">
                        <span class="stock-qty">${state == "out" ? "Esgotado" : `${item.quantity} un.`}${state == "low" ? ` · mín. ${minimum(item)}` : ""}</span>
                        <strong title="Preço de venda">${salePrice(item) !== null ? money(salePrice(item)) : `<span class="details-muted">sem preço de venda</span>`}</strong>
                        ${CAN.financeiro || CAN.estoque_editar ? `<small class="stock-cost">custo ${money(item.price)}${salePrice(item) ? ` · margem ${Math.round((salePrice(item) - Number(item.price)) / salePrice(item) * 100)}%` : ""}</small>` : ""}
                    </div>
                    ${logged ? `
                    <div class="stock-actions">
                        ${item.quantity > 0 ? `<a class="button button-primary stock-sell" href="${BASE_URL}/caixa/pdv?item=${item.id}" title="Vender no PDV">Vender</a>` : (CAN.estoque_editar ? `<a class="button button-secondary stock-sell" href="${BASE_URL}/compras/nova?item=${item.id}" title="Registrar compra">Repor</a>` : `<span class="button button-secondary stock-sell" aria-disabled="true">Sem estoque</span>`)}
                        <button type="button" class="icon-button" data-history="${item.id}" title="Histórico (entradas e saídas)" aria-label="Histórico">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                        </button>
                        ${CAN.estoque_editar ? `<a class="icon-button" href="${BASE_URL}/home/edit/${item.id}" title="Editar item" aria-label="Editar item">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
                        </a>
                        <button type="button" class="icon-button danger" data-delete="${item.id}" title="Excluir item" aria-label="Excluir item">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/></svg>
                        </button>` : ""}
                    </div>` : ""}
                </div>`;
            }).join("");
        };

        const applyFilters = () => {
            const terms = searchInput.value.toLowerCase().split(" ").filter(term => term.trim() !== "");

            const filtered = data.filter(item => {
                const text = `${item.category} ${item.product} ${item.brand} ${item.extra} ${item.type} ${item.supplier}`.toLowerCase();
                const matchesSearch = terms.every(term => text.includes(term));
                const state = stockState(item);
                const matchesFilter = currentFilter === ""
                    || (currentFilter == "available" && item.quantity > 0)
                    || (currentFilter == "low" && state == "low")
                    || (currentFilter == "out" && state == "out");

                return matchesSearch && matchesFilter;
            });

            renderItems(filtered);
        };

        filterButtons.forEach(chip => {
            chip.addEventListener("click", () => {
                filterButtons.forEach(other => other.classList.remove("active"));
                chip.classList.add("active");
                currentFilter = chip.dataset.filter;
                applyFilters();
            });
        });

        searchInput.addEventListener("input", applyFilters);

        // Vender / excluir usam o modal de confirmação
        items.addEventListener("click", (event) => {
            const history = event.target.closest("[data-history]");
            if (history) { openStockHistory(history.dataset.history); return; }
            const sell = event.target.closest("[data-sell]");
            const remove = event.target.closest("[data-delete]");
            const item = data.find(entry => entry.id == (sell || remove)?.dataset[sell ? "sell" : "delete"]);
            if (!item) return;

            if (sell) confirmAlert("sell", "home", item.id, item.category, item.product);
            if (remove) confirmAlert("delete", "home", item.id, item.category, item.product);
        });

        updateCounters();

        // Filtro vindo de outro lugar: /?filtro=low
        const initial = new URLSearchParams(window.location.search).get("filtro");
        const initialChip = initial ? document.querySelector(`#stock-filter .chip[data-filter="${initial}"]`) : null;
        initialChip ? initialChip.click() : renderItems(data);
    })
    .catch(error => {
        console.error('Erro na requisição:', error);
        const items = document.querySelector("#home-items");
        if (items) {
            items.innerHTML = `
                <div class="empty-state">
                    <strong>Não foi possível carregar o estoque.</strong>
                    <span>Verifique se o MySQL está ligado no XAMPP e recarregue a página.</span>
                    <a class="button button-secondary button-text" href="">Tentar de novo</a>
                </div>`;
        }
    });
}

// Histórico de um item: compras, vendas, uso em O.S e ajustes
function openStockHistory(id) {
    const modal = openModal({ title: "Histórico do item", html: modalUtils.loading(), wide: true });
    fetch(`${BASE_URL}/home/movimentos/${id}`, { cache: "no-store" }).then(r => r.json()).then(data => {
        if (!data.found) { modal.body.innerHTML = `<p class="empty">Item não encontrado.</p>`; return; }
        const { escape, money, dateTime } = modalUtils;
        modal.body.innerHTML = `
            <p><strong>${escape(data.item.name)}</strong> · ${data.item.quantity} em estoque</p>
            ${data.movements.length ? `
            <table class="details-table">
                ${data.movements.map(m => `
                    <tr>
                        <td>${dateTime(m.created)}<br><small>${escape(m.user_name || "")}</small></td>
                        <td>${escape(data.types[m.type] || m.type)}${m.ref ? ` · ${escape(m.ref)}` : ""}${m.note ? `<br><small>${escape(m.note)}</small>` : ""}</td>
                        <td class="right ${m.quantity < 0 ? "negative" : "positive"}">${m.quantity > 0 ? "+" : ""}${m.quantity}${m.unit_cost !== null ? `<br><small>${money(m.unit_cost)} un.</small>` : ""}</td>
                        <td class="right">saldo ${m.balance ?? "–"}</td>
                    </tr>`).join("")}
            </table>` : `<p class="empty">Sem movimentações registradas ainda (o histórico começa a partir desta atualização).</p>`}`;
    });
}
