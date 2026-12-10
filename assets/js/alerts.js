// Modal de confirmação próprio (no lugar do confirm() do navegador)
// Uso: confirmModal({ title, message, confirmText, danger }).then(ok => { ... })
function confirmModal({ title = "Confirmar", message = "", confirmText = "Confirmar", cancelText = "Voltar", danger = false } = {}) {
    return new Promise(resolve => {
        const overlay = document.createElement("div");
        overlay.className = "modal-overlay";
        overlay.innerHTML = `
            <div class="modal" role="dialog" aria-modal="true" aria-labelledby="modal-title">
                <h3 id="modal-title"></h3>
                <p class="modal-message"></p>
                <div class="modal-actions">
                    <button type="button" class="button button-secondary" data-answer="no"></button>
                    <button type="button" class="button ${danger ? "button-danger" : "button-primary"}" data-answer="yes"></button>
                </div>
            </div>`;

        // textContent evita que nomes com HTML quebrem o modal
        overlay.querySelector("#modal-title").textContent = title;
        overlay.querySelector(".modal-message").textContent = message;
        overlay.querySelector('[data-answer="no"]').textContent = cancelText;
        overlay.querySelector('[data-answer="yes"]').textContent = confirmText;

        const close = (answer) => {
            overlay.classList.remove("show");
            document.removeEventListener("keydown", onKey);
            setTimeout(() => overlay.remove(), 150);
            resolve(answer);
        };

        const onKey = (event) => {
            const overlays = document.querySelectorAll(".modal-overlay");
            if (overlays[overlays.length - 1] !== overlay) return;
            if (event.key === "Escape") close(false);
            if (event.key === "Enter") close(true);
        };

        overlay.addEventListener("click", (event) => {
            if (event.target === overlay) close(false);
            const button = event.target.closest("[data-answer]");
            if (button) close(button.dataset.answer === "yes");
        });

        document.addEventListener("keydown", onKey);
        document.body.appendChild(overlay);
        requestAnimationFrame(() => overlay.classList.add("show"));
        overlay.querySelector('[data-answer="yes"]').focus();
    });
}

// Confirma e então navega para a URL da ação
function confirmAndGo(options, url) {
    confirmModal(options).then(ok => {
        if (ok) window.location.href = url;
    });
}

function confirmAlert(action, page, id, category, name) {

    if (action == "delete") {
        if (page == "home") {
            confirmAndGo({ title: "Excluir item", message: `Excluir o item "${category} ${name}" do estoque?`, confirmText: "Excluir", danger: true }, `${BASE_URL}/home/delete/${id}`);
        }
        if (page == "client") {
            confirmAndGo({ title: "Excluir cliente", message: `Excluir o cliente "${category}"?`, confirmText: "Excluir", danger: true }, `${BASE_URL}/clientes/delete/${id}`);
        }
        if (page == "order") {
            confirmAndGo({ title: `Excluir O.S #${id}`, message: "A O.S, as peças vinculadas e as fotos serão apagadas. Essa ação não pode ser desfeita.", confirmText: "Excluir", danger: true }, `${BASE_URL}/servicos/delete/${id}`);
        }
        if (page == "database") {
            // category = tabela, name = valor exibido
            confirmAndGo({ title: "Apagar valor", message: `Apagar "${name}"?`, confirmText: "Apagar", danger: true }, `${BASE_URL}/database/delete/${category}/${id}`);
        }
    }

    if (action == "sell") {
        confirmAndGo({ title: "Vender item", message: `Vender 1 unidade de "${category} ${name}"? O estoque diminui em 1.`, confirmText: "Vender" }, `${BASE_URL}/home/sell/${id}`);
    }

    if (action == "approve" && page == "order") {
        confirmAndGo({ title: "Orçamento aprovado", message: `Registrar que o cliente aprovou o orçamento da O.S #${id} (por telefone ou pessoalmente)? A O.S volta para a fila como "Aberta".`, confirmText: "Registrar aprovação" }, `${BASE_URL}/servicos/aprovar/${id}`);
    }

    if (action == "status" && page == "order") {
        // category = novo status
        const options = {
            em_andamento: { title: "Iniciar serviço", message: `Começar o serviço da O.S #${id}? O cliente vê "Em manutenção" na página de acompanhamento.`, confirmText: "Iniciar" },
            concluida: { title: "Concluir O.S", message: `Concluir a O.S #${id}? As peças do estoque terão baixa e entrarão como venda no Financeiro. A O.S fica "Pronta para retirada" e não pode mais ser editada.`, confirmText: "Concluir" },
            entregue: { title: "Entregar ao cliente", message: `Confirmar que o cliente retirou o aparelho da O.S #${id}?`, confirmText: "Marcar como entregue" },
            cancelada: { title: "Cancelar O.S", message: `Cancelar a O.S #${id}?`, confirmText: "Cancelar O.S", cancelText: "Voltar", danger: true },
            aberta: { title: "Reabrir O.S", message: `Reabrir a O.S #${id}?`, confirmText: "Reabrir" }
        };

        confirmAndGo(options[category], `${BASE_URL}/servicos/status/${id}/${category}`);
    }
}
