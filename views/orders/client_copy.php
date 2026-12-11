<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title><?php echo htmlspecialchars($title); ?></title>
    <link rel="shortcut icon" href="<?php echo Setting::logoUrl($owner); ?>" />
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/print-order.css"); ?>">
</head>
<body class="copy-page">
    <?php
        $via = 1;
        $code = htmlspecialchars($code);
        // Orçamento aguardando: o cliente aprova assinando a O.S (a assinatura antiga, se houver, é substituída)
        $approving = $order['status'] == "aguardando_aprovacao";
        $canSign = $approving || (empty($signature) && $order['status'] != "cancelada");
        $priceText = "R$ ".number_format((float) $order['price'], 2, ",", ".");
    ?>

    <nav class="copy-toolbar">
        <a href="/acompanhar/<?php echo $code; ?>">&larr; Acompanhar serviço</a>
        <div>
            <?php if($canSign): ?><a class="copy-button green" href="#assinar"><?php echo $approving ? "Aprovar e assinar" : "Assinar"; ?></a><?php endif; ?>
            <button type="button" class="copy-button light" onclick="window.print()">Salvar PDF / imprimir</button>
        </div>
    </nav>

    <?php if($message !== ""): ?>
        <div class="copy-message"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <?php if($approving): ?>
        <div class="copy-status pending">Confira o orçamento de <strong><?php echo $priceText; ?></strong> abaixo. Para aprovar, assine a O.S no final da página.</div>
    <?php elseif(!empty($signature)): ?>
        <div class="copy-status">
            ✓ O.S assinada por <strong><?php echo htmlspecialchars($signature['name']); ?></strong> em <?php echo date("d/m/Y \à\s H:i", strtotime($signature['created'])); ?>.
            Para guardar uma cópia, toque em "Salvar PDF / imprimir" e escolha "Salvar como PDF".
        </div>
    <?php elseif($canSign): ?>
        <div class="copy-status pending">Confira os dados da sua O.S abaixo e assine no final da página.</div>
    <?php endif; ?>

    <?php require("views/orders/sheet.php"); ?>

    <?php if($canSign): ?>
        <form class="sign-box" id="assinar" method="POST" action="/acompanhar/assinar/<?php echo $code; ?>">
            <?php if($approving): ?>
                <h2>Aprovar o orçamento e assinar</h2>
                <p>Ao assinar, você <strong>aprova o orçamento de <?php echo $priceText; ?></strong>, autoriza a loja a realizar o serviço descrito e confirma que conferiu os dados do aparelho, o defeito informado, o estado em que ele foi deixado e os termos de garantia desta O.S.</p>
                <input type="hidden" name="approve" value="1" />
            <?php else: ?>
                <h2>Assinar a O.S</h2>
                <p>Ao assinar, você confirma que conferiu os dados do aparelho, o defeito informado, o estado em que ele foi deixado e os termos de garantia desta O.S.</p>
            <?php endif; ?>

            <label for="sign-name">Nome completo</label>
            <input type="text" name="name" id="sign-name" maxlength="150" value="<?php echo htmlspecialchars($order['name']); ?>" autocomplete="name" required />

            <label for="sign-document">CPF (opcional)</label>
            <input type="text" name="document" id="sign-document" maxlength="18" inputmode="numeric" value="<?php echo htmlspecialchars(preg_match("/\d/", (string) $order['cpf']) ? $order['cpf'] : ""); ?>" />

            <label>Assinatura</label>
            <div class="sign-pad-wrap">
                <canvas id="sign-pad" aria-label="Quadro para assinar com o dedo"></canvas>
                <span></span>
                <small>Assine aqui com o dedo ou o mouse</small>
            </div>
            <input type="hidden" name="signature" id="sign-data" />

            <label class="sign-agree">
                <input type="checkbox" name="agree" value="1" id="sign-agree" />
                <span>Li e concordo com as informações e os termos desta ordem de serviço<?php echo $approving ? " e aprovo o orçamento" : ""; ?>. Concordo em assinar eletronicamente, conforme os <a href="/termos" target="_blank" rel="noopener">termos de uso</a> e a <a href="/privacidade" target="_blank" rel="noopener">política de privacidade</a>.</span>
            </label>

            <div class="sign-actions">
                <button type="button" class="copy-button light" id="sign-clear">Limpar</button>
                <button type="submit" class="copy-button green" id="sign-submit"><?php echo $approving ? "Aprovar e assinar" : "Assinar O.S"; ?></button>
            </div>

            <p class="sign-legal">Assinatura eletrônica: ficam registrados o nome, a data e hora, o endereço IP, o aparelho usado e um código de verificação do conteúdo da O.S no momento da assinatura.</p>
        </form>

        <script src="<?php echo Asset::url("/assets/js/signaturePad.js"); ?>"></script>
        <script>
            (() => {
                const pad = createSignaturePad(document.getElementById("sign-pad"));
                const form = document.getElementById("assinar");
                document.getElementById("sign-clear").addEventListener("click", pad.clear);

                form.addEventListener("submit", (event) => {
                    if (document.getElementById("sign-name").value.trim().length < 3) {
                        event.preventDefault();
                        alert("Digite o seu nome completo.");
                    } else if (pad.points() < 15) {
                        event.preventDefault();
                        alert("Desenhe a sua assinatura no quadro.");
                    } else if (!document.getElementById("sign-agree").checked) {
                        event.preventDefault();
                        alert("Marque que você leu e concorda com a O.S.");
                    } else {
                        document.getElementById("sign-data").value = pad.toPNG();
                        document.getElementById("sign-submit").disabled = true;
                        document.getElementById("sign-submit").textContent = "Enviando...";
                    }
                });

                // Veio do botão "Aprovar" da página de acompanhamento: já leva até a assinatura
                if (new URLSearchParams(location.search).has("aprovar")) {
                    setTimeout(() => form.scrollIntoView({ behavior: "smooth" }), 300);
                }
            })();
        </script>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js"></script>
    <script>
        document.querySelectorAll(".qrcode").forEach(element => {
            if (typeof qrcode === "undefined") return;
            const qr = qrcode(0, "M");
            qr.addData(element.dataset.link);
            qr.make();
            element.innerHTML = qr.createSvgTag({ cellSize: 3, margin: 0 });
        });
    </script>
<script src="<?php echo Asset::url("/assets/js/cookies.js"); ?>"></script>
</body>
</html>
