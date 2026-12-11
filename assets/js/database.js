// Tela de cadastros auxiliares: abas, busca, adicionar, renomear e apagar sem recarregar
if (typeof DB_TABLES !== "undefined") {
    const list = document.getElementById("db-list");
    const tabs = document.getElementById("db-tabs");
    const addForm = document.getElementById("db-add");
    const addInput = document.getElementById("db-add-input");
    const searchInput = document.getElementById("db-search");
    const message = document.getElementById("db-message");
    const summary = document.getElementById("db-summary");
    const filterBar = document.getElementById("db-filter");
    let filter = "";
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

    const ICON = {
        edit: '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        trash: '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/>',
        hide: '<path d="M17.9 17.9A10 10 0 0 1 12 20c-6.5 0-10-8-10-8a18 18 0 0 1 5.1-5.9M9.9 4.2A9 9 0 0 1 12 4c6.5 0 10 8 10 8a18 18 0 0 1-2.2 3.2"/><path d="M1 1l22 22"/>',
        show: '<path d="M2 12s3.5-8 10-8 10 8 10 8-3.5 8-10 8S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        flag: '<path d="M4 22V4a1 1 0 0 1 1-1h12l-2 4 2 4H5"/>'
    };
    const icon = (path) => `<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${path}</svg>`;

    const render = () => {
        const info = DB_TABLES[current];
        const term = searchInput.value.trim().toLowerCase();
        const items = info.items.filter(item => {
            if (!item.value.toLowerCase().includes(term)) return false;
            if (filter === "hidden") return item.hidden;
            if (item.hidden) return false;
            if (filter === "global") return item.global;
            if (filter === "own") return !item.global;
            return true;
        });

        tabs.querySelectorAll(".db-tab").forEach(tab => tab.classList.toggle("active", tab.dataset.table == current));
        document.querySelector(`[data-count="${current}"]`).textContent = info.items.filter(item => !item.hidden).length;
        addInput.placeholder = `Adicionar ${info.label.toLowerCase()} na sua loja...`;
        addInput.maxLength = info.max;

        const own = info.items.filter(item => !item.global).length;
        const hidden = info.items.filter(item => item.hidden).length;
        summary.textContent = `${info.items.length - own} do catálogo · ${own} da sua loja${hidden ? ` · ${hidden} oculto(s)` : ""}`;

        if (items.length == 0) {
            list.innerHTML = `<p class="empty">${term ? "Nada encontrado nesta busca." : (filter === "hidden" ? "Nenhum item oculto." : (filter === "own" ? "Sua loja ainda não adicionou itens próprios nesta lista." : "Nenhum valor cadastrado ainda."))}</p>`;
            return;
        }

        list.innerHTML = items.map(item => {
            // Técnico: só consulta e cadastra; renomear/ocultar/apagar é para dono e gerente
            const actions = !CAN.cadastros ? (item.global ? `
                    <button type="button" class="icon-button" data-action="suggest" title="Sugerir correção ao administrador" aria-label="Sugerir correção">${icon(ICON.flag)}</button>` : "") : item.global && !DB_IS_ADMIN ? `
                    <button type="button" class="icon-button" data-action="suggest" title="Sugerir correção ao administrador" aria-label="Sugerir correção">${icon(ICON.flag)}</button>
                    <button type="button" class="icon-button" data-action="${item.hidden ? "show" : "hide"}" title="${item.hidden ? "Mostrar de novo nas listas" : "Ocultar da minha loja (não uso)"}" aria-label="${item.hidden ? "Mostrar" : "Ocultar"}">${icon(item.hidden ? ICON.show : ICON.hide)}</button>` : `
                    <button type="button" class="icon-button" data-action="edit" title="Renomear" aria-label="Renomear">${icon(ICON.edit)}</button>
                    ${item.global ? `<button type="button" class="icon-button" data-action="${item.hidden ? "show" : "hide"}" title="${item.hidden ? "Mostrar" : "Ocultar da minha loja"}" aria-label="Ocultar">${icon(item.hidden ? ICON.show : ICON.hide)}</button>` : `
                    <button type="button" class="icon-button danger" data-action="delete" ${item.used > 0 ? `disabled title="Em uso: não pode ser apagado"` : `title="Apagar"`} aria-label="Apagar">${icon(ICON.trash)}</button>`}`;

            return `
            <div class="db-row ${item.hidden ? "db-hidden" : ""}" data-id="${item.id}">
                <div class="db-value">
                    <strong>${item.global ? `<span class="db-lock" title="Catálogo padrão (todas as lojas)">🔒</span>` : ""}${escape(item.value)}</strong>
                    <span class="db-usage ${item.used > 0 ? "used" : ""}">${usageText(item.used)}${item.global ? "" : " · só da sua loja"}</span>
                </div>
                <div class="db-actions">${actions}</div>
            </div>`;
        }).join("");
    };

    filterBar.addEventListener("click", (event) => {
        const chip = event.target.closest(".chip");
        if (!chip) return;
        filterBar.querySelectorAll(".chip").forEach(other => other.classList.toggle("active", other === chip));
        filter = chip.dataset.filter;
        render();
    });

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

                addInput.value = "";

                if (data.existing) {
                    // Já existia (catálogo ou loja): só volta a aparecer se estava oculto
                    const existing = DB_TABLES[current].items.find(entry => entry.id == data.id);
                    if (existing) existing.hidden = false;
                    render();
                    list.querySelector(`[data-id="${data.id}"]`)?.classList.add("flash");
                    showToast(data.message, "success");
                    return;
                }

                DB_TABLES[current].items.push({ id: data.id, value: data.value, used: 0, global: !!data.global, hidden: false });
                sortItems(current);
                render();
                list.querySelector(`[data-id="${data.id}"]`)?.classList.add("flash");
                showToast(`"${data.value}" adicionado${data.global ? " ao catálogo padrão" : " na sua loja"}.`);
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

        if (button.dataset.action == "hide" || button.dataset.action == "show") {
            const hidden = button.dataset.action == "hide";
            post(`${BASE_URL}/database/ocultarAjax`, { table: current, id, hidden: hidden ? 1 : "" }).then(data => {
                if (!data.ok) return showToast(data.message, "error");
                item.hidden = hidden;
                render();
                showToast(hidden ? `"${item.value}" não aparece mais nas listas da sua loja.` : `"${item.value}" voltou para as listas.`);
            });
        }

        if (button.dataset.action == "suggest") {
            const modal = openModal({
                title: "Sugerir correção",
                html: `
                    <form class="quick-form">
                        <p class="form-hint">"${escape(item.value)}" é do catálogo padrão, usado por todas as lojas. Escreva como deveria ficar e o administrador do sistema avalia.</p>
                        <label class="label" for="suggest-value">Nome correto</label>
                        <input class="input" type="text" id="suggest-value" maxlength="150" />
                        <div class="validate-message quick-message"></div>
                        <div class="modal-actions">
                            <button type="button" class="button button-secondary" data-cancel>Cancelar</button>
                            <button type="submit" class="button button-primary">Enviar sugestão</button>
                        </div>
                    </form>`
            });
            const form = modal.body.querySelector("form");
            const input = form.querySelector("input");
            input.value = item.value;
            input.focus();
            form.querySelector("[data-cancel]").addEventListener("click", modal.close);
            form.addEventListener("submit", (submit) => {
                submit.preventDefault();
                const value = input.value.trim();
                if (!value || value === item.value) return form.querySelector(".quick-message").textContent = "Escreva a correção.";
                post(`${BASE_URL}/database/sugerirAjax`, { table: current, id, value }).then(data => {
                    if (!data.ok) return form.querySelector(".quick-message").textContent = data.message;
                    modal.close();
                    showToast("Sugestão enviada. Obrigado!");
                });
            });
        }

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
