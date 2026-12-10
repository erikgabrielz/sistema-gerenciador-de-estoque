// Tela de cadastros auxiliares: abas, busca, adicionar, renomear e apagar sem recarregar
if (typeof DB_TABLES !== "undefined") {
    const list = document.getElementById("db-list");
    const tabs = document.getElementById("db-tabs");
    const addForm = document.getElementById("db-add");
    const addInput = document.getElementById("db-add-input");
    const searchInput = document.getElementById("db-search");
    const message = document.getElementById("db-message");
    const summary = document.getElementById("db-summary");
    const { escape } = modalUtils;

    // Aba inicial: a do link (#table-Product) ou a primeira
    const fromHash = window.location.hash.replace("#table-", "");
    let current = DB_TABLES[fromHash] ? fromHash : Object.keys(DB_TABLES)[0];

    const post = (url, data) => {
        const body = new FormData();
        Object.entries(data).forEach(([key, value]) => body.append(key, value));
        return fetch(url, { method: "POST", body }).then(response => response.json());
    };

    const sortItems = (table) => {
        DB_TABLES[table].items.sort((a, b) => a.value.localeCompare(b.value, "pt-BR", { sensitivity: "base" }));
    };

    const usageText = (used) => used == 0 ? "sem uso" : `em uso em ${used} ${used == 1 ? "registro" : "registros"}`;

    const render = () => {
        const info = DB_TABLES[current];
        const term = searchInput.value.trim().toLowerCase();
        const items = info.items.filter(item => item.value.toLowerCase().includes(term));

        tabs.querySelectorAll(".db-tab").forEach(tab => tab.classList.toggle("active", tab.dataset.table == current));
        document.querySelector(`[data-count="${current}"]`).textContent = info.items.length;
        addInput.placeholder = `Adicionar ${info.label.toLowerCase()}...`;
        addInput.maxLength = info.max;

        const inUse = info.items.filter(item => item.used > 0).length;
        summary.textContent = `${info.items.length} cadastrado(s) · ${inUse} em uso`;

        if (items.length == 0) {
            list.innerHTML = `<p class="empty">${term ? "Nada encontrado nesta busca." : "Nenhum valor cadastrado ainda."}</p>`;
            return;
        }

        list.innerHTML = items.map(item => `
            <div class="db-row" data-id="${item.id}">
                <div class="db-value">
                    <strong>${escape(item.value)}</strong>
                    <span class="db-usage ${item.used > 0 ? "used" : ""}">${usageText(item.used)}</span>
                </div>
                <div class="db-actions">
                    <button type="button" class="icon-button" data-action="edit" title="Renomear" aria-label="Renomear">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
                    </button>
                    <button type="button" class="icon-button danger" data-action="delete" ${item.used > 0 ? `disabled title="Em uso: não pode ser apagado"` : `title="Apagar"`} aria-label="Apagar">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/></svg>
                    </button>
                </div>
            </div>`).join("");
    };

    const switchTo = (table) => {
        current = table;
        searchInput.value = "";
        message.textContent = "";
        history.replaceState(null, "", `#table-${table}`);
        render();
        addInput.focus();
    };

    tabs.addEventListener("click", (event) => {
        const tab = event.target.closest(".db-tab");
        if (tab) switchTo(tab.dataset.table);
    });

    searchInput.addEventListener("input", render);

    // Adicionar
    addForm.addEventListener("submit", (event) => {
        event.preventDefault();
        const value = addInput.value.trim();
        message.textContent = "";
        if (!value) return addInput.focus();

        post(`${BASE_URL}/database/salvarAjax`, { table: current, value })
            .then(data => {
                if (!data.ok) {
                    message.textContent = data.message;
                    return;
                }

                DB_TABLES[current].items.push({ id: data.id, value: data.value, used: 0 });
                sortItems(current);
                addInput.value = "";
                render();
                list.querySelector(`[data-id="${data.id}"]`)?.classList.add("flash");
                showToast(`"${data.value}" adicionado.`);
            })
            .catch(() => message.textContent = "Erro de conexão. Tente novamente.");
    });

    // Renomear (na própria linha) e apagar
    list.addEventListener("click", (event) => {
        const button = event.target.closest("[data-action]");
        if (!button) return;

        const row = button.closest(".db-row");
        const id = parseInt(row.dataset.id);
        const item = DB_TABLES[current].items.find(entry => entry.id == id);

        if (button.dataset.action == "edit") startEdit(row, item);

        if (button.dataset.action == "delete") {
            confirmModal({ title: "Apagar valor", message: `Apagar "${item.value}" de ${DB_TABLES[current].label}?`, confirmText: "Apagar", danger: true })
                .then(ok => {
                    if (!ok) return;
                    post(`${BASE_URL}/database/apagarAjax`, { table: current, id }).then(data => {
                        if (!data.ok) return showToast(data.message, "error");
                        DB_TABLES[current].items = DB_TABLES[current].items.filter(entry => entry.id != id);
                        render();
                        showToast(`"${item.value}" apagado.`);
                    });
                });
        }
    });

    const startEdit = (row, item) => {
        row.classList.add("editing");
        row.innerHTML = `
            <form class="db-edit">
                <input class="input" type="text" maxlength="${DB_TABLES[current].max}" />
                <button type="submit" class="button button-primary">Salvar</button>
                <button type="button" class="button button-secondary" data-cancel>Cancelar</button>
            </form>
            ${item.used > 0 ? `<small class="details-muted">A alteração vale para os ${item.used} registro(s) que usam este valor.</small>` : ""}`;

        const input = row.querySelector("input");
        input.value = item.value;
        input.focus();
        input.select();

        row.querySelector("[data-cancel]").addEventListener("click", render);
        input.addEventListener("keydown", (event) => { if (event.key === "Escape") render(); });

        row.querySelector("form").addEventListener("submit", (event) => {
            event.preventDefault();
            const value = input.value.trim();
            if (!value || value === item.value) return render();

            post(`${BASE_URL}/database/salvarAjax`, { table: current, id: item.id, value }).then(data => {
                if (!data.ok) return showToast(data.message, "error");
                item.value = data.value;
                sortItems(current);
                render();
                list.querySelector(`[data-id="${item.id}"]`)?.classList.add("flash");
                showToast("Alteração salva.");
            });
        });
    };

    Object.keys(DB_TABLES).forEach(sortItems);
    render();
}
