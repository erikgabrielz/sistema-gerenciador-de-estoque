// Sininho de avisos da administração: lista no dropdown, ações rápidas e contador
(function () {
    const root = document.getElementById("admin-bell");
    if (!root) return;

    const button = document.getElementById("bell-button");
    const panel = document.getElementById("bell-panel");
    const list = document.getElementById("bell-list");
    const count = document.getElementById("bell-count");
    const foot = document.getElementById("bell-foot");
    const clearButton = document.getElementById("bell-clear");
    const esc = (v) => String(v ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
    let csrf = "";

    const setCount = (n) => {
        count.hidden = !n;
        count.textContent = n > 99 ? "99+" : n;
    };

    const load = async () => {
        const response = await fetch("/admin/avisosDados", { cache: "no-store", headers: { "X-Requested-With": "XMLHttpRequest" } });
        const data = await response.json();
        if (!data.ok) throw new Error("sem acesso");
        csrf = data.csrf;
        setCount(data.unread);
        return data;
    };

    const render = (items) => {
        foot.hidden = !items.length;
        if (!items.length) {
            list.innerHTML = `<p class="bell-empty">Nenhum aviso por enquanto.</p>`;
            return;
        }
        list.innerHTML = items.map((n) => {
            const head = `<span class="bell-store">${esc(n.store)}</span>
                <span class="bell-text">${esc(n.text)}</span>
                <span class="bell-meta">${esc(n.when)} · ${esc(n.actor)}</span>`;
            if (!n.actions.length) {
                return `<a class="bell-item ${n.unread ? "unread" : ""}" href="${esc(n.link)}">${head}</a>`;
            }
            const forms = n.actions.map((a) => `
                <form method="POST" action="${esc(a.url)}" data-confirm="${esc(a.confirm || "")}">
                    <input type="hidden" name="csrf_token" value="${esc(csrf)}" />
                    ${Object.entries(a.fields || {}).map(([k, v]) => `<input type="hidden" name="${esc(k)}" value="${esc(v)}" />`).join("")}
                    <button type="submit" class="${a.primary ? "primary" : ""}">${esc(a.label)}</button>
                </form>`).join("");
            return `<div class="bell-item ${n.unread ? "unread" : ""}">${head}
                <div class="bell-actions">${forms}<a class="bell-open" href="${esc(n.link)}">Abrir loja</a></div></div>`;
        }).join("");
    };

    const markRead = () => {
        const body = new URLSearchParams({ csrf_token: csrf });
        fetch("/admin/avisosLidos", { method: "POST", body, headers: { "X-Requested-With": "XMLHttpRequest" } })
            .then(() => setCount(0)).catch(() => {});
    };

    const open = async () => {
        panel.hidden = false;
        button.setAttribute("aria-expanded", "true");
        try {
            const data = await load();
            render(data.items);
            if (data.unread) markRead();
        } catch {
            list.innerHTML = `<p class="bell-empty">Não foi possível carregar os avisos.</p>`;
        }
    };

    const close = () => {
        panel.hidden = true;
        button.setAttribute("aria-expanded", "false");
    };

    button.addEventListener("click", (event) => {
        event.stopPropagation();
        panel.hidden ? open() : close();
    });
    document.addEventListener("click", (event) => {
        if (!panel.hidden && !root.contains(event.target)) close();
    });
    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape") close();
    });
    list.addEventListener("submit", (event) => {
        const message = event.target.dataset.confirm;
        if (message && !confirm(message)) event.preventDefault();
    });

    // Apaga todos os avisos (pedidos em aberto continuam na página de cada loja)
    clearButton.addEventListener("click", async (event) => {
        event.stopPropagation();
        if (!confirm("Apagar todos os avisos? Isso não pode ser desfeito. Pedidos em aberto continuam na página de cada loja.")) return;
        clearButton.disabled = true;
        try {
            const response = await fetch("/admin/avisosApagar", { method: "POST", body: new URLSearchParams({ csrf_token: csrf }), headers: { "X-Requested-With": "XMLHttpRequest" } });
            const data = await response.json();
            if (!data.ok) throw new Error();
            render([]);
            setCount(0);
        } catch {
            alert("Não foi possível apagar os avisos. Atualize a página e tente de novo.");
        } finally {
            clearButton.disabled = false;
        }
    });

    // Atualiza o número de avisos a cada minuto (sem abrir a lista)
    setInterval(() => { if (panel.hidden && !document.hidden) load().catch(() => {}); }, 60000);
})();
