// Formulário do estoque: total do item e "Salvar e adicionar outro"
const stockForm = document.getElementById("form-items");

if (stockForm && document.getElementById("stock-total")) {
    const quantity = document.getElementById("quantity");
    const price = document.getElementById("price");
    const total = document.getElementById("stock-total");

    const updateTotal = () => {
        const unit = (parseInt(price.value.replace(/\D/g, "")) || 0) / 100;
        const qty = parseInt(quantity.value) || 0;
        total.textContent = (unit * qty).toLocaleString("pt-BR", { style: "currency", currency: "BRL" });
    };

    quantity.addEventListener("input", updateTotal);
    price.addEventListener("input", updateTotal);
    updateTotal();

    stockForm.querySelectorAll('button[type="submit"]').forEach(button => {
        button.addEventListener("click", () => {
            document.getElementById("stock-next").value = button.dataset.next || "";
        });
    });

    // Campo obrigatório vazio: destaca também o select2 (o select original fica escondido)
    stockForm.addEventListener("submit", () => {
        stockForm.querySelectorAll("select.input").forEach(select => {
            const container = select.nextElementSibling;
            const invalid = select.value === "0" || select.value === "";
            if (container && container.classList.contains("select2")) {
                container.querySelector(".select2-selection").style.border = invalid ? "1px solid #ef4444" : "";
            }
            const message = document.getElementById(`${select.id}-message`);
            if (message) message.textContent = invalid ? "Selecione uma opção." : "";
        });
    }, true);

    // Ao escolher uma opção, tira o destaque de erro
    if (window.jQuery) {
        jQuery(stockForm).on("change", "select.input", function () {
            const container = this.nextElementSibling;
            if (container && container.classList.contains("select2")) container.querySelector(".select2-selection").style.border = "";
            const message = document.getElementById(`${this.id}-message`);
            if (message) message.textContent = "";
        });
    }
}
