<?php
    $money = function($v){ return "R$ ".number_format((float) $v, 2, ",", "."); };
    $e = function($v){ return htmlspecialchars((string) $v); };
    $store = Branch::documentStore((new Setting())->getAll($_SESSION['id']), $sale['branch_id'] ?? null);
    $paid = array_filter($sale['payments'], function($p){ return !$p['canceled_at']; });

    // Texto do recibo para o WhatsApp
    $text = "*".$store['store_name']."*\nRecibo da venda #".$sale['id']." · ".date("d/m/Y H:i", strtotime($sale['created']))."\n\n";
    foreach($sale['items'] as $item){
        $text .= $item['quantity']."x ".$item['description']." · ".$money($item['unit_price'] * $item['quantity'])."\n";
    }
    if($sale['discount'] > 0) $text .= "Desconto: − ".$money($sale['discount'])."\n";
    $text .= "*Total: ".$money($sale['total'])."*\n";
    foreach($paid as $p){
        $text .= (Payment::METHODS[$p['method']] ?? $p['method']).((int) $p['installments'] > 1 ? " ".$p['installments']."x" : "").": ".$money($p['amount'])."\n";
    }
    if($store['pos_receipt_footer']) $text .= "\n".$store['pos_receipt_footer'];
    $phone = preg_replace("/\D/", "", (string) $sale['client_phone']);
    if($phone !== "" && strlen($phone) <= 11) $phone = "55".$phone;
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $e($title); ?></title>
    <style>
        *{ box-sizing: border-box; margin: 0; padding: 0; }
        body{ font-family: "Courier New", ui-monospace, monospace; background: #e5e5e5; color: #111; font-size: 12px; }
        .receipt{ width: 80mm; max-width: 100%; margin: 16px auto; background: #fff; padding: 12px 10px; }
        .center{ text-align: center; }
        h1{ font-size: 15px; margin-bottom: 2px; }
        .muted{ color: #444; }
        hr{ border: none; border-top: 1px dashed #777; margin: 8px 0; }
        table{ width: 100%; border-collapse: collapse; }
        td{ padding: 2px 0; vertical-align: top; }
        td.r{ text-align: right; white-space: nowrap; padding-left: 6px; }
        .total td{ font-weight: bold; font-size: 14px; }
        .canceled{ border: 2px solid #b91c1c; color: #b91c1c; text-align: center; font-weight: bold; padding: 4px; margin-bottom: 8px; }
        .actions{ width: 80mm; max-width: 100%; margin: 0 auto 20px; display: flex; gap: 8px; }
        .actions a, .actions button{ flex: 1; padding: 10px; border-radius: 10px; border: none; font: 600 13px sans-serif; text-align: center; cursor: pointer; text-decoration: none; background: #111; color: #fff; }
        .actions .wa{ background: #16a34a; }
        @media print{ body{ background: #fff; } .receipt{ margin: 0; width: 100%; } .actions{ display: none; } @page{ size: 80mm auto; margin: 2mm; } }
    </style>
</head>
<body>
    <div class="receipt">
        <?php if($sale['canceled_at']): ?><div class="canceled">VENDA CANCELADA</div><?php endif; ?>
        <div class="center">
            <h1><?php echo $e($store['store_name']); ?></h1>
            <?php if($store['store_document']): ?><div class="muted"><?php echo $e($store['store_document']); ?></div><?php endif; ?>
            <?php if($store['store_address']): ?><div class="muted"><?php echo $e($store['store_address']); ?></div><?php endif; ?>
            <?php if($store['store_phone']): ?><div class="muted"><?php echo $e($store['store_phone']); ?></div><?php endif; ?>
        </div>
        <hr>
        <div>RECIBO · VENDA #<?php echo (int) $sale['id']; ?></div>
        <div class="muted"><?php echo date("d/m/Y H:i", strtotime($sale['created'])); ?> · <?php echo $e($sale['user_name']); ?></div>
        <?php if($sale['client_name']): ?><div>Cliente: <?php echo $e($sale['client_name']); ?></div><?php endif; ?>
        <hr>
        <table>
            <?php foreach($sale['items'] as $item): ?>
                <tr><td><?php echo (int) $item['quantity']; ?>x <?php echo $e($item['description']); ?><br><span class="muted"><?php echo $money($item['unit_price']); ?> un.</span></td><td class="r"><?php echo $money($item['unit_price'] * $item['quantity']); ?></td></tr>
            <?php endforeach; ?>
        </table>
        <hr>
        <table>
            <tr><td>Subtotal</td><td class="r"><?php echo $money($sale['subtotal']); ?></td></tr>
            <?php if($sale['discount'] > 0): ?><tr><td>Desconto</td><td class="r">− <?php echo $money($sale['discount']); ?></td></tr><?php endif; ?>
            <tr class="total"><td>TOTAL</td><td class="r"><?php echo $money($sale['total']); ?></td></tr>
            <?php foreach($sale['payments'] as $p): ?>
                <tr class="muted"><td><?php echo $e(Payment::METHODS[$p['method']] ?? $p['method']).((int) $p['installments'] > 1 ? " ".$p['installments']."x" : "").($p['canceled_at'] ? " (estornado)" : ""); ?></td><td class="r"><?php echo $money($p['amount']); ?></td></tr>
            <?php endforeach; ?>
        </table>
        <hr>
        <div class="center muted">Documento sem valor fiscal</div>
        <?php if($store['pos_receipt_footer']): ?><div class="center" style="margin-top:6px"><?php echo $e($store['pos_receipt_footer']); ?></div><?php endif; ?>
    </div>
    <div class="actions">
        <button type="button" onclick="window.print()">Imprimir</button>
        <a class="wa" href="https://wa.me/<?php echo $phone; ?>?text=<?php echo rawurlencode($text); ?>" target="_blank" rel="noopener">Enviar no WhatsApp</a>
    </div>
</body>
</html>
