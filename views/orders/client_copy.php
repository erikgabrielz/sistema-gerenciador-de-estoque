<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title><?php echo htmlspecialchars($title); ?></title>
    <link rel="shortcut icon" href="<?php echo Setting::logoUrl($owner); ?>" />
    <link rel="stylesheet" type="text/css" href="<?php echo BASE_URL; ?>/assets/css/print-order.css">
</head>
<body class="copy-page">
    <?php
        $via = 1;
        $code = htmlspecialchars($code);
        $canSign = empty($signature) && $order['status'] != "cancelada";
    ?>

    <nav class="copy-toolbar">
        <a href="/acompanhar/<?php echo $code; ?>">&larr; Acompanhar serviço</a>
        <div>
            <?php if($canSign): ?><a class="copy-button green" href="#assinar">Assinar</a><?php endif; ?>
            <button type="button" class="copy-button light" onclick="window.print()">Salvar PDF / imprimir</button>
        </div>
    </nav>

    <?php if($message !== ""): ?>
        <div class="copy-message"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <?php if(!empty($signature)): ?>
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
            <h2>Assinar a O.S</h2>
            <p>Ao assinar, você confirma que conferiu os dados do aparelho, o defeito informado, o estado em que ele foi deixado e os termos de garantia desta O.S.</p>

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
                <span>Li e concordo com as informações e os termos desta ordem de serviço.</span>
            </label>

            <div class="sign-actions">
                <button type="button" class="copy-button light" id="sign-clear">Limpar</button>
                <button type="submit" class="copy-button green" id="sign-submit">Assinar O.S</button>
            </div>

            <p class="sign-legal">Assinatura eletrônica: ficam registrados o nome, a data e hora, o endereço IP, o aparelho usado e um código de verificação do conteúdo da O.S no momento da assinatura.</p>
        </form>

        <script>
            // Quadro de assinatura (dedo, caneta ou mouse)
            (() => {
                const canvas = document.getElementById("sign-pad");
                const ctx = canvas.getContext("2d");
                const form = document.getElementById("assinar");
                let drawing = false, last = null, points = 0;

                const resize = () => {
                    // Guarda o desenho, ajusta à tela (nitidez no celular) e redesenha
                    const saved = points > 0 ? canvas.toDataURL() : null;
                    const ratio = Math.max(window.devicePixelRatio || 1, 1);
                    canvas.width = canvas.offsetWidth * ratio;
                    canvas.height = canvas.offsetHeight * ratio;
                    ctx.scale(ratio, ratio);
                    ctx.lineWidth = 2.4;
                    ctx.lineCap = "round";
                    ctx.lineJoin = "round";
                    ctx.strokeStyle = "#111";
                    if (saved) {
                        const image = new Image();
                        image.onload = () => ctx.drawImage(image, 0, 0, canvas.offsetWidth, canvas.offsetHeight);
                        image.src = saved;
                    }
                };

                const position = (event) => {
                    const rect = canvas.getBoundingClientRect();
                    return { x: event.clientX - rect.left, y: event.clientY - rect.top };
                };

                canvas.addEventListener("pointerdown", (event) => {
                    drawing = true;
                    last = position(event);
                    canvas.setPointerCapture(event.pointerId);
                    ctx.beginPath();
                    ctx.arc(last.x, last.y, 1.1, 0, Math.PI * 2);
                    ctx.fillStyle = "#111";
                    ctx.fill();
                    points++;
                });

                canvas.addEventListener("pointermove", (event) => {
                    if (!drawing) return;
                    const point = position(event);
                    ctx.beginPath();
                    ctx.moveTo(last.x, last.y);
                    ctx.lineTo(point.x, point.y);
                    ctx.stroke();
                    last = point;
                    points++;
                });

                ["pointerup", "pointercancel", "pointerleave"].forEach(type => canvas.addEventListener(type, () => drawing = false));

                document.getElementById("sign-clear").addEventListener("click", () => {
                    ctx.clearRect(0, 0, canvas.width, canvas.height);
                    points = 0;
                });

                // Recorta só a área desenhada (imagem menor e centralizada na O.S)
                const exportSignature = () => {
                    const { width, height } = canvas;
                    const pixels = ctx.getImageData(0, 0, width, height).data;
                    let top = height, left = width, right = 0, bottom = 0;

                    for (let y = 0; y < height; y++) {
                        for (let x = 0; x < width; x++) {
                            if (pixels[(y * width + x) * 4 + 3] > 0) {
                                if (x < left) left = x;
                                if (x > right) right = x;
                                if (y < top) top = y;
                                if (y > bottom) bottom = y;
                            }
                        }
                    }

                    const pad = 10;
                    left = Math.max(0, left - pad); top = Math.max(0, top - pad);
                    right = Math.min(width, right + pad); bottom = Math.min(height, bottom + pad);

                    // Reduz para no máximo 600px de largura
                    const scale = Math.min(1, 600 / (right - left));
                    const output = document.createElement("canvas");
                    output.width = Math.round((right - left) * scale);
                    output.height = Math.round((bottom - top) * scale);
                    output.getContext("2d").drawImage(canvas, left, top, right - left, bottom - top, 0, 0, output.width, output.height);

                    return output.toDataURL("image/png");
                };

                form.addEventListener("submit", (event) => {
                    if (document.getElementById("sign-name").value.trim().length < 3) {
                        event.preventDefault();
                        alert("Digite o seu nome completo.");
                    } else if (points < 15) {
                        event.preventDefault();
                        alert("Desenhe a sua assinatura no quadro.");
                    } else if (!document.getElementById("sign-agree").checked) {
                        event.preventDefault();
                        alert("Marque que você leu e concorda com a O.S.");
                    } else {
                        document.getElementById("sign-data").value = exportSignature();
                        document.getElementById("sign-submit").disabled = true;
                        document.getElementById("sign-submit").textContent = "Enviando...";
                    }
                });

                window.addEventListener("resize", resize);
                resize();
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
</body>
</html>
