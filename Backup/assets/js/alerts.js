function confirmAlert(action, page, id, category, name) {
    let alert;

    if (action == "delete") {
        if(page == "home"){
            alert = window.confirm(`Tem certeza que deseja excluir o item: ${category} ${name}?`);
            if (alert) {
                window.location.href = `${BASE_URL}/home/delete/${id}`;
            }
        }
        if(page == "client"){
            alert = window.confirm(`Tem certeza que deseja excluir o cliente: ${category}?`);
            if (alert) {
                window.location.href = `${BASE_URL}/clientes/delete/${id}`;
            }
        }
        if(page == "order"){
            alert = window.confirm(`Tem certeza que deseja excluir a O.S #${id}? Essa ação não pode ser desfeita.`);
            if (alert) {
                window.location.href = `${BASE_URL}/servicos/delete/${id}`;
            }
        }
        if(page == "database"){
            // category = tabela, name = valor exibido
            alert = window.confirm(`Tem certeza que deseja apagar "${name}"?`);
            if (alert) {
                window.location.href = `${BASE_URL}/database/delete/${category}/${id}`;
            }
        }
    }

    if (action == "sell") {
        alert = window.confirm(`Tem certeza que deseja vender um item de: ${category} ${name}?`);
        if (alert) {
            window.location.href = `${BASE_URL}/home/sell/${id}`;
        }
    }

    if (action == "status" && page == "order") {
        // category = novo status
        const messages = {
            em_andamento: `Iniciar o serviço da O.S #${id}?`,
            concluida: `Concluir a O.S #${id}? As peças vinculadas terão baixa no estoque e entrarão como venda no Financeiro. A O.S não poderá mais ser editada.`,
            cancelada: `Cancelar a O.S #${id}?`,
            aberta: `Reabrir a O.S #${id}?`
        };

        alert = window.confirm(messages[category]);
        if (alert) {
            window.location.href = `${BASE_URL}/servicos/status/${id}/${category}`;
        }
    }
}
