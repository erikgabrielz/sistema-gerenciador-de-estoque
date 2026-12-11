<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title><?php echo htmlspecialchars($store['store_name']); ?> - Acompanhar serviço</title>
    <link rel="shortcut icon" href="<?php echo $logo; ?>" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/variables.css"); ?>">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/tracking.css"); ?>">
</head>
<body>
    <?php
        $e = function($v){ return htmlspecialchars((string) $v); };
        $date = function($v){ return $v ? date("d/m/Y \à\s H:i", strtotime($v)) : ""; };
        $whatsapp = preg_replace("/\D/", "", $store['store_whatsapp']);
        if(strlen($whatsapp) == 10 || strlen($whatsapp) == 11) $whatsapp = "55".$whatsapp;
    ?>

    <main class="tracking">
        <header class="tracking-brand">
            <img src="<?php echo $logo; ?>" alt="" />
            <span><?php echo $e($store['store_name']); ?></span>
        </header>

        <?php if(!empty($message)): ?>
            <div class="tracking-notice"><?php echo $e($message); ?></div>
        <?php endif; ?>

        <?php if(empty($order)): ?>

            <section class="tracking-card">
                <h1>Acompanhe seu serviço</h1>

                <?php if(!empty($code)): ?>
                    <p class="tracking-error">Não encontramos nenhum serviço com o código <strong><?php echo $e($code); ?></strong>. Confira o código impresso na sua ordem de serviço.</p>
                <?php else: ?>
                    <p class="tracking-muted">Digite o código que está na sua ordem de serviço.</p>
                <?php endif; ?>

                <form class="tracking-search" method="GET" action="/acompanhar">
                    <input class="input" type="text" name="codigo" maxlength="12" placeholder="Ex.: A7K9X2PQ" autocomplete="off" required />
                    <input class="button" type="submit" value="Buscar" />
                </form>
            </section>

        <?php else: ?>
            <?php
                $status = $order['status'];

                // Quando cada etapa aconteceu (último registro de cada uma)
                $when = [];
                foreach($history as $item){
                    $when[$item['status']] = $item['created_at'];
                }
                if(!isset($when['aberta']) && !isset($when['aguardando_aprovacao'])) $when['aberta'] = $order['created_at'];
                if(in_array($status, ["concluida", "entregue"]) && !isset($when['concluida'])) $when['concluida'] = $order['finished_at'];

                $receivedAt = isset($when['aguardando_aprovacao']) ? $when['aguardando_aprovacao'] : (isset($when['aberta']) ? $when['aberta'] : $order['created_at']);

                $steps = [
                    "aberta" => ["Recebido na loja", "Seu aparelho chegou e está na fila de atendimento.", $receivedAt],
                    "em_andamento" => ["Em manutenção", "O técnico está trabalhando no seu aparelho.", isset($when['em_andamento']) ? $when['em_andamento'] : null],
                    "concluida" => ["Pronto para retirada", "Serviço finalizado. Pode vir buscar!", isset($when['concluida']) ? $when['concluida'] : null],
                    "entregue" => ["Entregue", "Aparelho retirado. Obrigado pela confiança!", isset($when['entregue']) ? $when['entregue'] : null]
                ];
                $positions = ["aguardando_aprovacao" => 0, "aberta" => 0, "em_andamento" => 1, "concluida" => 2, "entregue" => 3];
                $current = isset($positions[$status]) ? $positions[$status] : 0;
                $firstName = explode(" ", trim($order['name']))[0];
                $isLate = in_array($status, ["aguardando_aprovacao", "aberta", "em_andamento"]) && !empty($order['deadline']) && $order['deadline'] < date("Y-m-d");
            ?>

            <section class="tracking-card">
                <p class="tracking-muted">Olá, <?php echo $e($firstName); ?>!</p>
                <h1><?php echo $e($order['model']); ?></h1>
                <p class="tracking-muted">Ordem de serviço #<?php echo $e($order['id']); ?> &middot; código <?php echo $e($order['tracking_code']); ?></p>

                <div class="tracking-status status-<?php echo $e($status); ?>">
                    <?php echo ORDER_STATUS_PUBLIC[$status]; ?>
                </div>

                <?php if($status == "aguardando_aprovacao"): ?>

                    <div class="budget-box">
                        <p class="tracking-muted">Orçamento do serviço</p>
                        <p class="budget-service"><?php echo nl2br($e($order['service'])); ?></p>
                        <?php if(!empty($order['parts_list'])): ?>
                            <p class="tracking-muted">Peças: <?php echo $e($order['parts_list']); ?></p>
                        <?php endif; ?>
                        <p class="budget-price">R$ <?php echo number_format($order['price'], 2, ",", "."); ?></p>

                        <form method="POST" action="/acompanhar/responder/<?php echo $e($order['tracking_code']); ?>" class="budget-actions">
                            <a class="button budget-approve" href="/acompanhar/os/<?php echo $e($order['tracking_code']); ?>?aprovar=1#assinar">Aprovar orçamento</a>
                            <button class="button budget-refuse" type="submit" name="decision" value="recusar" onclick="return confirm('Recusar o orçamento? A loja vai combinar com você a retirada do aparelho.')">Recusar</button>
                        </form>
                        <p class="tracking-footer">Ao aprovar, você confere a O.S e assina pelo celular, autorizando a loja a realizar o serviço pelo valor acima.</p>
                    </div>

                <?php elseif($status == "cancelada"): ?>
                    <p class="tracking-muted center">
                        <?php echo $order['approval'] == "recusado" ? "Você recusou o orçamento" : "Este serviço foi cancelado"; ?><?php echo isset($when['cancelada']) ? " em ".$date($when['cancelada']) : ($order['approval_at'] ? " em ".$date($order['approval_at']) : ""); ?>.
                        Fale com a loja para combinar a retirada do aparelho.
                    </p>
                <?php else: ?>

                    <?php if(!empty($order['deadline']) && !in_array($status, ["concluida", "entregue"])): ?>
                        <p class="tracking-deadline <?php echo $isLate ? "late" : ""; ?>">
                            Previsão de entrega: <strong><?php echo date("d/m/Y", strtotime($order['deadline'])); ?></strong>
                            <?php echo $isLate ? "<br><small>Estamos um pouco atrasados, desculpe! Já já fica pronto.</small>" : ""; ?>
                        </p>
                    <?php endif; ?>

                    <?php if($order['approval'] == "aprovado"): ?>
                        <p class="tracking-approved">✓ Orçamento aprovado<?php echo $order['approval_at'] ? " em ".$date($order['approval_at']) : ""; ?></p>
                    <?php endif; ?>

                    <ol class="timeline">
                        <?php $index = 0; foreach($steps as $key => $step): ?>
                            <?php
                                $state = $index < $current ? "done" : ($index == $current ? "current" : "todo");
                                if($status == "entregue" && $key == "entregue") $state = "done";
                                $index++;
                            ?>
                            <li class="<?php echo $state; ?>">
                                <span class="timeline-dot"></span>
                                <div>
                                    <strong><?php echo $step[0]; ?></strong>
                                    <p><?php echo $step[1]; ?></p>
                                    <?php if($state != "todo" && !empty($step[2])): ?>
                                        <small><?php echo $date($step[2]); ?></small>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </section>

            <section class="tracking-card tracking-copy">
                <div>
                    <h2>Sua via da O.S</h2>
                    <p class="tracking-muted"><?php echo !empty($signed) ? "Assinada. Você pode ver e salvar em PDF quando quiser." : ($status == "cancelada" ? "Veja os dados da ordem de serviço." : "Confira os dados, assine pelo celular e salve em PDF."); ?></p>
                </div>
                <a class="button tracking-copy-button <?php echo empty($signed) && $status != "cancelada" ? "pending" : ""; ?>" href="/acompanhar/os/<?php echo $e($order['tracking_code']); ?>"><?php echo empty($signed) && $status != "cancelada" ? "Ver e assinar" : "Ver via"; ?></a>
            </section>

            <section class="tracking-card">
                <h2>Detalhes do serviço</h2>
                <dl class="tracking-details">
                    <dt>Defeito informado</dt>
                    <dd><?php echo nl2br($e($order['defect'])); ?></dd>

                    <?php if($status != "aguardando_aprovacao"): ?>
                        <dt>Serviço</dt>
                        <dd><?php echo nl2br($e($order['service'])); ?></dd>

                        <?php if(!empty($order['parts_list'])): ?>
                            <dt>Peças</dt>
                            <dd><?php echo $e($order['parts_list']); ?></dd>
                        <?php endif; ?>

                        <?php if($order['price'] > 0): ?>
                            <dt>Valor</dt>
                            <dd class="tracking-price">R$ <?php echo number_format($order['price'], 2, ",", "."); ?></dd>
                        <?php elseif(!empty($order['warranty_of']) && $order['warranty_result'] == "coberta"): ?>
                            <dt>Valor</dt>
                            <dd class="tracking-price">Sem custo (garantia)</dd>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if(!empty($order['warranty_of'])): ?>
                        <?php $results = ["analise" => "Estamos avaliando o aparelho pela garantia", "coberta" => "Coberto pela garantia", "negada" => "Não coberto pela garantia"]; ?>
                        <dt>Garantia</dt>
                        <dd>Retorno do serviço #<?php echo (int) $order['warranty_of']; ?> &middot; <?php echo isset($results[$order['warranty_result']]) ? $results[$order['warranty_result']] : ""; ?><?php echo $order['warranty_note'] !== "" && $order['warranty_result'] == "negada" ? ": ".$e($order['warranty_note']) : ""; ?></dd>
                    <?php elseif($status == "entregue" && !empty($order['warranty_until'])): ?>
                        <dt>Garantia</dt>
                        <dd><?php echo strtotime($order['warranty_until']) >= strtotime(date("Y-m-d")) ? "Válida até ".date("d/m/Y", strtotime($order['warranty_until'])) : "Encerrada em ".date("d/m/Y", strtotime($order['warranty_until'])); ?></dd>
                    <?php endif; ?>

                    <dt>Entrada</dt>
                    <dd><?php echo $date($order['created_at']); ?></dd>
                </dl>
            </section>

            <?php if(!empty($whatsapp) || !empty($store['store_phone']) || !empty($store['store_address'])): ?>
                <section class="tracking-card tracking-store">
                    <h2>Fale com a loja</h2>
                    <?php if(!empty($store['store_address'])): ?>
                        <p class="tracking-muted"><?php echo $e($store['store_address']); ?></p>
                    <?php endif; ?>
                    <?php if(!empty($store['store_phone'])): ?>
                        <p class="tracking-muted">Telefone: <?php echo $e($store['store_phone']); ?></p>
                    <?php endif; ?>
                    <?php if(!empty($whatsapp)): ?>
                        <a class="button whatsapp-store" target="_blank" rel="noopener"
                           href="https://wa.me/<?php echo $whatsapp; ?>?text=<?php echo rawurlencode("Olá! Quero falar sobre a minha O.S #".$order['id']." (".$order['model'].")."); ?>">
                            Falar com a loja no WhatsApp
                        </a>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <p class="tracking-footer">Esta página se atualiza sozinha quando o status mudar.</p>

            <script>
                // Confere a cada 30s se o status mudou; se mudou, recarrega a página
                (function(){
                    const code = "<?php echo $e($order['tracking_code']); ?>";
                    const status = "<?php echo $e($status); ?>";
                    const updated = <?php echo count($history); ?>;

                    setInterval(() => {
                        fetch(`/acompanhar/status/${code}`, { cache: "no-store" })
                            .then(response => response.json())
                            .then(data => {
                                if (data.found && (data.status != status || data.updated != updated)) {
                                    window.location.reload();
                                }
                            })
                            .catch(() => {});
                    }, 30000);
                })();
            </script>
        <?php endif; ?>
    </main>
<script src="<?php echo Asset::url("/assets/js/cookies.js"); ?>"></script>
</body>
</html>
