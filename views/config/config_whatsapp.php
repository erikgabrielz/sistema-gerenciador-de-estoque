<?php
    $settingsActive = "whatsapp";
    require("views/config/top.php");
    $e = function($v){ return htmlspecialchars((string) $v, ENT_QUOTES, "UTF-8"); };
?>

<article class="settings-card">
    <div class="settings-card-header">
        <div>
            <h2>Conexão</h2>
            <p class="form-hint">As mensagens saem do WhatsApp desta loja, lido pelo QR code abaixo. Cada loja do sistema conecta o próprio número.</p>
        </div>
        <span class="tag" id="wa-badge">Verificando...</span>
    </div>

    <div class="wa-connect" id="wa-box">
        <div class="wa-qr" id="wa-qr"><div class="wa-qr-empty">Carregando...</div></div>
        <div class="wa-info" id="wa-info"></div>
    </div>
</article>

<?php if($isAdmin): ?>
<details class="settings-card wa-server" <?php echo !$server['hasToken'] ? "open" : ""; ?>>
    <summary>
        <span>
            <h2>Servidor do WhatsApp</h2>
            <span class="form-hint">Onde roda o serviço que conecta os WhatsApps. Vale para todas as lojas do sistema (só o administrador vê).</span>
        </span>
        <span class="tag <?php echo $server['hasToken'] ? "tag-ok" : "tag-warn"; ?>"><?php echo $server['hasToken'] ? "Configurado" : "Configurar"; ?></span>
    </summary>

    <ol class="wa-steps">
        <li>No computador que vai ficar ligado, instale o <strong>Node.js</strong> (LTS) e abra <strong>whatsapp\iniciar-whatsapp.bat</strong>. A janela mostra o <strong>token</strong>.</li>
        <li>Se o sistema estiver numa hospedagem (ex.: ProFreeHost), crie uma conta grátis no <a class="details-link" href="https://ngrok.com" target="_blank" rel="noopener">ngrok</a> e abra <strong>whatsapp\iniciar-tunel.bat</strong>. Ele mostra o endereço fixo (https://...ngrok-free.dev).</li>
        <li>Cole o endereço e o token abaixo. Se o sistema roda no mesmo computador do serviço, deixe os dois vazios.</li>
    </ol>

    <form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/servidorWhatsapp">
        <div class="form-grid">
            <div>
                <label class="label" for="wa_server_url">Endereço do serviço</label>
                <input class="input" type="url" name="wa_server_url" id="wa_server_url" maxlength="150" placeholder="https://seu-nome.ngrok-free.dev" value="<?php echo $e($server['url']); ?>" />
            </div>
            <div>
                <label class="label" for="wa_server_token">Token <?php echo $server['hasToken'] ? "<small>(deixe vazio para manter)</small>" : ""; ?></label>
                <input class="input" type="password" name="wa_server_token" id="wa_server_token" maxlength="100" autocomplete="off" placeholder="<?php echo $server['hasToken'] ? "••••••••  (salvo)" : "Copie da janela do serviço"; ?>" />
            </div>
        </div>
        <div class="settings-actions">
            <input class="button button-primary" type="submit" value="Salvar e testar" />
        </div>
    </form>
</details>
<?php endif; ?>

<form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/salvarWhatsapp">
    <article class="settings-card">
        <h2>Envio automático</h2>
        <p class="form-hint">Quando a O.S muda de status, o cliente recebe sozinho a mensagem daquele status. Os textos ficam em <a class="details-link" href="/configuracoes/mensagens">Mensagens do WhatsApp</a>.</p>

        <label class="switch-row">
            <span>
                <strong>Enviar mensagens automaticamente</strong>
                <small>Desligado, nada é enviado sozinho; o botão verde da O.S continua funcionando.</small>
            </span>
            <input type="checkbox" class="switch" name="wa_enabled" value="1" <?php echo $store['wa_enabled'] === "1" ? "checked" : ""; ?> />
        </label>

        <div class="wa-status-list">
            <?php foreach(ORDER_STATUS as $status => $label): ?>
                <label class="switch-row">
                    <span>
                        <strong><?php echo $e($label); ?></strong>
                        <small><?php echo $e(mb_strimwidth($store["msg_".$status], 0, 110, "...")); ?></small>
                    </span>
                    <input type="checkbox" class="switch" name="wa_auto_<?php echo $status; ?>" value="1" <?php echo $store["wa_auto_".$status] === "1" ? "checked" : ""; ?> />
                </label>
            <?php endforeach; ?>
            <label class="switch-row">
                <span>
                    <strong>Via da O.S para assinar</strong>
                    <small>Enviada ao criar a O.S: o cliente confere os dados, assina com o dedo e salva em PDF.</small>
                </span>
                <input type="checkbox" class="switch" name="wa_auto_via" value="1" <?php echo $store["wa_auto_via"] === "1" ? "checked" : ""; ?> />
            </label>
            <label class="switch-row">
                <span>
                    <strong>Alteração na O.S</strong>
                    <small>Quando muda a previsão de entrega, o valor ou o serviço. <?php echo $e(mb_strimwidth(str_replace("\n", " ", $store["msg_alteracao"]), 0, 90, "...")); ?></small>
                </span>
                <input type="checkbox" class="switch" name="wa_auto_alteracao" value="1" <?php echo $store["wa_auto_alteracao"] === "1" ? "checked" : ""; ?> />
            </label>
        </div>
    </article>

    <div class="settings-actions sticky-actions">
        <input class="button button-primary" type="submit" value="Salvar" />
    </div>
</form>

<article class="settings-card">
    <h2>Enviar mensagem de teste</h2>
    <p class="form-hint">Manda uma mensagem curta para conferir se está tudo funcionando.</p>

    <form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/testarWhatsapp" class="inline-field wa-test">
        <input class="input" type="tel" name="phone" id="wa-test-phone" placeholder="(46) 99999-0000" maxlength="20" required />
        <input class="button button-secondary" type="submit" value="Enviar teste" />
    </form>
</article>

<article class="settings-card">
    <h2>Últimas mensagens</h2>

    <?php if(empty($log)): ?>
        <p class="form-hint">Nenhuma mensagem enviada pelo sistema ainda.</p>
    <?php else: ?>
        <div class="wa-log">
            <?php foreach($log as $row): ?>
                <div class="wa-log-item">
                    <span class="wa-dot <?php echo $row['ok'] ? "ok" : "fail"; ?>"></span>
                    <div>
                        <strong>
                            <?php echo $row['order_id'] ? "O.S #".(int) $row['order_id']." &middot; ".$e($row['client_name']) : "Teste"; ?>
                            <?php if($row['status'] !== "" && isset(ORDER_STATUS[$row['status']])): ?><span class="tag"><?php echo $e(ORDER_STATUS[$row['status']]); ?></span><?php elseif($row['status'] == "alteracao"): ?><span class="tag">Alteração</span><?php elseif($row['status'] == "via"): ?><span class="tag">Via da O.S</span><?php elseif($row['status'] == "parceria"): ?><span class="tag">Loja parceira</span><?php endif; ?>
                        </strong>
                        <small><?php echo date("d/m/Y H:i", strtotime($row['created'])); ?> &middot; <?php echo $e($row['phone']); ?><?php echo $row['ok'] ? "" : " &middot; <span class=\"text-error\">".$e($row['error'])."</span>"; ?></small>
                        <p><?php echo nl2br($e(mb_strimwidth($row['message'], 0, 220, "..."))); ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</article>

<script>
    // Situação da conexão, atualizada a cada 3 segundos (mostra o QR quando precisa ler)
    // Espera a página carregar: BASE_URL e modalUtils vêm do rodapé
    const IS_ADMIN = <?php echo $isAdmin ? "true" : "false"; ?>;

    document.addEventListener("DOMContentLoaded", () => {
        const badge = document.getElementById("wa-badge");
        const qr = document.getElementById("wa-qr");
        const info = document.getElementById("wa-info");
        let last = "";

        const labels = {
            conectado: ["Conectado", "tag-ok"],
            qr: ["Aguardando leitura", "tag-warn"],
            conectando: ["Conectando...", "tag-warn"],
            iniciando: ["Iniciando...", "tag-warn"],
            parado: ["Iniciando...", "tag-warn"],
            desconectado: ["Desconectado", "tag-danger"],
            offline: ["Serviço fechado", "tag-danger"],
            erro: ["Erro", "tag-danger"]
        };

        const render = (data) => {
            // O envio automático acabou de ser ligado sozinho na primeira conexão
            if (data.auto_enabled) {
                const toggle = document.querySelector('input[name="wa_enabled"]');
                if (toggle) toggle.checked = true;
                showToast("WhatsApp conectado! O envio automático de mensagens foi ligado.", "success");
            }

            // Resposta sem situação (ex.: módulo inativo, sessão expirada, erro do serviço): mostra o motivo
            const status = data.offline ? "offline" : (data.status || "erro");
            const key = status + "|" + (data.qr || "") + "|" + (data.number || "");
            if (key === last) return;
            last = key;

            const [label, cls] = labels[status] || [status, ""];
            badge.textContent = label;
            badge.className = "tag " + cls;

            if (status === "offline") {
                qr.innerHTML = `<div class="wa-qr-empty">Serviço<br>fora do ar</div>`;
                info.innerHTML = `
                    <h3>O serviço do WhatsApp não respondeu</h3>
                    <p>${modalUtils.escape(data.error || "")}</p>
                    <p class="form-hint">${IS_ADMIN ? "Veja os passos em \"Servidor do WhatsApp\" acima." : "Avise o administrador do sistema."}</p>`;
            } else if (status === "qr" && data.qr) {
                qr.innerHTML = `<img src="${data.qr}" alt="QR code do WhatsApp" />`;
                info.innerHTML = `
                    <h3>Leia o QR code com o WhatsApp da loja</h3>
                    <ol>
                        <li>No celular, abra o <strong>WhatsApp</strong>.</li>
                        <li>Toque em <strong>Mais opções (⋮)</strong> ou <strong>Configurações</strong> → <strong>Dispositivos conectados</strong>.</li>
                        <li>Toque em <strong>Conectar dispositivo</strong> e aponte para este QR code.</li>
                    </ol>`;
            } else if (status === "conectado" && !document.querySelector('input[name="wa_enabled"]').checked) {
                qr.innerHTML = `<div class="wa-qr-empty wa-qr-ok"><svg viewBox="0 0 24 24" width="48" height="48" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg></div>`;
                info.innerHTML = `
                    <h3>WhatsApp conectado</h3>
                    <p>Número: <strong>+${modalUtils.escape(data.number || "")}</strong></p>
                    <p class="warranty-alert">O <strong>envio automático está desligado</strong>: nenhuma mensagem sai sozinha quando a O.S muda.</p>
                    <button type="button" class="button button-primary" onclick="document.querySelector('input[name=wa_enabled]').checked = true; document.querySelector('input[name=wa_enabled]').form.submit();">Ligar envio automático</button>`;
            } else if (status === "conectado") {
                qr.innerHTML = `<div class="wa-qr-empty wa-qr-ok"><svg viewBox="0 0 24 24" width="48" height="48" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg></div>`;
                info.innerHTML = `
                    <h3>WhatsApp conectado</h3>
                    <p>Número: <strong>+${modalUtils.escape(data.number || "")}</strong>${data.name ? " (" + modalUtils.escape(data.name) + ")" : ""}</p>
                    <p class="form-hint">Mantenha a janela do serviço aberta. Se o computador desligar, as mensagens não saem até abrir de novo.</p>
                    <button type="button" class="button button-danger" onclick="confirmAndGo({ title: 'Desconectar WhatsApp', message: 'Desconectar o WhatsApp da loja do sistema? Para voltar, é só ler o QR code de novo.', confirmText: 'Desconectar', danger: true }, '${BASE_URL}/configuracoes/desconectarWhatsapp')">Desconectar</button>`;
            } else if (status === "erro") {
                qr.innerHTML = `<div class="wa-qr-empty">Não foi possível<br>gerar o QR code</div>`;
                info.innerHTML = `<h3>Não foi possível falar com o WhatsApp</h3><p>${modalUtils.escape(data.error || data.message || "Recarregue a página e tente de novo.")}</p>`;
            } else if (status === "qr") {
                qr.innerHTML = `<div class="wa-qr-empty">Gerando o<br>QR code...</div>`;
                info.innerHTML = `<h3>${label}</h3><p class="form-hint">Isso leva alguns segundos.</p>`;
            } else {
                qr.innerHTML = `<div class="wa-qr-empty">Aguarde...</div>`;
                info.innerHTML = `<h3>${label}</h3><p class="form-hint">${modalUtils.escape(data.error || "Isso leva alguns segundos.")}</p>`;
            }
        };

        const check = () => {
            fetch(`${BASE_URL}/configuracoes/whatsappStatus`, { headers: { "X-Requested-With": "XMLHttpRequest", "Accept": "application/json" }, cache: "no-store" })
                .then(response => response.json().catch(() => ({ offline: true, error: response.redirected || response.status === 401 ? "Sua sessão expirou. Entre de novo no sistema." : "O sistema devolveu uma resposta inválida (" + response.status + ")." })))
                .then(render)
                .catch(() => render({ offline: true }))
                .finally(() => setTimeout(check, 3000));
        };

        check();
    });
</script>

<?php require("views/config/bottom.php"); ?>
