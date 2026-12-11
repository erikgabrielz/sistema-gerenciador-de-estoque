<?php
    $settingsActive = "equipe";
    require("views/config/top.php");
    $e = function($v){ return htmlspecialchars((string) $v); };
    $staff = array_values(array_filter($members, function($m){ return !empty($m['store_id']); }));
?>

<?php if(!empty($access)): ?>
    <article class="settings-card team-access">
        <h2><?php echo $access['new'] ? "Acesso de ".$e($access['name']) : "Nova senha de ".$e($access['name']); ?></h2>
        <p class="form-hint">Passe estes dados para <?php echo $e($access['name']); ?>. <?php echo $access['password'] !== "" ? "<strong>A senha não aparece de novo</strong> depois que você sair desta página." : ""; ?></p>
        <div class="team-access-box">
            <div><span>Endereço</span><strong><?php echo $e(BASE_URL); ?>/login</strong></div>
            <div><span>Usuário</span><strong><?php echo $e($access['user']); ?></strong></div>
            <div><span>Senha</span><strong><?php echo $access['password'] !== "" ? $e($access['password']) : "a que você definiu"; ?></strong></div>
        </div>
        <div class="settings-actions">
            <button type="button" class="button button-secondary" id="team-copy" data-text="<?php echo $e("Acesso ao ".APP_NAME."\nEndereço: ".BASE_URL."/login\nUsuário: ".$access['user'].($access['password'] !== "" ? "\nSenha provisória: ".$access['password'] : "")."\nTroque a senha em Configurações > Minha conta."); ?>">Copiar para enviar</button>
        </div>
    </article>
<?php endif; ?>

<article class="settings-card">
    <h2>Equipe da loja</h2>
    <p class="form-hint">Cada pessoa entra com o próprio usuário e senha. Tudo o que é feito fica no <a href="<?php echo BASE_URL; ?>/configuracoes/atividades" style="color: #93c5fd;">registro de atividades</a>.</p>

    <div class="team-list">
        <?php foreach($members as $m): ?>
            <?php $isOwner = empty($m['store_id']); $role = $isOwner ? "dono" : $m['role']; ?>
            <div class="team-row <?php echo (int) $m['status'] !== 1 ? "team-off" : ""; ?>">
                <div class="avatar"><?php echo $e(strtoupper(mb_substr(trim($m['name']), 0, 1))); ?></div>
                <div class="team-info">
                    <strong><?php echo $e($m['name']); ?> <?php if((int) $m['id'] === Access::userId()): ?><span class="tag">você</span><?php endif; ?></strong>
                    <small><?php echo $e($m['user']); ?> &middot; <?php echo $e($m['email']); ?></small>
                    <small><?php echo $m['last_login'] ? "Último acesso ".date("d/m/Y H:i", strtotime($m['last_login'])) : "Ainda não entrou"; ?></small>
                </div>

                <?php if($isOwner): ?>
                    <span class="tag tag-ok">Dono</span>
                <?php else: ?>
                    <form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/equipeSalvar/<?php echo (int) $m['id']; ?>" class="team-actions">
                        <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>" />
                        <select class="input" name="role" aria-label="Perfil de <?php echo $e($m['name']); ?>" onchange="this.form.submit()">
                            <option value="gerente" <?php echo $role == "gerente" ? "selected" : ""; ?>>Gerente</option>
                            <option value="tecnico" <?php echo $role == "tecnico" ? "selected" : ""; ?>>Técnico</option>
                        </select>
                        <?php if((int) $m['status'] === 1): ?>
                            <button class="button button-secondary" type="submit" name="status" value="0" title="Bloqueia o acesso na hora (os dados e o histórico continuam)">Desativar</button>
                        <?php else: ?>
                            <span class="tag tag-warn">Desativado</span>
                            <button class="button button-secondary" type="submit" name="status" value="1">Reativar</button>
                        <?php endif; ?>
                        <?php if(count($branches) > 1): ?>
                            <button class="button button-secondary" type="button" onclick="document.getElementById('branches-<?php echo (int) $m['id']; ?>').hidden = !document.getElementById('branches-<?php echo (int) $m['id']; ?>').hidden">Filiais (<?php echo empty($memberBranches[(int) $m['id']]) ? "todas" : count($memberBranches[(int) $m['id']]); ?>)</button>
                        <?php endif; ?>
                        <button class="button button-secondary" type="submit" formaction="<?php echo BASE_URL; ?>/configuracoes/equipeSenha/<?php echo (int) $m['id']; ?>" onclick="return confirm('Gerar uma senha nova para <?php echo $e(addslashes($m['name'])); ?>? A senha atual deixa de funcionar.')">Nova senha</button>
                    </form>
                    <?php if(count($branches) > 1): ?>
                        <?php $mine = $memberBranches[(int) $m['id']]; ?>
                        <form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/equipeFiliais/<?php echo (int) $m['id']; ?>" class="member-branches" id="branches-<?php echo (int) $m['id']; ?>" hidden>
                            <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>" />
                            <span>Trabalha em:</span>
                            <?php foreach($branches as $b): ?>
                                <label><input type="checkbox" name="branches[]" value="<?php echo (int) $b['id']; ?>" <?php echo empty($mine) || in_array((int) $b['id'], $mine) ? "checked" : ""; ?> /> <?php echo $e($b['name']); ?></label>
                            <?php endforeach; ?>
                            <button class="button button-primary" type="submit">Salvar</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</article>

