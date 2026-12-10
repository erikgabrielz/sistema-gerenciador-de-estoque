// Modal genérico do sistema
// openModal({ title, html, wide }) => { element, body, close }
function openModal({ title = "", html = "", wide = false, onClose = null } = {}) {
    const overlay = document.createElement("div");
    overlay.className = "modal-overlay";
    overlay.innerHTML = `
        <div class="modal ${wide ? "modal-wide" : ""}" role="dialog" aria-modal="true">
            <div class="modal-header">
                <h3></h3>
                <button type="button" class="modal-close" aria-label="Fechar">&times;</button>
            </div>
            <div class="modal-body"></div>
        </div>`;

    overlay.querySelector("h3").textContent = title;
    const body = overlay.querySelector(".modal-body");
    body.innerHTML = html;

    const close = () => {
        overlay.classList.remove("show");
        document.removeEventListener("keydown", onKey);
        setTimeout(() => {
            overlay.remove();
            if (!document.querySelector(".modal-overlay")) document.body.classList.remove("modal-open");
        }, 150);
        if (onClose) onClose();
    };

    // Esc fecha só o modal de cima (ex.: O.S aberta por cima do cliente)
    const onKey = (event) => {
        const overlays = document.querySelectorAll(".modal-overlay");
        if (event.key === "Escape" && overlays[overlays.length - 1] === overlay) close();
    };

    overlay.addEventListener("mousedown", (event) => {
        if (event.target === overlay) close();
    });
    overlay.querySelector(".modal-close").addEventListener("click", close);
    document.addEventListener("keydown", onKey);

    document.body.appendChild(overlay);
    document.body.classList.add("modal-open");
    requestAnimationFrame(() => overlay.classList.add("show"));

    return { element: overlay, body, close };
}

// Utilitários compartilhados pelos modais
const modalUtils = {
    escape: (text) => String(text ?? "").replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[char]),

    money: (value) => Number(value || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }),

    dateTime: (value) => {
        if (!value) return "";
        const date = new Date(String(value).replace(" ", "T"));
        return date.toLocaleDateString('pt-BR') + " " + date.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    },

    date: (value) => {
        if (!value) return "";
        const [year, month, day] = String(value).substring(0, 10).split("-");
        return `${day}/${month}/${year}`;
    },

    // Campo "Não consta"/"Não informado" vira traço
    valueOrDash: (value) => {
        const text = String(value ?? "").trim();
        return text === "" || /^(n[ãa]o (consta|informado)|s\/n[ºo°]?)$/i.test(text) ? "—" : modalUtils.escape(text);
    },

    whatsappNumber: (phone) => {
        let digits = String(phone || "").replace(/\D/g, "");
        if (digits.length == 10 || digits.length == 11) digits = "55" + digits;
        return digits;
    },

    loading: () => `<div class="modal-loading">Carregando<span class="dots">...</span></div>`
};
