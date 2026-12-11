<?php require("views/admin/top.php"); ?>
    <div class="finance-grid">
        <article class="panel finance-orders">
            <div class="panel-header">
                <h2>Avisos de módulos</h2>
                <span class="details-muted">ativações, desativações, testes e cortesias de todas as empresas</span>
            </div>
            <?php if(empty($notices)): ?>
                <p class="empty">Nenhum aviso ainda.</p>
            <?php else: ?>
                <ul class="cash-list cash-statement">
                    <?php foreach($notices as $n): ?>
                        <li class="<?php echo $n['read_at'] ? "" : "notice-new"; ?>">
                            <div class="cash-desc">
                                <strong><a class="link-button" href="/admin/loja/<?php echo (int) $n['store_id']; ?>"><?php echo $e($n['store_name'] ?: "Loja #".$n['store_id']); ?></a> · <?php echo $e(preg_replace("/^.*?\\): /", "", preg_replace("/ · por .*$/", "", $n['message']))); ?></strong>
                                <small><?php echo date("d/m/Y H:i", strtotime($n['created'])); ?> · por <?php echo $e($n['actor_name']); ?> · <?php echo $n['sent_email'] ? "e-mail enviado" : "sem e-mail"; ?> · <?php echo $n['sent_whatsapp'] ? "WhatsApp enviado" : "sem WhatsApp"; ?></small>
                            </div>
                            <div><?php if(!$n['read_at']): ?><span class="tag tag-warranty-ok">novo</span><?php endif; ?></div><div></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <p class="details-muted">Para receber também por e-mail e WhatsApp, preencha "E-mail de contato" e "Seu WhatsApp" em Configurações (o WhatsApp sai pelo número conectado na sua própria loja).</p>
        </article>
    </div>
</section>
<?php require_once("views/footer.php"); ?>
