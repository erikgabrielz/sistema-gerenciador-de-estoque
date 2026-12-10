<?php
    // Formulário compartilhado: cadastro e edição de cliente
    // Variáveis: $action, $current (linha do cliente ou []), $isEdit
    $current = isset($current) ? $current : [];

    // Valores padrão antigos ("Não consta", "s/nº"...) aparecem como campo vazio
    $field = function($key) use ($current){
        $value = isset($current[$key]) ? trim((string) $current[$key]) : "";
        return preg_match("/^(n[ãa]o (consta|informado)|s\/n[ºo°]?)$/iu", $value) ? "" : htmlspecialchars($value);
    };

    $cpfLocked = $isEdit && $field("cpf") !== "";
?>

<form method="POST" id="form-clients" class="client-form" action="<?php echo $action; ?>" valid="true" data-client-id="<?php echo $isEdit ? (int) $current['id'] : 0; ?>" autocomplete="off">
    <input type="hidden" name="next" id="client-next" value="" />

    <article class="settings-card">
        <h2>Dados do cliente</h2>

        <label class="label" for="name">Nome completo *</label>
        <input class="input" type="text" name="name" id="name" maxlength="150" value="<?php echo $field("name"); ?>" required-input autofocus />
        <div class="validate-message" id="name-message"></div>

        <div class="form-grid">
            <div>
                <label class="label" for="phone">Telefone / WhatsApp *</label>
                <input class="input" type="tel" name="phone" id="phone" value="<?php echo $field("phone"); ?>" placeholder="(00) 00000-0000" required-input />
                <div class="validate-message" id="phone-message"></div>
                <div class="duplicate-warning" id="phone-duplicate"></div>
            </div>
            <div>
                <label class="label" for="cpf">CPF / CNPJ <small>(opcional)</small></label>
                <input class="input" type="text" name="cpf" id="cpf" value="<?php echo $field("cpf"); ?>" <?php echo $cpfLocked ? "disabled title=\"O CPF/CNPJ não pode ser alterado depois de informado\"" : ""; ?> />
                <div class="validate-message" id="cpf-message"></div>
                <div class="duplicate-warning" id="cpf-duplicate"></div>
            </div>
        </div>

        <label class="label" for="email">E-mail <small>(opcional)</small></label>
        <input class="input" type="email" name="email" id="email" maxlength="150" value="<?php echo $field("email"); ?>" placeholder="cliente@email.com" />
    </article>

    <article class="settings-card">
        <div class="settings-card-title">
            <h2>Endereço <small class="details-muted">(opcional)</small></h2>
        </div>

        <div class="form-grid address-grid">
            <div>
                <label class="label" for="cep">CEP</label>
                <input class="input" type="text" name="cep" id="cep" oninput="validarCEP(this)" maxlength="9" value="<?php echo $field("cep"); ?>" placeholder="00000-000" />
                <div class="validate-message" id="cep-message"></div>
                <p class="form-hint">Com o CEP, rua, bairro, estado e cidade são preenchidos sozinhos.</p>
            </div>
            <div></div>
        </div>

        <div class="form-grid street-grid">
            <div>
                <label class="label" for="street">Rua</label>
                <input class="input" type="text" name="street" id="street" maxlength="50" value="<?php echo $field("street"); ?>" />
            </div>
            <div>
                <label class="label" for="number">Número</label>
                <input class="input" type="text" name="number" id="number" maxlength="6" value="<?php echo $field("number"); ?>" />
            </div>
        </div>

        <div class="form-grid">
            <div>
                <label class="label" for="complement">Complemento</label>
                <input class="input" type="text" name="complement" id="complement" maxlength="50" value="<?php echo $field("complement"); ?>" placeholder="Apto, bloco, referência..." />
            </div>
            <div>
                <label class="label" for="district">Bairro</label>
                <input class="input" type="text" name="district" id="district" maxlength="50" value="<?php echo $field("district"); ?>" />
            </div>
        </div>

        <div class="form-grid">
            <div>
                <label class="label" for="uf">Estado</label>
                <select class="input" name="uf" id="uf" onchange="getCities(event)">
                    <option value="">Selecione uma opção</option>
                    <?php if($field("uf") !== ""): ?>
                        <option value="<?php echo $field("uf"); ?>" selected><?php echo $field("uf"); ?></option>
                    <?php endif; ?>
                </select>
            </div>
            <div>
                <label class="label" for="city">Município</label>
                <select class="input" name="city" id="city">
                    <option value="">Selecione o estado primeiro</option>
                    <?php if($field("city") !== ""): ?>
                        <option value="<?php echo $field("city"); ?>" selected><?php echo $field("city"); ?></option>
                    <?php endif; ?>
                </select>
            </div>
        </div>
    </article>

    <article class="settings-card">
        <h2>Observações</h2>
        <p class="form-hint">Anotações internas sobre o cliente (não aparecem para ele). Ex.: prefere contato por WhatsApp à tarde.</p>
        <textarea class="input textarea" name="notes" id="notes" rows="3" maxlength="1000"><?php echo $field("notes"); ?></textarea>
    </article>

    <div class="settings-actions sticky-actions">
        <a class="button button-secondary" href="/clientes">Cancelar</a>
        <button type="submit" class="button button-secondary" data-next="order">Salvar e abrir nova O.S</button>
        <button type="submit" class="button button-primary"><?php echo $isEdit ? "Salvar alterações" : "Cadastrar cliente"; ?></button>
    </div>
</form>
