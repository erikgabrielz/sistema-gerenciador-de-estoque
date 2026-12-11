// Desbloqueio do aparelho na O.S: senha (texto) ou padrão (desenho nas 9 bolinhas)
// O valor final vai no campo oculto #device_password:
//   senha  => o texto digitado
//   padrão => "padrao:1-5-9-6" (bolinhas de 1 a 9, da esquerda para a direita, de cima para baixo)
const patternPad = document.getElementById("pattern-pad");

if (patternPad) {
    const hiddenInput = document.getElementById("device_password");
    const passwordInput = document.getElementById("lock-password-input");
    const passwordBox = document.getElementById("lock-password");
    const patternBox = document.getElementById("lock-pattern");
    const sequenceText = document.getElementById("pattern-sequence");
    const radios = document.querySelectorAll('input[name="lock_type"]');
    const SVG_NS = "http://www.w3.org/2000/svg";

    // Centro de cada bolinha (1 a 9)
    const dots = {};
    for (let i = 0; i < 9; i++) {
        dots[i + 1] = { x: 50 + (i % 3) * 100, y: 50 + Math.floor(i / 3) * 100 };
    }

    let sequence = [];
    let drawing = false;
    let pointer = null;

    const lockType = () => document.querySelector('input[name="lock_type"]:checked').value;

    const sync = () => {
        if (lockType() == "padrao") {
            hiddenInput.value = sequence.length > 0 ? "padrao:" + sequence.join("-") : "";
        } else {
            hiddenInput.value = passwordInput.value.trim();
        }
    };

    const svgElement = (name, attributes) => {
        const element = document.createElementNS(SVG_NS, name);
        Object.entries(attributes).forEach(([key, value]) => element.setAttribute(key, value));
        return element;
    };

    const render = () => {
        patternPad.innerHTML = "";

        // Linhas entre as bolinhas
        if (sequence.length > 0) {
            const points = sequence.map(n => `${dots[n].x},${dots[n].y}`);
            if (drawing && pointer) points.push(`${pointer.x},${pointer.y}`);

            patternPad.appendChild(svgElement("polyline", {
                points: points.join(" "),
                class: "pattern-line"
            }));
        }

        // Bolinhas
        Object.entries(dots).forEach(([number, dot]) => {
            const order = sequence.indexOf(Number(number));
            const selected = order !== -1;

            if (order === 0) {
                patternPad.appendChild(svgElement("circle", { cx: dot.x, cy: dot.y, r: 26, class: "pattern-start" }));
            }

            patternPad.appendChild(svgElement("circle", {
                cx: dot.x, cy: dot.y, r: selected ? 14 : 10,
                class: selected ? "pattern-dot selected" : "pattern-dot"
            }));

            if (selected) {
                const label = svgElement("text", { x: dot.x + 18, y: dot.y - 16, class: "pattern-order" });
                label.textContent = order + 1;
                patternPad.appendChild(label);
            }
        });

        sequenceText.textContent = sequence.length > 0
            ? `Padrão com ${sequence.length} pontos ✓`
            : "Nenhum padrão desenhado";

        sync();
    };

    // Converte a posição do mouse/dedo para as coordenadas do SVG (0 a 300)
    const toSvgPoint = (event) => {
        const box = patternPad.getBoundingClientRect();
        return {
            x: (event.clientX - box.left) * 300 / box.width,
            y: (event.clientY - box.top) * 300 / box.height
        };
    };

    const dotAt = (point) => {
        for (const [number, dot] of Object.entries(dots)) {
            if (Math.hypot(point.x - dot.x, point.y - dot.y) < 32) return Number(number);
        }
        return null;
    };

    const addDot = (number) => {
        if (number === null || sequence.includes(number)) return;

        // Igual ao Android: passar por cima de uma bolinha no meio do caminho também marca ela (ex.: 1 → 3 marca o 2)
        const last = sequence[sequence.length - 1];
        if (last) {
            const middleX = (dots[last].x + dots[number].x) / 2;
            const middleY = (dots[last].y + dots[number].y) / 2;
            const middle = dotAt({ x: middleX, y: middleY });

            if (middle && middle !== last && middle !== number && !sequence.includes(middle)
                && dots[middle].x == middleX && dots[middle].y == middleY) {
                sequence.push(middle);
            }
        }

        sequence.push(number);
    };

    patternPad.addEventListener("pointerdown", (event) => {
        event.preventDefault();
        patternPad.setPointerCapture(event.pointerId);
        sequence = [];
        drawing = true;
        pointer = toSvgPoint(event);
        addDot(dotAt(pointer));
        render();
    });

    patternPad.addEventListener("pointermove", (event) => {
        if (!drawing) return;
        pointer = toSvgPoint(event);
        addDot(dotAt(pointer));
        render();
    });

    const stopDrawing = () => {
        drawing = false;
        pointer = null;
        // Um padrão com uma bolinha só não existe; descarta
        if (sequence.length == 1) sequence = [];
        render();
    };

    patternPad.addEventListener("pointerup", stopDrawing);
    patternPad.addEventListener("pointercancel", stopDrawing);

    document.getElementById("pattern-clear").addEventListener("click", () => {
        sequence = [];
        render();
    });

    radios.forEach(radio => {
        radio.addEventListener("change", () => {
            const isPattern = lockType() == "padrao";
            patternBox.classList.toggle("hidden", !isPattern);
            passwordBox.classList.toggle("hidden", isPattern);

            radios.forEach(other => other.closest(".chip").classList.toggle("active", other.checked));
            sync();
        });
    });

    passwordInput.addEventListener("input", sync);

    // Na edição, carrega o padrão já salvo
    if (hiddenInput.value.indexOf("padrao:") === 0) {
        sequence = hiddenInput.value.replace("padrao:", "").split("-").map(Number).filter(n => n >= 1 && n <= 9);
    }

    render();
}
