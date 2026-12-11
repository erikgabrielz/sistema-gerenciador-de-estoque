<?php
    // Formulário compartilhado entre "Nova O.S" e "Editar O.S"
    // Variáveis esperadas: $action, $submitText, $clients, $models e (opcional) $current
    $current = isset($current) ? $current : [];
    $stock = isset($stock) ? $stock : [];
    $parts = isset($parts) ? $parts : [];
    $value = function($key) use ($current){
        return isset($current[$key]) ? htmlspecialchars($current[$key]) : "";
    };
?>

<article id="config-form">
    <form method="POST" id="form-order" action="<?php echo $action; ?>" novalidate>

        <h3 class="form-section">Cliente e aparelho</h3>

        <div class="label-row flex justify center">
            <label class="label" for="client">Cliente *</label>
            <a class="label-link" href="/clientes/add">+ Cadastrar cliente</a>
        </div>
        <select class="input" name="client" id="client">
            <option value="">Selecione uma opção</option>
            <?php if(!empty($clients)): foreach($clients as $client): ?>
                <option value="<?php echo $client['id'] ?>" <?php echo $value("client") == $client['id'] ? "selected" : ""; ?>><?php echo $client['name']. " - " . $client['cpf'] ?></option>
            <?php endforeach; endif; ?>
        </select>
        <div class="validate-message" id="client-message"></div>

        <div class="label-row flex justify center">
            <label class="label" for="product">Marca/Modelo do celular *</label>
            <a class="label-link" href="/database">+ Cadastrar modelo</a>
        </div>
        <select class="input" name="product" id="product">
            <option value="">Selecione uma opção</option>
            <?php if(!empty($models)): foreach($models as $model): ?>
                <option value="<?php echo $model['id'] ?>" <?php echo $value("product") == $model['id'] ? "selected" : ""; ?>><?php echo $model['product'] ?></option>
            <?php endforeach; endif; ?>
        </select>
        <div class="validate-message" id="product-message"></div>

        <label class="label" for="imei">IMEI / Nº de série</label>
        <input class="input" type="text" name="imei" id="imei" maxlength="20" autocomplete="off" value="<?php echo $value("imei"); ?>" />

        <?php
            // Padrão é salvo como "padrao:1-5-9" (bolinhas numeradas de 1 a 9, da esquerda para a direita)
            $lockValue = isset($current['device_password']) ? $current['device_password'] : "";
            $isPattern = strpos($lockValue, "padrao:") === 0;
        ?>
        <label class="label">Desbloqueio do aparelho</label>
        <div class="lock-type flex wrap" role="radiogroup">
            <label class="chip <?php echo !$isPattern ? "active" : ""; ?>"><input type="radio" name="lock_type" value="senha" <?php echo !$isPattern ? "checked" : ""; ?> /> Senha</label>
            <label class="chip <?php echo $isPattern ? "active" : ""; ?>"><input type="radio" name="lock_type" value="padrao" <?php echo $isPattern ? "checked" : ""; ?> /> Padrão (desenho)</label>
        </div>

        <input type="hidden" name="device_password" id="device_password" value="<?php echo htmlspecialchars($lockValue); ?>" />

        <div id="lock-password" class="<?php echo $isPattern ? "hidden" : ""; ?>">
            <input class="input" type="text" id="lock-password-input" maxlength="30" autocomplete="off" placeholder="Senha ou PIN do aparelho (deixe vazio se não tiver)" value="<?php echo !$isPattern ? htmlspecialchars($lockValue) : ""; ?>" />
        </div>

        <div id="lock-pattern" class="<?php echo !$isPattern ? "hidden" : ""; ?>">
            <div class="pattern-box">
                <svg id="pattern-pad" viewBox="0 0 300 300" aria-label="Desenhe o padrão de desbloqueio"></svg>
                <div class="pattern-side">
                    <p class="form-hint">Desenhe o padrão arrastando pelas bolinhas, começando pela bolinha onde o cliente começa. O início fica marcado com um anel.</p>
                    <p class="pattern-sequence" id="pattern-sequence">Nenhum padrão desenhado</p>
                    <button class="button button-secondary" type="button" id="pattern-clear">Limpar desenho</button>
                </div>
            </div>
        </div>

        <h3 class="form-section">Serviço</h3>

        <label class="label" for="defect">Defeito relatado pelo cliente *</label>
        <textarea class="input textarea" name="defect" id="defect" rows="3" placeholder="Ex.: tela trincada, touch não funciona"><?php echo $value("defect"); ?></textarea>
        <div class="validate-message" id="defect-message"></div>

        <label class="label" for="service">Serviço a ser realizado *</label>
        <textarea class="input textarea" name="service" id="service" rows="3" placeholder="Ex.: troca de frontal"><?php echo $value("service"); ?></textarea>
        <div class="validate-message" id="service-message"></div>

        <h3 class="form-section">Peças utilizadas <small>(opcional)</small></h3>

        <div class="parts-picker">
            <select class="input" id="part-select">
                <option value="">Selecione uma peça do estoque</option>
                <?php foreach($stock as $item): ?>
                    <?php
                        $partName = $item['category']." ".$item['product']." - ".$item['brand'].(stripos($item['type'], "aplica") === false ? " (".$item['type'].")" : "");
                        $partName = htmlspecialchars($partName);
                    ?>
                    <option value="<?php echo $item['id']; ?>"
                        data-name="<?php echo $partName; ?>"
                        data-price="<?php echo $item['price']; ?>"
                        data-qty="<?php echo $item['quantity']; ?>"
                        <?php echo $item['quantity'] <= 0 ? "disabled" : ""; ?>>
                        <?php echo $partName." · R$ ".number_format($item['price'], 2, ",", ".")." · ".($item['quantity'] > 0 ? $item['quantity']." em estoque" : "sem estoque"); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input class="input" type="number" id="part-qty" min="1" max="99" value="1" aria-label="Quantidade" />
            <button class="button" type="button" id="add-part">Adicionar</button>
        </div>
        <div class="validate-message" id="part-message"></div>

        <button class="label-link link-button" type="button" id="toggle-extra-part">+ Peça que não está no estoque</button>

        <div class="extra-part hidden" id="extra-part">
            <input class="input" type="text" id="extra-description" maxlength="255" placeholder="Descrição da peça (ex.: Conector de carga USB-C)" />
            <input class="input" type="tel" id="extra-cost" value="R$ 0,00" aria-label="Valor de custo da peça" title="Valor que você pagou pela peça" />
            <input class="input" type="number" id="extra-qty" min="1" max="99" value="1" aria-label="Quantidade" />
            <button class="button" type="button" id="add-extra-part">Adicionar</button>
        </div>

        <div id="parts-list"></div>

        <label class="label" for="price">Valor cobrado do cliente</label>
        <input class="input" type="tel" name="price" id="price" value="R$ <?php echo number_format(isset($current['price']) ? $current['price'] : 0, 2, ",", "."); ?>" />

        <div class="profit-summary" id="profit-summary">
            <div><span>Custo das peças</span><strong id="summary-cost">R$ 0,00</strong></div>
            <div><span>Valor cobrado</span><strong id="summary-price">R$ 0,00</strong></div>
            <div><span>Lucro estimado</span><strong id="summary-profit">R$ 0,00</strong></div>
        </div>
        <p class="form-hint">A baixa das peças no estoque acontece quando a O.S é concluída.</p>

        <label class="label" for="notes">Observações internas</label>
        <textarea class="input textarea" name="notes" id="notes" rows="2" placeholder="Ex.: aparelho com arranhões na tampa"><?php echo $value("notes"); ?></textarea>

        <div class="flex justify add-button">
            <a class="button button-secondary" href="/servicos">Cancelar</a>
            <input class="button" type="submit" value="<?php echo $submitText; ?>" />
        </div>
    </form>
</article>

<script>
    // Peças já vinculadas (na edição)
    const ORDER_PARTS = <?php echo json_encode(array_map(function($part){
        return [
            "stock_id" => (int) $part['stock_id'],
            "description" => $part['description'],
            "quantity" => (int) $part['quantity'],
            "cost" => (float) $part['cost']
        ];
    }, $parts)); ?>;
</script>
