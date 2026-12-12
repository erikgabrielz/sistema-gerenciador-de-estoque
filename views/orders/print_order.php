<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title; ?></title>
    <link rel="shortcut icon" href="<?php echo Setting::logoUrl(); ?>" />
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/print-order.css"); ?>">
</head>
<body>
    <?php
        $e = function($v){ return htmlspecialchars((string) $v); };
        $owner = $_SESSION['id'];
        $store = (new Setting())->getAll($owner);
    ?>

    <nav class="no-print toolbar">
        <a href="/servicos">&larr; Voltar</a>
        <button onclick="window.print()">Imprimir</button>
    </nav>

    <?php for($via = 1; $via <= 2; $via++): ?>
        <?php require("views/orders/sheet.php"); ?>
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
