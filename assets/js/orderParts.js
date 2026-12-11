// Peças na O.S: do estoque ou fora do estoque (comprada à parte); calcula custo e lucro
const partsList = document.getElementById("parts-list");

if (partsList) {
    const partSelect = document.getElementById("part-select");
    const partQty = document.getElementById("part-qty");
    const priceInput = document.getElementById("price");
    const partMessage = document.getElementById("part-message");

    // chave => { stockId (0 = fora do estoque), description, quantity, cost }
    // Chaves: "s12" para o item 12 do estoque, "x1", "x2"... para peças fora do estoque
    let parts = {};
    let extraCounter = 0;

    const money = (value) => Number(value).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

    const escapeHTML = (text) => String(text ?? "").replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[char]);

    // "R$ 1.234,56" => 1234.56
    const parsePrice = (text) => (parseInt(String(text).replace(/\D/g, "")) || 0) / 100;

    const availableOf = (stockId) => {
        const option = partSelect.querySelector(`option[value="${stockId}"]`);
        return option ? parseInt(option.dataset.qty) : null;
    };

    const updateSummary = () => {
        const cost = Object.values(parts).reduce((total, part) => total + part.cost * part.quantity, 0);
        const price = parsePrice(priceInput.value);
        const profit = price - cost;

        document.getElementById("summary-cost").textContent = money(cost);
        document.getElementById("summary-price").textContent = money(price);

        const profitElement = document.getElementById("summary-profit");
        profitElement.textContent = money(profit);
        profitElement.classList.toggle("negative", profit < 0);
        profitElement.classList.toggle("positive", profit > 0);
    };

    // Campos ocultos que vão para o servidor
    const hiddenFields = (key, part) => {
        if (part.partner) {
            return `<input type="hidden" name="partner_parts[${part.stockId}]" value="${part.quantity}" />`;
        }
        if (part.stockId > 0) {
            return `<input type="hidden" name="parts[${part.stockId}]" value="${part.quantity}" />`;
        }

        return `
            <input type="hidden" name="extra_parts[${key}][description]" value="${escapeHTML(part.description)}" />
            <input type="hidden" name="extra_parts[${key}][cost]" value="${Math.round(part.cost * 100)}" />
            <input type="hidden" name="extra_parts[${key}][quantity]" value="${part.quantity}" />`;
    };

    const render = () => {
        const keys = Object.keys(parts);

        if (keys.length == 0) {
            partsList.innerHTML = `<p class="parts-empty">Nenhuma peça vinculada.</p>`;
            updateSummary();
            return;
        }

        partsList.innerHTML = keys.map(key => {
            const part = parts[key];
            let tag = "";

            if (part.stockId == 0) {
                tag = `<small class="part-tag">fora do estoque</small>`;
            } else if (part.partner) {
                const available = availableOf(`p${part.stockId}`);
                tag = `<small class="part-tag part-partner">estoque do parceiro · baixa no estoque dele ao concluir</small>`
                    + (available !== null && part.quantity > available ? `<small class="part-warning">Só há ${available} no parceiro</small>` : "");
            } else {
                const available = availableOf(part.stockId);
                tag = available === null
                    ? `<small class="part-warning">Item não está mais no estoque</small>`
                    : (part.quantity > available ? `<small class="part-warning">Só há ${available} em estoque</small>` : "");
            }

            return `
            <div class="part-row">
                <div class="part-info">
                    <strong>${escapeHTML(part.description)}</strong>
                    <span>${money(part.cost)} cada</span>
                    ${tag}
                </div>
                <input class="input part-row-qty" type="number" min="1" max="99" value="${part.quantity}" data-key="${key}" aria-label="Quantidade" />
                <span class="part-total">${money(part.cost * part.quantity)}</span>
                <button class="button button-secondary part-remove" type="button" data-key="${key}" title="Remover peça" aria-label="Remover peça">&times;</button>
                ${hiddenFields(key, part)}
            </div>`;
        }).join("");

        updateSummary();
    };

    // Peça do estoque
    const addPart = () => {
        const option = partSelect.options[partSelect.selectedIndex];
        const quantity = parseInt(partQty.value) || 1;
        partMessage.textContent = "";

        if (!option || option.value === "") {
            partMessage.textContent = "Selecione uma peça.";
            return;
        }

        const isPartner = option.value.startsWith("p");
        const stockId = parseInt(option.value.replace("p", ""));
        const key = isPartner ? `p${stockId}` : `s${stockId}`;
        const current = parts[key] ? parts[key].quantity : 0;
        const available = parseInt(option.dataset.qty);

        if (current + quantity > available) {
            partMessage.textContent = `Só há ${available} unidade(s) dessa peça ${isPartner ? "no parceiro" : "no estoque"}.`;
            return;
        }

        parts[key] = {
            stockId: stockId,
            partner: isPartner,
            description: option.dataset.name,
            cost: parseFloat(option.dataset.price),
            quantity: current + quantity
        };

        partQty.value = 1;
        $('#part-select').val('').trigger('change');
        render();
    };

    // Peça fora do estoque
    const extraBox = document.getElementById("extra-part");
    const extraDescription = document.getElementById("extra-description");
    const extraCost = document.getElementById("extra-cost");
    const extraQty = document.getElementById("extra-qty");

    const addExtraPart = () => {
        const description = extraDescription.value.trim();
        partMessage.textContent = "";

        if (description === "") {
            partMessage.textContent = "Descreva a peça que não está no estoque.";
            extraDescription.focus();
            return;
        }

        extraCounter++;
        parts[`x${extraCounter}`] = {
            stockId: 0,
            description: description,
            cost: parsePrice(extraCost.value),
            quantity: Math.max(1, Math.min(99, parseInt(extraQty.value) || 1))
        };

        extraDescription.value = "";
        extraCost.value = "R$ 0,00";
        extraQty.value = 1;
        extraDescription.focus();
        render();
    };

    document.getElementById("toggle-extra-part").addEventListener("click", () => {
        extraBox.classList.toggle("hidden");
        if (!extraBox.classList.contains("hidden")) extraDescription.focus();
    });

    // Máscara de dinheiro no valor de custo (mesma do campo de preço)
    extraCost.addEventListener("input", (event) => {
        event.target.value = formatarValor(event.target.value);
    });

    // Enter nos campos da peça avulsa adiciona a peça em vez de enviar a O.S
    [extraDescription, extraCost, extraQty].forEach(field => {
        field.addEventListener("keydown", (event) => {
            if (event.key === "Enter") {
                event.preventDefault();
                addExtraPart();
            }
        });
    });

    document.getElementById("add-part").addEventListener("click", addPart);
    document.getElementById("add-extra-part").addEventListener("click", addExtraPart);

    partsList.addEventListener("click", (event) => {
        const button = event.target.closest(".part-remove");
        if (button) {
            delete parts[button.dataset.key];
            render();
        }
    });

    partsList.addEventListener("change", (event) => {
        if (event.target.classList.contains("part-row-qty")) {
            const quantity = Math.max(1, Math.min(99, parseInt(event.target.value) || 1));
            parts[event.target.dataset.key].quantity = quantity;
            render();
        }
    });

    priceInput.addEventListener("input", updateSummary);

    // Carrega as peças que já estavam na O.S (edição)
    (typeof ORDER_PARTS !== "undefined" ? ORDER_PARTS : []).forEach(part => {
        const key = part.stock_id > 0 ? (part.partner ? `p${part.stock_id}` : `s${part.stock_id}`) : `x${++extraCounter}`;

        parts[key] = {
            stockId: part.stock_id,
            partner: !!part.partner,
            description: part.description,
            cost: part.cost,
            quantity: part.quantity
        };
    });

    render();
}
