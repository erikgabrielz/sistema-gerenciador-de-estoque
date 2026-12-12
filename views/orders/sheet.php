<?php
    // Uma via da O.S (cliente = 1, loja = 2). Usada na impressão da loja e na via online do cliente.
    // Variáveis: $order, $parts, $store, $owner (id da loja), $via, $signature (ou null), $signatureValid
    $e = function($v){ return htmlspecialchars((string) $v); };
    $checklist = !empty($order['checklist']) ? json_decode($order['checklist'], true) : [];
    $store = Branch::documentStore($store, $order['branch_id'] ?? null);
?>
<main class="sheet">
        <header class="sheet-header">
            <div class="store">
                <?php if(!empty($store['store_logo'])): ?>
                    <img class="store-logo" src="<?php echo Setting::logoUrl($owner); ?>" alt="" />
                <?php endif; ?>
                <div>
                    <h1><?php echo $e($store['store_name']); ?></h1>
                    <?php if(!empty($store['store_document'])): ?><p>CNPJ/CPF: <?php echo $e($store['store_document']); ?></p><?php endif; ?>
                    <?php if(!empty($store['store_address'])): ?><p><?php echo $e($store['store_address']); ?></p><?php endif; ?>
                    <?php
                        $contacts = array_filter([$store['store_phone'], $store['store_whatsapp'] ? "WhatsApp ".$store['store_whatsapp'] : "", $store['store_email']]);
                        if(!empty($contacts)) echo "<p>".$e(implode(" · ", $contacts))."</p>";
                    ?>
                    <p class="via"><?php echo $via == 1 ? "Via do cliente" : "Via da loja"; ?></p>
                </div>
            </div>
            <div class="right">
                <h2>O.S #<?php echo $e($order['id']); ?></h2>
                <p>Entrada: <?php echo date("d/m/Y H:i", strtotime($order['created_at'])); ?></p>
                <p>Status: <strong><?php echo ORDER_STATUS[$order['status']]; ?></strong></p>
                <?php if(!empty($order['deadline'])): ?>
                    <p>Previsão: <strong><?php echo date("d/m/Y", strtotime($order['deadline'])); ?></strong></p>
                <?php endif; ?>
                <?php if(!empty($order['warranty_until'])): ?>
                    <p>Garantia até: <strong><?php echo date("d/m/Y", strtotime($order['warranty_until'])); ?></strong></p>
                <?php endif; ?>
            </div>
        </header>

        <section class="block">
            <h3>Cliente</h3>
            <p><strong><?php echo $e($order['name']); ?></strong> &mdash; CPF/CNPJ: <?php echo $e($order['cpf']); ?></p>
            <p>Telefone: <?php echo $e($order['phone']); ?> &nbsp;|&nbsp; E-mail: <?php echo $e($order['email']); ?></p>
            <p><?php echo $e($order['street']).", ".$e($order['number'])." - ".$e($order['district'])." - ".$e($order['city'])."/".$e($order['uf']); ?></p>
        </section>

        <section class="block">
            <h3>Aparelho</h3>
            <p>Modelo: <strong><?php echo $e($order['model']); ?></strong></p>
            <?php if(!empty($order['imei'])): ?><p>IMEI / Série: <?php echo $e($order['imei']); ?></p><?php endif; ?>
            <?php if($via == 2 && !empty($order['device_password'])): ?>
                <?php if(strpos($order['device_password'], "padrao:") === 0): ?>
                    <?php
                        // Desenha o padrão: bolinhas 1 a 9 numa grade 3x3
                        $sequence = explode("-", substr($order['device_password'], 7));
                        $point = function($n){ $n = (int) $n - 1; return [20 + ($n % 3) * 40, 20 + intdiv($n, 3) * 40]; };
                        $points = implode(" ", array_map(function($n) use ($point){ return implode(",", $point($n)); }, $sequence));
                        $start = $point($sequence[0]);
                    ?>
                    <div class="pattern-print">
                        <span>Padrão de desbloqueio:</span>
                        <svg viewBox="0 0 120 120" width="90" height="90">
                            <?php for($n = 1; $n <= 9; $n++): $p = $point($n); ?>
                                <circle cx="<?php echo $p[0]; ?>" cy="<?php echo $p[1]; ?>" r="4" fill="#bbb" />
                            <?php endfor; ?>
                            <polyline points="<?php echo $points; ?>" fill="none" stroke="#111" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
                            <circle cx="<?php echo $start[0]; ?>" cy="<?php echo $start[1]; ?>" r="8" fill="none" stroke="#111" stroke-width="2" />
                        </svg>
                        <small>Começa no anel</small>
                    </div>
                <?php else: ?>
                    <p>Senha: <?php echo $e($order['device_password']); ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </section>

        <?php if(!empty($checklist) && Setting::enabled("print_checklist", $owner)): ?>
            <section class="block">
                <h3>Checklist de entrada</h3>
                <div class="checklist-print">
                    <?php foreach(Setting::checklistItemsFor($checklist, $owner) as $item => $label): ?>
                        <?php $answer = isset($checklist[$item]) ? $checklist[$item] : ""; ?>
                        <span class="check-<?php echo $answer === "" ? "na" : $answer; ?>">
                            <?php echo $answer === "ok" ? "✓" : ($answer === "defeito" ? "✗" : "–"); ?> <?php echo $label; ?>
                        </span>
                    <?php endforeach; ?>
                </div>
                <?php if(!empty($checklist['_obs'])): ?>
                    <p><strong>Estado físico:</strong> <?php echo $e($checklist['_obs']); ?></p>
                <?php endif; ?>
                <p class="legend">✓ funcionando &nbsp; ✗ com defeito &nbsp; – não testado</p>
            </section>
        <?php endif; ?>

        <section class="block">
            <h3>Defeito relatado</h3>
            <p><?php echo nl2br($e($order['defect'])); ?></p>
            <h3>Serviço</h3>
            <p><?php echo nl2br($e($order['service'])); ?></p>
            <?php if($via == 2 && !empty($order['notes'])): ?>
                <h3>Observações</h3>
                <p><?php echo nl2br($e($order['notes'])); ?></p>
            <?php endif; ?>
        </section>

        <?php if(!empty($parts)): ?>
            <section class="block">
                <h3>Peças utilizadas</h3>
                <table class="parts-table">
                    <?php foreach($parts as $part): ?>
                        <tr>
                            <td><?php echo $part['quantity']; ?>x <?php echo $e($part['description']); ?></td>
                            <?php if($via == 2): ?>
                                <td class="right">custo R$ <?php echo number_format($part['cost'] * $part['quantity'], 2, ",", "."); ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </section>
        <?php endif; ?>

        <section class="total">
            Valor do serviço: <strong>R$ <?php echo number_format($order['price'], 2, ",", "."); ?></strong>
            <?php if($via == 2): ?>
                <br><small>Custo das peças: R$ <?php echo number_format($order['parts_cost'], 2, ",", "."); ?> &nbsp;|&nbsp; Lucro: R$ <?php echo number_format($order['price'] - $order['parts_cost'], 2, ",", "."); ?></small>
            <?php endif; ?>
        </section>

        <?php if($via == 1 && !empty($order['tracking_code']) && Setting::enabled("print_qr", $owner)): ?>
            <section class="tracking-print">
                <div class="qrcode" data-link="<?php echo BASE_URL."/acompanhar/".$e($order['tracking_code']); ?>"></div>
                <div>
                    <strong>Acompanhe seu serviço em tempo real</strong>
                    <p>Aponte a câmera do celular para o QR code ou acesse:</p>
                    <p class="tracking-url"><?php echo BASE_URL."/acompanhar/".$e($order['tracking_code']); ?></p>
                    <p>Código: <strong><?php echo $e($order['tracking_code']); ?></strong></p>
                </div>
            </section>
        <?php endif; ?>

        <?php if($order['approval'] == "aprovado"): ?>
            <p class="terms"><strong>Orçamento aprovado pelo cliente</strong> em <?php echo date("d/m/Y H:i", strtotime($order['approval_at'])); ?><?php echo $order['approval_ip'] && $order['approval_ip'] != "loja" ? " pela página de acompanhamento" : " (registrado pela loja)"; ?>.</p>
        <?php endif; ?>

        <?php if(!empty($order['warranty_of'])): ?>
            <?php $results = ["analise" => "em análise", "coberta" => "coberto pela garantia, sem custo para o cliente", "negada" => "não coberto pela garantia"]; ?>
            <p class="terms"><strong>Retorno referente à O.S #<?php echo (int) $order['warranty_of']; ?></strong>: <?php echo isset($results[$order['warranty_result']]) ? $results[$order['warranty_result']] : ""; ?><?php echo $order['warranty_note'] !== "" ? " (".$e($order['warranty_note']).")" : ""; ?>.</p>
        <?php endif; ?>

        <?php if(!empty($order['warranty_until'])): ?>
            <p class="terms"><strong>Garantia deste serviço válida até <?php echo date("d/m/Y", strtotime($order['warranty_until'])); ?></strong> (entregue em <?php echo date("d/m/Y", strtotime($order['delivered_at'])); ?>).</p>
        <?php endif; ?>

        <p class="terms"><?php echo nl2br($e(Setting::warrantyText($owner))); ?></p>

        <?php if(Setting::get("print_footer", $owner) !== ""): ?>
            <p class="terms print-footer"><?php echo nl2br($e(Setting::get("print_footer", $owner))); ?></p>
        <?php endif; ?>

        <?php if(!empty($signature)): ?>
            <footer class="signatures signed">
                <div class="signed-box">
                    <img class="signature-image" src="<?php echo $e($signature['image']); ?>" alt="Assinatura do cliente" />
                    <span>Assinatura do cliente</span>
                </div>
                <?php if(!empty($signature['tech_image'])): ?>
                    <div class="signed-box">
                        <img class="signature-image" src="<?php echo $e($signature['tech_image']); ?>" alt="Assinatura do técnico" />
                        <span>Responsável técnico: <?php echo $e($signature['tech_name']); ?></span>
                    </div>
                <?php else: ?>
                    <div>Responsável técnico</div>
                <?php endif; ?>
            </footer>
            <p class="signature-stamp">
                Assinado eletronicamente por <strong><?php echo $e($signature['name']); ?></strong> em <?php echo date("d/m/Y \à\s H:i", strtotime($signature['created'])); ?>
                &middot; IP <?php echo $e($signature['ip']); ?> &middot; código de verificação <?php echo $e(strtoupper(substr($signature['hash'], 0, 12))); ?>
                <?php if(!empty($signature['tech_signed_at'])): ?><br>Técnico <strong><?php echo $e($signature['tech_name']); ?></strong> assinou em <?php echo date("d/m/Y \à\s H:i", strtotime($signature['tech_signed_at'])); ?><?php endif; ?>
                <?php if(!$signatureValid): ?><br><strong class="signature-warning">Atenção: a O.S foi alterada depois da assinatura (valor, serviço ou dados do aparelho).</strong><?php endif; ?>
            </p>
        <?php elseif(Setting::enabled("print_signatures", $owner)): ?>
            <footer class="signatures">
                <div>Assinatura do cliente</div>
                <div>Responsável técnico</div>
            </footer>
        <?php endif; ?>
    </main>
