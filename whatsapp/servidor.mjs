// Serviço do WhatsApp do ManutençãoPro
// Mantém um WhatsApp conectado para cada loja (usuário do sistema) e envia as mensagens pedidas pelo PHP.
// O sistema pode estar em outro servidor: ele chama este serviço pelo túnel (ngrok), sempre com o token.

import http from "node:http";
import fs from "node:fs";
import path from "node:path";
import crypto from "node:crypto";
import { fileURLToPath } from "node:url";
import QRCode from "qrcode";
import pino from "pino";

const DIR = path.dirname(fileURLToPath(import.meta.url));
const SESSIONS_DIR = path.join(DIR, "sessao");
const TOKEN_FILE = path.join(DIR, "token.txt");
const PORT = Number(process.env.WA_PORT || 3333);
const MOCK = process.env.WA_MOCK === "1"; // modo de teste, sem WhatsApp de verdade
const QR_IDLE_MS = 2 * 60 * 1000;          // sem ninguém olhando o QR por 2 min: para de gerar

if (!fs.existsSync(TOKEN_FILE)) {
    fs.writeFileSync(TOKEN_FILE, crypto.randomBytes(24).toString("hex"));
}
const TOKEN = fs.readFileSync(TOKEN_FILE, "utf8").trim();
fs.mkdirSync(SESSIONS_DIR, { recursive: true });

const log = (...args) => console.log(new Date().toLocaleTimeString("pt-BR"), "-", ...args);

let baileys = null;
const sessions = new Map(); // id da loja -> sessão

// ---------- Uma conexão por loja ----------

class Session {
    constructor(id) {
        this.id = id;
        this.dir = path.join(SESSIONS_DIR, "loja-" + id);
        this.sock = null;
        this.queue = Promise.resolve();
        this.lastSeen = Date.now();
        this.retryTimer = null;
        this.state = { status: "parado", qr: null, number: null, name: null, error: null };
    }

    set(values) {
        Object.assign(this.state, values, { since: new Date().toISOString() });
    }

    hasLogin() {
        return fs.existsSync(path.join(this.dir, "creds.json"));
    }

    // force: reconexão automática (o status já está "conectando" nesse caso)
    async start(force = false) {
        if (!force && ["conectando", "qr", "conectado"].includes(this.state.status)) return;
        clearTimeout(this.retryTimer);
        this.set({ status: "conectando", qr: null, error: null });

        if (MOCK) {
            this.set({ status: "qr", qr: await QRCode.toDataURL("loja-" + this.id + "-" + Date.now()) });
            return;
        }

        if (!baileys) baileys = await import("baileys");
        const { default: makeWASocket, useMultiFileAuthState, fetchLatestBaileysVersion, DisconnectReason, Browsers } = baileys;
        const { state: auth, saveCreds } = await useMultiFileAuthState(this.dir);

        let version;
        try {
            ({ version } = await fetchLatestBaileysVersion());
        } catch {
            version = undefined;
        }

        this.set({ status: "conectando", qr: null, error: null });

        const sock = makeWASocket({
            auth,
            version,
            browser: Browsers.windows("ManutençãoPro"),
            logger: pino({ level: "silent" }),
            markOnlineOnConnect: false,
            syncFullHistory: false
        });
        this.sock = sock;

        sock.ev.on("creds.update", saveCreds);

        sock.ev.on("connection.update", async ({ connection, lastDisconnect, qr }) => {
            if (this.sock !== sock) return; // conexão antiga

            if (qr) {
                // Ninguém está olhando o QR: para, para não ficar gerando à toa
                if (Date.now() - this.lastSeen > QR_IDLE_MS) {
                    log(`Loja ${this.id}: QR code não foi lido. Aguardando abrir a tela de novo.`);
                    return this.stop("parado");
                }
                this.set({ status: "qr", qr: await QRCode.toDataURL(qr, { margin: 1, width: 280 }) });
            }

            if (connection === "open") {
                const id = sock.user?.id || "";
                this.set({ status: "conectado", qr: null, number: id.split(":")[0].split("@")[0], name: sock.user?.name || null, error: null });
                log(`Loja ${this.id}: conectada no WhatsApp ${this.state.number}`);
            }

            if (connection === "close") {
                const code = lastDisconnect?.error?.output?.statusCode;
                this.sock = null;

                if (code === DisconnectReason.loggedOut) {
                    log(`Loja ${this.id}: WhatsApp desconectado pelo celular.`);
                    fs.rmSync(this.dir, { recursive: true, force: true });
                    this.set({ status: "parado", qr: null, number: null, name: null });
                    return;
                }

                if (this.state.status === "parado") return;

                log(`Loja ${this.id}: conexão caiu (código ${code}). Reconectando...`);
                this.set({ status: "conectando", qr: null });
                // 515 = o WhatsApp pede para reiniciar logo depois de ler o QR code: reconecta na hora
                const delay = code === DisconnectReason.restartRequired ? 500 : 3000;
                this.retryTimer = setTimeout(() => this.start(true).catch((e) => this.fail(e)), delay);
            }
        });
    }

