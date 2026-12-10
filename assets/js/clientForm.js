// Cadastro/edição de cliente: aviso de duplicado e "Salvar e abrir nova O.S"
const clientForm = document.getElementById("form-clients");

if (clientForm) {
    const clientId = clientForm.dataset.clientId || 0;

    // Botão "Salvar e abrir nova O.S" avisa o servidor para onde ir depois
    clientForm.querySelectorAll("[data-next]").forEach(button => {
        button.addEventListener("click", () => {
            document.getElementById("client-next").value = button.dataset.next;
        });
    });

    clientForm.querySelectorAll('button[type="submit"]:not([data-next])').forEach(button => {
        button.addEventListener("click", () => document.getElementById("client-next").value = "");
    });

    // Procura cliente com o mesmo telefone/CPF enquanto digita
    const checkDuplicate = (field) => {
        const input = document.getElementById(field);
        const warning = document.getElementById(`${field}-duplicate`);
        if (!input || !warning || input.disabled) return;

        let timer = null;

        const run = () => {
            const digits = input.value.replace(/\D/g, "");
            warning.innerHTML = "";
            if (digits.length < 10) return;

            fetch(`${BASE_URL}/clientes/verificar?campo=${field}&valor=${encodeURIComponent(input.value)}&id=${clientId}`, { cache: "no-store" })
                .then(response => response.json())
                .then(data => {
                    if (!data.found) return;
                    const label = field == "phone" ? "telefone" : "CPF/CNPJ";
                    warning.innerHTML = `Já existe um cliente com este ${label}: <strong></strong> <button type="button" class="link-button details-link">ver cadastro</button>`;
                    warning.querySelector("strong").textContent = data.name;
                    warning.querySelector("button").addEventListener("click", () => openClientDetails(data.id));
                })
                .catch(() => {});
        };

        input.addEventListener("input", () => {
            clearTimeout(timer);
            timer = setTimeout(run, 500);
        });

        if (input.value) run();
    };

    checkDuplicate("phone");
    checkDuplicate("cpf");
}
