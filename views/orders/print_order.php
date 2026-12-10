<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title; ?></title>
    <link rel="shortcut icon" href="<?php echo Setting::logoUrl(); ?>" />
    <link rel="stylesheet" type="text/css" href="<?php echo BASE_URL; ?>/assets/css/print-order.css">
</head>
<body>
    <?php
        $e = function($v){ return htmlspecialchars((string) $v); };
        $store = (new Setting())->getAll($_SESSION['id']);
        $checklist = !empty($order['checklist']) ? json_decode($order['checklist'], true) : [];
    ?>

    <nav class="no-print toolbar">
        <a href="/servicos">&larr; Voltar</a>
        <button onclick="window.print()">Imprimir</button>
    </nav>

    <?php for($via = 1; $via <= 2; $via++): ?>
    <main class="sheet">
        <header class="sheet-header">
            <div class="store">
                <?php if(!empty($store['store_logo'])): ?>
                    <img class="store-logo" src="<?php echo Setting::logoUrl(); ?>" alt="" />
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

        <?php if(!empty($checklist) && Setting::enabled("print_checklist")): ?>
            <section class="block">
                <h3>Checklist de entrada</h3>
                <div class="checklist-print">
                    <?php foreach(Setting::checklistItemsFor($checklist) as $item => $label): ?>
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

        <?php if($via == 1 && !empty($order['tracking_code']) && Setting::enabled("print_qr")): ?>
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

        <p class="terms"><?php echo nl2br($e(Setting::warrantyText())); ?></p>

        <?php if(Setting::get("print_footer") !== ""): ?>
            <p class="terms print-footer"><?php echo nl2br($e(Setting::get("print_footer"))); ?></p>
        <?php endif; ?>

        <?php if(Setting::enabled("print_signatures")): ?>
        <footer class="signatures">
            <div>Assinatura do cliente</div>
            <div>Responsável técnico</div>
        </footer>
        <?php endif; ?>
    </main>
    <?php endfor; ?>
    <script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js"></script>
    <script>
        // Gera o QR code do link de acompanhamento
        document.querySelectorAll(".qrcode").forEach(element => {
            if (typeof qrcode === "undefined") return;
            const qr = qrcode(0, "M");
            qr.addData(element.dataset.link);
            qr.make();
            element.innerHTML = qr.createSvgTag({ cellSize: 3, margin: 0 });
        });
    </script>
</body>
</html>
