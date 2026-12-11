// Aviso de cookies (LGPD): o sistema usa só cookies necessários (login e segurança).
// Mostra uma vez; a ciência fica guardada por 12 meses neste navegador.
(() => {
    const KEY = "cookie_notice";
    const VERSION = "2026-12";

    const seen = () => {
        try {
            if (localStorage.getItem(KEY) === VERSION) return true;
        } catch (error) { /* navegador sem localStorage */ }
        return document.cookie.split("; ").some(item => item === `${KEY}=${VERSION}`);
    };

    const remember = () => {
        try { localStorage.setItem(KEY, VERSION); } catch (error) { /* ignora */ }
        const secure = location.protocol === "https:" ? "; Secure" : "";
        document.cookie = `${KEY}=${VERSION}; max-age=${60 * 60 * 24 * 365}; path=/; SameSite=Lax${secure}`;
    };

    const show = () => {
        if (seen() || document.getElementById("cookie-notice")) return;

        const box = document.createElement("div");
        box.id = "cookie-notice";
        box.setAttribute("role", "dialog");
        box.setAttribute("aria-live", "polite");
        box.setAttribute("aria-label", "Aviso de cookies");
        box.innerHTML = `
            <p>Usamos <strong>cookies necessários</strong> para manter você conectado com segurança e lembrar desta escolha. Não usamos cookies de propaganda.
            Saiba mais na <a href="/privacidade#cookies" target="_blank" rel="noopener">Política de Privacidade</a> e nos <a href="/termos" target="_blank" rel="noopener">Termos de Uso</a>.</p>
            <button type="button">Entendi</button>`;

        const style = document.createElement("style");
        style.textContent = `
            #cookie-notice{position:fixed;left:12px;right:12px;bottom:12px;z-index:9999;max-width:720px;margin:0 auto;display:flex;gap:14px;align-items:center;
                background:#111;color:#e5e5e5;border:1px solid #333;border-radius:14px;padding:14px 16px;box-shadow:0 10px 30px rgba(0,0,0,.45);font:13px/1.5 Montserrat,Arial,sans-serif}
            #cookie-notice p{margin:0;flex:1}
            #cookie-notice a{color:#93c5fd;text-decoration:underline}
            #cookie-notice button{flex:none;background:#fff;color:#111;border:0;border-radius:999px;padding:10px 20px;font-weight:700;cursor:pointer}
            @media (max-width:560px){#cookie-notice{flex-direction:column;align-items:stretch;text-align:left}#cookie-notice button{width:100%}}
            @media print{#cookie-notice{display:none}}`;

        box.querySelector("button").addEventListener("click", () => { remember(); box.remove(); });
        document.head.appendChild(style);
        document.body.appendChild(box);
    };

    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", show);
    else show();
})();
