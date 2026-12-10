<?php
    $settingsActive = "mensagens";
    require("views/config/top.php");
    $hints = [
        "aguardando_aprovacao" => "Enviada quando o orçamento precisa da aprovação do cliente.",
        "aberta" => "Enviada quando o aparelho dá entrada na loja.",
        "em_andamento" => "Enviada quando o técnico começa o serviço.",
        "concluida" => "Enviada quando o aparelho está pronto para retirada.",
        "entregue" => "Agradecimento depois que o cliente retira o aparelho.",
        "cancelada" => "Enviada quando o serviço é cancelado."
    ];
?>

<form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/salvar/mensagens" id="form-messages">
    <article class="settings-card">
        <h2>Mensagens do WhatsApp</h2>
        <p class="form-hint">Texto que já vem escrito quando você clica no botão do WhatsApp na O.S. Clique numa variável para inseri-la onde está o cursor:</p>

        <div class="variables" id="variables">
            <?php foreach(["cliente" => "primeiro nome", "aparelho" => "modelo", "os" => "número da O.S", "valor" => "valor cobrado", "link" => "link de acompanhamento", "loja" => "nome da loja"] as $var => $desc): ?>
                <button type="button" class="chip" data-var="{<?php echo $var; ?>}" title="<?php echo $desc; ?>">{<?php echo $var; ?>}</button>
            <?php endforeach; ?>
        </div>
    </article>

    <?php foreach(ORDER_STATUS as $status => $label): ?>
        <article class="settings-card message-card">
            <div class="settings-card-title">
                <h3><span class="badge badge-<?php echo $status; ?>"><?php echo $label; ?></span></h3>
            </div>
            <p class="form-hint"><?php echo $hints[$status]; ?></p>
            <textarea class="input textarea message-text" name="msg_<?php echo $status; ?>" rows="3"><?php echo htmlspecialchars($store["msg_".$status]); ?></textarea>
            <div class="message-preview">
                <span>Prévia:</span>
                <p data-preview></p>
            </div>
        </article>
    <?php endforeach; ?>

    <div class="settings-actions sticky-actions">
        <button type="button" class="button button-secondary" id="restore-messages">Restaurar padrão</button>
        <input class="button button-primary" type="submit" value="Salvar mensagens" />
    </div>
</form>

<script>
    (function(){
        // Prévia com dados de exemplo
        const example = {
            cliente: "Maria", aparelho: "iPhone 12", os: "125", valor: "R$ 250,00",
            link: "<?php echo BASE_URL; ?>/acompanhar/A7K9X2PQ", loja: <?php echo json_encode(Setting::get("store_name")); ?>
        };

        let lastField = null;

        const updatePreview = (textarea) => {
            const text = textarea.value.replace(/\{(cliente|aparelho|os|valor|link|loja)\}/g, (match, key) => example[key]);
            textarea.closest(".message-card").querySelector("[data-preview]").textContent = text;
        };

        document.querySelectorAll(".message-text").forEach(textarea => {
            updatePreview(textarea);
            textarea.addEventListener("input", () => updatePreview(textarea));
            textarea.addEventListener("focus", () => lastField = textarea);
        });

        document.getElementById("restore-messages").addEventListener("click", () => {
            confirmModal({ title: "Restaurar mensagens", message: "Voltar todas as mensagens para o texto padrão do sistema?", confirmText: "Restaurar" })
                .then(ok => {
                    if (!ok) return;
                    const form = document.getElementById("form-messages");
                    form.insertAdjacentHTML("beforeend", '<input type="hidden" name="restore" value="1" />');
                    form.submit();
                });
        });

        // Insere a variável no último campo usado, na posição do cursor
        document.getElementById("variables").addEventListener("click", (event) => {
            const button = event.target.closest("[data-var]");
            if (!button) return;

            const field = lastField || document.querySelector(".message-text");
            const start = field.selectionStart ?? field.value.length;
            const end = field.selectionEnd ?? field.value.length;
            field.value = field.value.slice(0, start) + button.dataset.var + field.value.slice(end);
            field.focus();
            field.selectionStart = field.selectionEnd = start + button.dataset.var.length;
            updatePreview(field);
        });
    })();
</script>

<?php require("views/config/bottom.php"); ?>