    stop(status) {
        clearTimeout(this.retryTimer);
        const sock = this.sock;
        this.sock = null;
        this.set({ status, qr: null });
        try { sock?.end(undefined); } catch { /* já fechada */ }
    }

    fail(error) {
        log(`Loja ${this.id}: erro -`, error?.message || error);
        this.set({ status: "desconectado", error: String(error?.message || error) });
        this.retryTimer = setTimeout(() => this.start(true).catch((e) => this.fail(e)), 15000);
    }

    async logout() {
        if (MOCK) {
            this.set({ status: "parado", number: null, name: null, qr: null });
            return;
        }

        const sock = this.sock;
        this.stop("parado");

        try { await sock?.logout(); } catch { /* sem conexão: só apaga o login */ }
        fs.rmSync(this.dir, { recursive: true, force: true });
        this.set({ number: null, name: null });
    }

    // Um envio por vez por loja, com intervalo, para não parecer robô
    send(phone, text) {
        const job = this.queue.then(async () => {
            const number = normalizePhone(phone);

            if (number.length < 12) throw new Error("Número de telefone inválido");

            if (MOCK) {
                if (this.state.status !== "conectado") throw new Error("WhatsApp da loja não está conectado");
                fs.appendFileSync(path.join(DIR, "mock-enviadas.log"), JSON.stringify({ loja: this.id, de: this.state.number, para: number, text }) + "\n");
                return { ok: true, number };
            }

            if (!this.sock || this.state.status !== "conectado") {
                throw new Error("WhatsApp da loja não está conectado");
            }

            const [result] = await this.sock.onWhatsApp(number);
            if (!result?.exists) throw new Error("Este número não tem WhatsApp");

            await this.sock.sendPresenceUpdate("composing", result.jid).catch(() => {});
            await new Promise((resolve) => setTimeout(resolve, 1200));
            const sent = await this.sock.sendMessage(result.jid, { text });

            return { ok: true, number, id: sent?.key?.id || null };
        });

        this.queue = job.catch(() => {}).then(() => new Promise((resolve) => setTimeout(resolve, 1500)));
        return job;
    }
}

function normalizePhone(phone) {
    let digits = String(phone || "").replace(/\D/g, "");
    if (digits.length === 10 || digits.length === 11) digits = "55" + digits; // número brasileiro sem o +55
    return digits;
}

function session(id) {
    if (!sessions.has(id)) sessions.set(id, new Session(id));
    return sessions.get(id);
}

// ---------- API para o PHP ----------

function reply(res, status, data) {
    res.writeHead(status, { "Content-Type": "application/json; charset=utf-8" });
    res.end(JSON.stringify(data));
}

