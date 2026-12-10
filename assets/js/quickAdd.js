// Cadastro rápido em modal na tela da O.S: cliente e modelo de celular
// O item cadastrado já entra selecionado no campo, sem sair da página.

// Adiciona a opção no <select> (com select2) e seleciona
function selectNewOption(selectId, id, label) {
    const select = document.getElementById(selectId);
    if (!select) return;

    let option = select.querySelector(`option[value="${id}"]`);
    if (!option) {
        option = new Option(label, id);
        select.appendChild(option);
    }

    if (window.jQuery) {
        jQuery(select).val(String(id)).trigger("change");
    } else {
        select.value = id;
        select.dispatchEvent(new Event("input"));
    }
}

// Envia o formulário do modal por fetch e trata a resposta JSON
function submitQuickForm(form, url, onSuccess) {
    const button = form.querySelector('[type="submit"]');
    const message = form.querySelector(".quick-message");

    form.addEventListener("submit", (event) => {
        event.preventDefault();
        message.textContent = "";
        button.disabled = true;
        button.textContent = "Salvando...";

        fetch(url, { method: "POST", body: new FormData(form) })
            .then(response => response.json())
            .then(data => {
                if (data.ok) {
                    onSuccess(data);
                } else {
                    message.textContent = data.message || "Não foi possível salvar.";
                    if (data.field) form.querySelector(`[name="${data.field}"]`)?.focus();
                }
            })
            .catch(() => message.textContent = "Erro de conexão. Tente novamente.")
            .finally(() => {
                button.disabled = false;
                button.textContent = "Salvar";
            });
    });
}

function openQuickClient() {
    const modal = openModal({
        title: "Cadastrar cliente",
        html: `
            <form class="quick-form" novalidate>
                <label class="label" for="quick-name">Nome completo *</label>
                <input class="input" type="text" name="name" id="quick-name" maxlength="150" required autocomplete="off" />

                <label class="label" for="quick-phone">Telefone / WhatsApp *</label>
                <input class="input" type="tel" name="phone" id="quick-phone" required autocomplete="off" placeholder="(00) 00000-0000" />

                <div class="form-grid">
                    <div>
                        <label class="label" for="quick-cpf">CPF / CNPJ</label>
                        <input class="input" type="text" name="cpf" id="quick-cpf" autocomplete="off" />
                    </div>
                    <div>
                        <label class="label" for="quick-email">E-mail</label>
                        <input class="input" type="email" name="email" id="quick-email" autocomplete="off" />
                    </div>
                </div>

                <p class="form-hint">Endereço e outros dados podem ser completados depois em Clientes.</p>
                <div class="validate-message quick-message"></div>

                <div class="modal-actions">
                    <button type="button" class="button button-secondary" data-cancel>Cancelar</button>
                    <button type="submit" class="button button-primary">Salvar</button>
                </div>
            </form>`
    });

    const form = modal.body.querySelector("form");
    form.querySelector("[data-cancel]").addEventListener("click", modal.close);

    // Mesmas máscaras do cadastro completo
    if (window.IMask) {
        IMask(form.querySelector("#quick-phone"), { mask: "(00) 00000-0000" });
        IMask(form.querySelector("#quick-cpf"), {
            mask: [{ mask: "000.000.000-00" }, { mask: "00.000.000/0000-00" }],
            dispatch: (appended, dynamic) => (dynamic.value + appended).replace(/\D/g, "").length <= 11 ? dynamic.compiledMasks[0] : dynamic.compiledMasks[1]
        });
    }

    form.querySelector("#quick-name").focus();

    submitQuickForm(form, `${BASE_URL}/clientes/addClienteAjax`, (data) => {
        selectNewOption("client", data.id, data.label);
        modal.close();
        showToast("Cliente cadastrado e selecionado na O.S.");
    });
}

function openQuickModel() {
    const modal = openModal({
        title: "Cadastrar modelo de celular",
        html: `
            <form class="quick-form" novalidate>
                <label class="label" for="quick-model">Marca e modelo *</label>
                <input class="input" type="text" name="value" id="quick-model" maxlength="50" required autocomplete="off" placeholder="Ex.: Samsung Galaxy A54" />
                <div class="validate-message quick-message"></div>

                <div class="modal-actions">
                    <button type="button" class="button button-secondary" data-cancel>Cancelar</button>
                    <button type="submit" class="button button-primary">Salvar</button>
                </div>
            </form>`
    });

    const form = modal.body.querySelector("form");
    form.querySelector("[data-cancel]").addEventListener("click", modal.close);
    form.querySelector("#quick-model").focus();

    submitQuickForm(form, `${BASE_URL}/database/addModeloAjax`, (data) => {
        selectNewOption("product", data.id, data.label);
        modal.close();
        showToast(data.existing ? "Esse modelo já existia e foi selecionado." : "Modelo cadastrado e selecionado na O.S.");
    });
}

// Cadastro rápido de qualquer tabela auxiliar (marca, categoria, tipo...) no estoque
function openQuickValue(table, label, selectId) {
    const modal = openModal({
        title: `Cadastrar ${label.toLowerCase()}`,
        html: `
            <form class="quick-form" novalidate>
                <label class="label" for="quick-value">${modalUtils.escape(label)} *</label>
                <input class="input" type="text" name="value" id="quick-value" required autocomplete="off" />
                <input type="hidden" name="table" value="${modalUtils.escape(table)}" />
                <div class="validate-message quick-message"></div>

                <div class="modal-actions">
                    <button type="button" class="button button-secondary" data-cancel>Cancelar</button>
                    <button type="submit" class="button button-primary">Salvar</button>
                </div>
            </form>`
    });

    const form = modal.body.querySelector("form");
    form.querySelector("[data-cancel]").addEventListener("click", modal.close);
    form.querySelector("#quick-value").focus();

    submitQuickForm(form, `${BASE_URL}/database/salvarAjax`, (data) => {
        selectNewOption(selectId, data.id, data.value);
        modal.close();
        showToast(`${label} "${data.value}" cadastrado e selecionado.`);
    });
}

document.querySelectorAll("[data-quick-table]").forEach(button => {
    button.addEventListener("click", () => openQuickValue(button.dataset.quickTable, button.dataset.quickLabel, button.dataset.quickTable));
});

// Aviso rápido no canto da tela (mesmo visual das mensagens do sistema)
function showToast(text, type = "success") {
    document.querySelectorAll(".alert-msg.js-toast").forEach(element => element.remove());

    const toast = document.createElement("article");
    toast.className = `alert-msg ${type} js-toast`;
    toast.innerHTML = "<div></div>";
    toast.firstChild.textContent = text;
    document.body.appendChild(toast);

    const hide = () => {
        toast.classList.add("hide");
        setTimeout(() => toast.remove(), 400);
    };
    toast.addEventListener("click", hide);
    setTimeout(hide, 4000);
}

document.querySelectorAll("[data-quick-add]").forEach(button => {
    button.addEventListener("click", () => {
        if (button.dataset.quickAdd == "client") openQuickClient();
        if (button.dataset.quickAdd == "model") openQuickModel();
    });
});
