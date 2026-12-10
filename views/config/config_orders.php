<?php
    $settingsActive = "os";
    require("views/config/top.php");
    $v = function($key) use ($store){ return htmlspecialchars($store[$key]); };
    $items = Setting::checklistItems();
    $isDefault = empty($store['checklist_items']);
?>

<form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/salvar/os" id="form-settings-os">

    <article class="settings-card">
        <h2>Prazo e garantia</h2>

        <div class="form-grid">
            <div>
                <label class="label" for="deadline_days">Prazo padrão de entrega (dias)</label>
                <input class="input" type="number" name="deadline_days" id="deadline_days" min="0" max="90" value="<?php echo $v("deadline_days"); ?>" />
                <p class="form-hint">Já vem preenchido em toda O.S nova. 0 = entrega no mesmo dia.</p>
            </div>
            <div>
                <label class="label" for="warranty_days">Garantia (dias)</label>
                <input class="input" type="number" name="warranty_days" id="warranty_days" min="0" max="730" value="<?php echo $v("warranty_days"); ?>" />
            </div>
        </div>

        <label class="label" for="warranty_text">Termo de garantia (sai na impressão)</label>
        <textarea class="input textarea" name="warranty_text" id="warranty_text" rows="4"><?php echo $v("warranty_text"); ?></textarea>
        <p class="form-hint">Use <strong>{dias}</strong> onde deve aparecer o número de dias de garantia.</p>
    </article>

    <article class="settings-card">
        <h2>Orçamento</h2>

        <label class="switch-row">
            <span>
                <strong>Marcar "Enviar orçamento para o cliente aprovar" por padrão</strong>
                <small>Toda O.S nova começa como "Aguardando aprovação" (dá para desmarcar na hora).</small>
            </span>
            <input type="checkbox" class="switch" name="budget_default" value="1" <?php echo $store['budget_default'] === "1" ? "checked" : ""; ?> />
        </label>
    </article>

    <article class="settings-card">
        <div class="settings-card-title">
            <h2>Checklist de entrada</h2>
            <span class="tag"><?php echo $isDefault ? "Padrão do sistema" : "Personalizado"; ?></span>
        </div>
        <p class="form-hint">Itens que aparecem para marcar OK / Defeito quando o aparelho chega. Arraste pelas setas para mudar a ordem. As O.S antigas continuam mostrando os itens que tinham.</p>

        <div class="checklist-editor" id="checklist-editor">
            <?php foreach($items as $key => $label): ?>
                <div class="checklist-row">
                    <input type="hidden" name="checklist_key[]" value="<?php echo htmlspecialchars($key); ?>" />
                    <input class="input" type="text" name="checklist_label[]" maxlength="40" value="<?php echo htmlspecialchars($label); ?>" />
                    <button type="button" class="icon-button" data-move="up" title="Subir" aria-label="Subir">↑</button>
                    <button type="button" class="icon-button" data-move="down" title="Descer" aria-label="Descer">↓</button>
                    <button type="button" class="icon-button danger" data-remove title="Remover" aria-label="Remover">&times;</button>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="checklist-editor-actions">
            <button type="button" class="button button-secondary" id="checklist-add">+ Adicionar item</button>
            <button type="button" class="label-link link-button" id="checklist-reset">Voltar para o checklist padrão</button>
        </div>
    </article>

    <div class="settings-actions sticky-actions">
        <input class="button button-primary" type="submit" value="Salvar configurações" />
    </div>
</form>

<template id="checklist-row-template">
    <div class="checklist-row">
        <input type="hidden" name="checklist_key[]" value="" />
        <input class="input" type="text" name="checklist_label[]" maxlength="40" placeholder="Ex.: Leitor de chip" />
        <button type="button" class="icon-button" data-move="up" title="Subir" aria-label="Subir">↑</button>
        <button type="button" class="icon-button" data-move="down" title="Descer" aria-label="Descer">↓</button>
        <button type="button" class="icon-button danger" data-remove title="Remover" aria-label="Remover">&times;</button>
    </div>
</template>

<script>
    (function(){
        const editor = document.getElementById("checklist-editor");
        const template = document.getElementById("checklist-row-template");

        document.getElementById("checklist-add").addEventListener("click", () => {
            editor.appendChild(template.content.cloneNode(true));
            editor.lastElementChild.querySelector('input[type="text"]').focus();
        });

        editor.addEventListener("click", (event) => {
            const row = event.target.closest(".checklist-row");
            if (!row) return;

            if (event.target.matches("[data-remove]")) row.remove();
            if (event.target.dataset.move === "up" && row.previousElementSibling) editor.insertBefore(row, row.previousElementSibling);
            if (event.target.dataset.move === "down" && row.nextElementSibling) editor.insertBefore(row.nextElementSibling, row);
        });

        // Lista vazia ao salvar = checklist padrão do sistema
        document.getElementById("checklist-reset").addEventListener("click", () => {
            confirmModal({ title: "Checklist padrão", message: "Voltar para os 12 itens padrão do sistema? Os itens personalizados serão removidos ao salvar.", confirmText: "Voltar ao padrão" })
                .then(ok => {
                    if (!ok) return;
                    editor.innerHTML = "";
                    document.getElementById("form-settings-os").submit();
                });
        });
    })();
</script>

<?php require("views/config/bottom.php"); ?>