function readBody(req) {
    return new Promise((resolve) => {
        let body = "";
        req.on("data", (chunk) => {
            body += chunk;
            if (body.length > 100000) req.destroy();
        });
        req.on("end", () => {
            try { resolve(body ? JSON.parse(body) : {}); } catch { resolve({}); }
        });
    });
}

const server = http.createServer(async (req, res) => {
    const given = String(req.headers["x-token"] || "");

    if (given.length !== TOKEN.length || !crypto.timingSafeEqual(Buffer.from(given), Buffer.from(TOKEN))) {
        return reply(res, 401, { ok: false, error: "Token inválido" });
    }

    const url = req.url.split("?")[0];

    if (req.method === "GET" && url === "/ping") {
        return reply(res, 200, { ok: true, sessions: sessions.size, mock: MOCK });
    }

    // /loja/<id>/status | /loja/<id>/send | /loja/<id>/logout
    const match = url.match(/^\/loja\/(\d{1,10})\/(status|send|logout)$/);

    if (!match) {
        return reply(res, 404, { ok: false, error: "Rota não encontrada" });
    }

    const current = session(match[1]);
    current.lastSeen = Date.now();

    try {
        if (req.method === "GET" && match[2] === "status") {
            // Abrir a tela de WhatsApp já inicia a conexão (gera o QR)
            if (current.state.status === "parado") {
                current.start().catch((e) => current.fail(e));
            }
            return reply(res, 200, { ok: true, ...current.state });
        }

        if (req.method === "POST" && match[2] === "send") {
            const body = await readBody(req);

            if (!body.phone || !body.text) {
                return reply(res, 400, { ok: false, error: "Informe o telefone e a mensagem" });
            }

            try {
                const result = await current.send(body.phone, String(body.text).slice(0, 4000));
                log(`Loja ${current.id}: mensagem enviada para ${result.number}`);
                return reply(res, 200, result);
            } catch (error) {
                log(`Loja ${current.id}: falha ao enviar -`, error.message);
                return reply(res, 200, { ok: false, error: error.message });
            }
        }

        if (req.method === "POST" && match[2] === "logout") {
            await current.logout();
            log(`Loja ${current.id}: desconectada pelo sistema.`);
            return reply(res, 200, { ok: true });
        }

        return reply(res, 405, { ok: false, error: "Método não permitido" });
    } catch (error) {
        return reply(res, 500, { ok: false, error: error.message });
    }
});

// Só para os testes automáticos: simula a leitura do QR
if (MOCK) {
    const original = server.listeners("request")[0];
    server.removeAllListeners("request");
    server.on("request", (req, res) => {
        const scan = req.url.match(/^\/mock\/scan\/(\d+)\/(\d+)$/);
        if (scan && req.headers["x-token"] === TOKEN) {
            session(scan[1]).set({ status: "conectado", qr: null, number: scan[2], name: "Loja " + scan[1] });
            return reply(res, 200, { ok: true });
        }
        original(req, res);
    });
}

server.on("error", (error) => {
    if (error.code === "EADDRINUSE") {
        log("A porta " + PORT + " já está em uso. O serviço do WhatsApp já está aberto em outra janela?");
        process.exit(1);
    }
    throw error;
});

server.listen(PORT, "127.0.0.1", () => {
    log("Serviço do WhatsApp rodando na porta " + PORT + (MOCK ? " (modo de teste)" : ""));
    log("Token (cole em Configurações > WhatsApp > Servidor): " + TOKEN);
    log("Deixe esta janela aberta enquanto o sistema estiver em uso.");

    // Reconecta as lojas que já tinham lido o QR antes
    for (const folder of fs.readdirSync(SESSIONS_DIR)) {
        const found = folder.match(/^loja-(\d+)$/);
        if (found) {
            const current = session(found[1]);
            if (current.hasLogin()) {
                log(`Loja ${found[1]}: reconectando...`);
                current.start().catch((e) => current.fail(e));
            }
        }
    }
});