<article class="settings-card">
    <h2>Adicionar pessoa</h2>
    <form method="POST" action="<?php echo BASE_URL; ?>/configuracoes/equipeAdicionar" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?php echo $e($csrfToken); ?>" />
        <div class="form-grid">
            <div>
                <label class="label" for="team-name">Nome</label>
                <input class="input" type="text" name="name" id="team-name" maxlength="50" required />
            </div>
            <div>
                <label class="label" for="team-email">E-mail</label>
                <input class="input" type="email" name="email" id="team-email" maxlength="100" required />
            </div>
            <div>
                <label class="label" for="team-user">Usuário de acesso</label>
                <input class="input" type="text" name="user" id="team-user" maxlength="30" pattern="[a-zA-Z0-9._\-]{3,30}" placeholder="ex.: joao.tecnico" required />
            </div>
            <div>
                <label class="label" for="team-password">Senha (opcional)</label>
                <input class="input" type="text" name="password" id="team-password" maxlength="72" placeholder="Em branco = o sistema gera uma" autocomplete="new-password" />
            </div>
        </div>

        <label class="label">Perfil</label>
        <div class="role-options">
            <?php foreach(["tecnico", "gerente"] as $key): ?>
                <label class="role-option">
                    <input type="radio" name="role" value="<?php echo $key; ?>" <?php echo $key == "tecnico" ? "checked" : ""; ?> />
                    <span><strong><?php echo Access::ROLES[$key]; ?></strong><small><?php echo Access::ROLE_HINTS[$key]; ?></small></span>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="settings-actions">
            <input class="button button-primary" type="submit" value="Adicionar à equipe" />
        </div>
    </form>
</article>

<article class="settings-card">
    <h2>O que cada perfil pode fazer</h2>
    <div class="report-table">
        <table class="role-table">
            <thead><tr><th></th><th>Dono</th><th>Gerente</th><th>Técnico</th></tr></thead>
            <tbody>
                <?php foreach([
                    ["Ordens de serviço: abrir, editar, mudar status, garantia", [1, 1, 1]],
                    ["Clientes: cadastrar e editar", [1, 1, 1]],
                    ["Estoque: consultar e vender", [1, 1, 1]],
                    ["Estoque: adicionar, editar e excluir itens", [1, 1, 0]],
                    ["Excluir O.S e clientes", [1, 1, 0]],
                    ["Financeiro, lucro e relatórios", [1, 1, 0]],
                    ["Cadastros: renomear, ocultar e apagar", [1, 1, 0]],
                    ["Configurações da loja, O.S, mensagens e impressão", [1, 1, 0]],
                    ["Registro de atividades", [1, 1, 0]],
                    ["WhatsApp e e-mail (integrações)", [1, 0, 0]],
                    ["Equipe e exportação de dados", [1, 0, 0]]
                ] as $row): ?>
                    <tr>
                        <td><?php echo $row[0]; ?></td>
                        <?php foreach($row[1] as $yes): ?><td class="<?php echo $yes ? "positive" : "details-muted"; ?>"><?php echo $yes ? "✓" : "—"; ?></td><?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</article>

<script>
    (() => {
        const copy = document.getElementById("team-copy");
        if (!copy) return;
        copy.addEventListener("click", () => {
            navigator.clipboard.writeText(copy.dataset.text).then(() => showToast("Copiado! Cole no WhatsApp ou onde preferir.", "success"));
        });
    })();
</script>

<?php require("views/config/bottom.php"); ?>
