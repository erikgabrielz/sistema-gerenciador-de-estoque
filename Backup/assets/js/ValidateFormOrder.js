const formOrder = document.getElementById("form-order");

if (formOrder) {
    const requiredFields = {
        client: "Selecione o cliente.",
        product: "Selecione o modelo do aparelho.",
        defect: "Descreva o defeito relatado.",
        service: "Descreva o serviço a ser feito."
    };

    const setError = (field, message) => {
        const input = document.getElementById(field);
        input.style.border = message ? "1px solid var(--font-color-error)" : "";
        document.getElementById(`${field}-message`).textContent = message;

        // O select2 esconde o select original, então a borda vai no componente dele
        const select2 = input.nextElementSibling;
        if (select2 && select2.classList.contains("select2")) {
            select2.querySelector(".select2-selection").style.border = message ? "1px solid var(--font-color-error)" : "";
        }
    };

    formOrder.addEventListener("submit", function(event) {
        let firstInvalid = null;

        Object.keys(requiredFields).forEach(field => {
            const value = document.getElementById(field).value.trim();

            if (value === "" || value === "0") {
                setError(field, requiredFields[field]);
                firstInvalid = firstInvalid || field;
            } else {
                setError(field, "");
            }
        });

        if (firstInvalid) {
            event.preventDefault();
            document.getElementById(firstInvalid).scrollIntoView({ behavior: "smooth", block: "center" });
        }
    });

    // Limpa o erro assim que o usuário corrige o campo
    Object.keys(requiredFields).forEach(field => {
        document.getElementById(field)?.addEventListener("input", () => setError(field, ""));
    });
}
