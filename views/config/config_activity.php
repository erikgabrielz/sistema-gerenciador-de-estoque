<?php
    $settingsActive = "atividades";
    require("views/config/top.php");
    $e = function($v){ return htmlspecialchars((string) $v); };

    // Para onde cada tipo de registro leva
    $link = function($row){
        if(empty($row['entity_id'])) return "";
        if(strpos($row['action'], "os_") === 0 && $row['action'] !== "os_apagada") return "openOrderDetails(".(int) $row['entity_id'].")";
        return "";
    };
?>

<article class="settings-card">
    <h2>Registro de atividades</h2>
    <p class="form-hint">Quem fez o quê e quando: entradas no sistema, O.S, estoque, clientes apagados, configurações e equipe. Os registros não podem ser editados nem apagados pela tela.</p>

    <form class="activity-filters" method="GET" action="<?php echo BASE_URL; ?>/configuracoes/atividades">
        <div>
            <label class="label" for="act-person">Pessoa</label>
            <select class="input" name="pessoa" id="act-person">
                <option value="">Todas</option>
                <?php foreach($members as $m): ?>
                    <option value="<?php echo (int) $m['id']; ?>" <?php echo $filters['user'] == $m['id'] ? "selected" : ""; ?>><?php echo $e($m['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="label" for="act-action">Ação</label>
            <select class="input" name="acao" id="act-action">
                <option value="">Todas</option>
                <?php foreach(Audit::ACTIONS as $key => $label): ?>
                    <option value="<?php echo $key; ?>" <?php echo $filters['action'] == $key ? "selected" : ""; ?>><?php echo $e($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="label" for="act-start">De</label>
            <input class="input input-date" type="date" name="inicio" id="act-start" value="<?php echo $e($filters['start']); ?>" />
        </div>
        <div>
            <label class="label" for="act-end">Até</label>
            <input class="input input-date" type="date" name="fim" id="act-end" value="<?php echo $e($filters['end']); ?>" />
        </div>
        <div class="activity-submit">
            <button class="button button-primary" type="submit">Filtrar</button>
        </div>
    </form>
</article>

<article class="settings-card">
    <?php if(empty($activities)): ?>
        <p class="empty">Nenhuma atividade neste filtro.</p>
    <?php else: ?>
        <ul class="activity-list">
            <?php $lastDay = ""; ?>
            <?php foreach($activities as $row): ?>
                <?php $day = date("d/m/Y", strtotime($row['created'])); ?>
                <?php if($day !== $lastDay): $lastDay = $day; ?>
                    <li class="activity-day"><?php echo $day == date("d/m/Y") ? "Hoje" : ($day == date("d/m/Y", strtotime("-1 day")) ? "Ontem" : $day); ?></li>
                <?php endif; ?>
                <li class="activity-item activity-<?php echo $e(strtok($row['action'], "_")); ?>">
                    <time><?php echo date("H:i", strtotime($row['created'])); ?></time>
                    <div>
                        <strong><?php echo $e($row['user_name'] ?: "Usuário removido"); ?></strong>
                        <?php echo $e(Audit::ACTIONS[$row['action']] ?? $row['action']); ?>
                        <?php if(!empty($row['entity_id']) && strpos($row['action'], "os_") === 0): ?>
                            <?php if($link($row)): ?>
                                <button type="button" class="link-button" onclick="<?php echo $link($row); ?>">#<?php echo (int) $row['entity_id']; ?></button>
                            <?php else: ?>
                                #<?php echo (int) $row['entity_id']; ?>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if($row['details'] !== ""): ?><small><?php echo $e($row['details']); ?></small><?php endif; ?>
                    </div>
                    <span class="activity-ip" title="IP"><?php echo $e($row['ip']); ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if(count($activities) >= 300): ?>
            <p class="details-muted">Mostrando as 300 mais recentes. Use os filtros para ver mais antigas.</p>
        <?php endif; ?>
    <?php endif; ?>
</article>

<?php require("views/config/bottom.php"); ?>
