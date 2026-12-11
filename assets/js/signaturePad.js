// Quadro de assinatura (dedo, caneta ou mouse). Usado na via do cliente e na assinatura do técnico.
// const pad = createSignaturePad(canvas); pad.points() / pad.clear() / pad.toPNG()
function createSignaturePad(canvas) {
    const ctx = canvas.getContext("2d");
    let drawing = false, last = null, points = 0;

    const resize = () => {
        // Guarda o desenho, ajusta à tela (nitidez no celular) e redesenha
        const saved = points > 0 ? canvas.toDataURL() : null;
        const ratio = Math.max(window.devicePixelRatio || 1, 1);
        canvas.width = canvas.offsetWidth * ratio;
        canvas.height = canvas.offsetHeight * ratio;
        ctx.setTransform(1, 0, 0, 1, 0, 0);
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

    // Recorta só a área desenhada (imagem menor e centralizada no documento)
    const toPNG = () => {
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

    window.addEventListener("resize", resize);
    resize();

    return {
        points: () => points,
        clear: () => { ctx.clearRect(0, 0, canvas.width, canvas.height); points = 0; },
        toPNG
    };
}
