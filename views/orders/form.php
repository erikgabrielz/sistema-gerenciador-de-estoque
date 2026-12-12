<?php
    // Formulário compartilhado entre "Nova O.S" e "Editar O.S"
    // Variáveis esperadas: $action, $submitText, $clients, $models e (opcional) $current
    $current = isset($current) ? $current : [];
    $stock = isset($stock) ? $stock : [];
    $parts = isset($parts) ? $parts : [];
    $photos = isset($photos) ? $photos : [];
    $isNew = empty($current['id']);
    $checklist = !empty($current['checklist']) ? json_decode($current['checklist'], true) : [];
    $value = function($key) use ($current){
        return isset($current[$key]) ? htmlspecialchars($current[$key]) : "";
    };
?>

<div class="client-page order-page">
    <form method="POST" id="form-order" class="client-form" action="<?php echo $action; ?>" enctype="multipart/form-data" novalidate>

        <article class="settings-card">
            <h2>Cliente e aparelho</h2>


        <div class="label-row flex justify center">
            <label class="label" for="client">Cliente *</label>
            <button type="button" class="label-link link-button" data-quick-add="client">+ Cadastrar cliente</button>
        </div>
        <select class="input" name="client" id="client">
            <option value="">Selecione uma opção</option>
            <?php if(!empty($clients)): foreach($clients as $client): ?>
                <option value="<?php echo $client['id'] ?>" <?php echo $value("client") == $client['id'] ? "selected" : ""; ?>><?php echo htmlspecialchars($client['name'].(preg_match("/^n[ãa]o informado$/iu", trim($client['cpf'])) || trim($client['cpf']) === "" ? "" : " - ".$client['cpf'])); ?></option>
            <?php endforeach; endif; ?>
        </select>
        <div class="validate-message" id="client-message"></div>

        <?php if($isNew): ?>
            <!-- Preenchido pelo warranty.js quando o cliente tem aparelho na garantia -->
            <div class="warranty-banner" id="warranty-banner" hidden></div>
        <?php endif; ?>

        <div class="label-row flex justify center">
            <label class="label" for="product">Marca/Modelo do celular *</label>
            <button type="button" class="label-link link-button" data-quick-add="model">+ Cadastrar modelo</button>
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

        </article>

        <article class="settings-card">
            <h2>Checklist de entrada</h2>
            <p class="form-hint">Como o aparelho chegou na loja. Protege a loja em caso de reclamação.</p>


        <div class="checklist-actions">
            <button class="label-link link-button" type="button" data-check-all="ok">Marcar tudo OK</button>
            <button class="label-link link-button" type="button" data-check-all="">Limpar</button>
        </div>

        <div class="checklist">
            <?php foreach(Setting::checklistItemsFor($checklist) as $item => $label): ?>
                <?php $answer = isset($checklist[$item]) ? $checklist[$item] : ""; ?>
                <div class="checklist-item">
                    <span><?php echo $label; ?></span>
                    <div class="segmented">
                        <?php foreach(CHECKLIST_OPTIONS as $option => $optionLabel): ?>
                            <label class="segment segment-<?php echo $option === "" ? "na" : $option; ?>" title="<?php echo $optionLabel; ?>">
                                <input type="radio" name="checklist[<?php echo $item; ?>]" value="<?php echo $option; ?>" <?php echo $answer === $option ? "checked" : ""; ?> />
                                <?php echo $option === "ok" ? "OK" : ($option === "defeito" ? "Defeito" : "N/T"); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="form-hint">N/T = não testado (ex.: aparelho não liga).</p>

        <label class="label" for="checklist_notes">Estado físico do aparelho</label>
        <textarea class="input textarea" name="checklist_notes" id="checklist_notes" rows="2" placeholder="Ex.: riscos na tampa traseira, tela trincada no canto superior, sem chip"><?php echo isset($checklist['_obs']) ? htmlspecialchars($checklist['_obs']) : ""; ?></textarea>

        <label class="label">Fotos do aparelho</label>
        <div class="photos" id="photos">
            <?php foreach($photos as $photo): ?>
                <label class="photo" title="Clique para marcar e remover ao salvar">
                    <img src="<?php echo BASE_URL."/".htmlspecialchars($photo['file']); ?>" alt="" />
                    <input type="checkbox" name="delete_photos[]" value="<?php echo $photo['id']; ?>" />
                    <span class="photo-remove">Remover</span>
                </label>
            <?php endforeach; ?>
            <label class="photo photo-add" for="photo-input">
                <span>+</span>
                <small>Adicionar fotos</small>
            </label>
        </div>
        <input type="file" name="photos[]" id="photo-input" accept="image/*" multiple hidden />
        <p class="form-hint">Até 12 fotos. No celular, abre a câmera ou a galeria. As fotos são reduzidas antes de enviar.</p>

        </article>

        <article class="settings-card">
            <h2>Serviço</h2>


        <label class="label" for="defect">Defeito relatado pelo cliente *</label>
        <textarea class="input textarea" name="defect" id="defect" rows="3" placeholder="Ex.: tela trincada, touch não funciona"><?php echo $value("defect"); ?></textarea>
        <div class="validate-message" id="defect-message"></div>

        <label class="label" for="service">Serviço a ser realizado *</label>
        <textarea class="input textarea" name="service" id="service" rows="3" placeholder="Ex.: troca de frontal"><?php echo $value("service"); ?></textarea>
        <div class="validate-message" id="service-message"></div>

        <label class="label" for="deadline">Prazo de entrega</label>
        <input class="input input-date" type="date" name="deadline" id="deadline" value="<?php echo $value("deadline"); ?>" />
        <div class="deadline-shortcuts">
            <?php foreach([0 => "Hoje", 1 => "Amanhã", 3 => "3 dias", 7 => "1 semana"] as $days => $label): ?>
                <button type="button" class="chip" data-days="<?php echo $days; ?>"><?php echo $label; ?></button>
            <?php endforeach; ?>
        </div>

        <?php $team = isset($team) ? $team : []; ?>
        <?php if(count($team) > 1 || (count($team) == 1 && !empty($current['technician']))): ?>
            <label class="label" for="technician">Técnico responsável</label>
            <select class="input" name="technician" id="technician">
                <option value="">Ninguém definido</option>
                <?php foreach($team as $member): ?>
                    <option value="<?php echo $member['id']; ?>" <?php echo isset($current['technician']) && (int) $current['technician'] === $member['id'] ? "selected" : ""; ?>>
                        <?php echo htmlspecialchars($member['name'])." (".Access::ROLES[$member['role']].")"; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        <?php elseif(count($team) == 1): ?>
            <!-- Loja com uma pessoa só: ela é a responsável -->
            <input type="hidden" name="technician" value="<?php echo $team[0]['id']; ?>" />
        <?php endif; ?>

        </article>

        <article class="settings-card">
            <h2>Peças e valores</h2>
            <p class="form-hint">Peças do estoque ou compradas à parte (opcional). O custo entra no cálculo do lucro.</p>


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
                <?php
                    // Peças de parceiros que liberaram o uso: valor = preço de venda deles (ou o custo, se não tiver preço de venda); baixa no estoque deles ao concluir
                    $byPartner = [];
                    foreach(($partnerStock ?? []) as $item){ $byPartner[$item['partner_name']][] = $item; }
                ?>
                <?php foreach($byPartner as $partnerName => $items): ?>
                    <optgroup label="<?php echo htmlspecialchars("Estoque de ".$partnerName); ?>">
                        <?php foreach($items as $item): ?>
                            <?php $partName = htmlspecialchars($item['description'].(stripos((string) $item['type'], "aplica") === false && $item['type'] ? " (".$item['type'].")" : "")); ?>
                            <option value="p<?php echo (int) $item['id']; ?>"
                                data-name="<?php echo $partName; ?>"
                                data-partner="<?php echo htmlspecialchars($partnerName); ?>"
                                data-price="<?php echo (float) $item['price']; ?>"
                                data-qty="<?php echo (int) $item['show_quantity'] ? (int) $item['quantity'] : 99; ?>">
                                <?php echo $partName." · R$ ".number_format((float) $item['price'], 2, ",", ".")." · ".((int) $item['show_quantity'] ? (int) $item['quantity']." no parceiro" : "disponível no parceiro"); ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
            <input class="input" type="number" id="part-qty" min="1" max="99" value="1" aria-label="Quantidade" />
            <button class="button" type="button" id="add-part">Adicionar</button>
        </div>
        <div class="validate-message" id="part-message"></div>
        <?php if(!empty($partnerStock)): ?>
            <p class="form-hint">Peças de parceiros (grupo "Estoque de...") ficam reservadas ao salvar a O.S e a loja parceira recebe no WhatsApp a peça, o valor e o seu contato. Se a peça sair da O.S ou a O.S for cancelada, ela é avisada de novo. A baixa no estoque dela é feita ao concluir e o valor entra como conta a pagar no seu financeiro.</p>
        <?php endif; ?>
        <?php if(!empty($partnersConsultOnly)): ?>
            <p class="form-hint">Estoque só para consulta: <?php echo htmlspecialchars(implode(", ", $partnersConsultOnly)); ?>. Para usar as peças nas O.S, peça para a empresa marcar "Permitir usar as peças nas O.S dele" em Parcerias.</p>
        <?php endif; ?>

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

        <?php if($isNew): ?>
            <details class="deposit-box">
                <summary>Cliente deixou um sinal (adiantamento)?</summary>
                <div class="deposit-fields">
                    <div>
                        <label class="label" for="sinal_amount">Valor do sinal</label>
                        <input class="input money-input" type="tel" name="sinal_amount[]" id="sinal_amount" placeholder="R$ 0,00" />
                    </div>
                    <div>
                        <label class="label" for="sinal_method">Forma</label>
                        <select class="input" name="sinal_method[]" id="sinal_method">
                            <?php foreach(Payment::METHODS as $key => $label): ?>
                                <option value="<?php echo $key; ?>" <?php echo $key == "pix" ? "selected" : ""; ?>><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="deposit-installments" hidden>
                        <label class="label" for="sinal_installments">Parcelas</label>
                        <select class="input" name="sinal_installments[]" id="sinal_installments">
                            <?php for($i = 1; $i <= 12; $i++): ?><option value="<?php echo $i; ?>"><?php echo $i; ?>x</option><?php endfor; ?>
                        </select>
                    </div>
                </div>
                <p class="form-hint">O restante é cobrado na entrega. O sinal entra no caixa hoje.</p>
            </details>
            <script>
                (() => {
                    const amount = document.getElementById("sinal_amount");
                    const method = document.getElementById("sinal_method");
                    const parcels = document.querySelector(".deposit-installments");
                    amount.addEventListener("input", () => {
                        const digits = amount.value.replace(/\D/g, "").replace(/^0+/, "");
                        amount.value = digits ? (Number(digits) / 100).toLocaleString("pt-BR", { style: "currency", currency: "BRL" }) : "";
                    });
                    method.addEventListener("change", () => parcels.hidden = method.value !== "credito");
                })();
            </script>
            <label class="budget-option">
                <input type="checkbox" name="send_budget" value="1" <?php echo Setting::enabled("budget_default") ? "checked" : ""; ?> />
                <div>
                    <strong>Enviar orçamento para o cliente aprovar</strong>
                    <span>A O.S começa como "Aguardando aprovação". O cliente aprova ou recusa pelo link de acompanhamento (envie pelo WhatsApp).</span>
                </div>
            </label>
        <?php else: ?>
            <?php if(in_array($current['status'], ["aberta", "em_andamento"])): ?>
                <label class="budget-option" id="new-budget-option">
                    <input type="checkbox" name="new_budget" value="1" />
                    <div>
                        <strong>Enviar como novo orçamento para o cliente aprovar</strong>
                        <span>Use quando o valor ou o serviço mudou e o cliente precisa autorizar de novo. A O.S volta para "Aguardando aprovação" e o cliente aprova pelo link.</span>
                    </div>
                </label>
            <?php endif; ?>

            <?php if(Setting::get("wa_enabled") === "1" && Setting::get("wa_auto_alteracao") === "1"): ?>
                <label class="budget-option budget-option-soft">
                    <input type="checkbox" name="notify_changes" value="1" checked />
                    <div>
                        <strong>Avisar o cliente pelo WhatsApp se mudar a previsão, o valor ou o serviço</strong>
                        <span>Só envia se uma dessas informações mudar. Desmarque para corrigir algo sem avisar.</span>
                    </div>
                </label>
            <?php endif; ?>
        <?php endif; ?>

        <label class="label" for="notes">Observações internas</label>
        <textarea class="input textarea" name="notes" id="notes" rows="2" placeholder="Ex.: aparelho com arranhões na tampa"><?php echo $value("notes"); ?></textarea>

        </article>

        <div class="settings-actions sticky-actions">
            <a class="button button-secondary" href="/servicos">Cancelar</a>
            <button class="button button-primary" type="submit"><?php echo $submitText; ?></button>
        </div>
    </form>
</div>

<script>
    // Peças já vinculadas (na edição)
    const ORDER_PARTS = <?php echo json_encode(array_map(function($part){
        return [
            "stock_id" => (int) $part['stock_id'],
            "partner" => !empty($part['partner_store']),
            "description" => $part['description'],
            "quantity" => (int) $part['quantity'],
            "cost" => (float) $part['cost']
        ];
    }, $parts), JSON_INVALID_UTF8_SUBSTITUTE); ?>;
</script>
