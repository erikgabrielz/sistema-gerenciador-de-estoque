<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title><?php echo $title; ?></title>
    <link rel="shortcut icon" href="<?php echo BASE_URL; ?>/assets/media/tool.png" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" type="text/css" href="<?php echo BASE_URL; ?>/assets/css/variables.css">
    <link rel="stylesheet" type="text/css" href="<?php echo BASE_URL; ?>/assets/css/tracking.css">
</head>
<body>
    <?php
        $e = function($v){ return htmlspecialchars((string) $v); };
        $date = function($v){ return $v ? date("d/m/Y \à\s H:i", strtotime($v)) : ""; };
    ?>

    <main class="tracking">
        <header class="tracking-brand">
            <img src="<?php echo BASE_URL; ?>/assets/media/tool.png" alt="" />
            <span><?php echo APP_NAME; ?></span>
        </header>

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

                // Quando cada status aconteceu (último registro de cada um)
                $when = [];
                foreach($history as $item){
                    $when[$item['status']] = $item['created_at'];
                }
                if(!isset($when['aberta'])) $when['aberta'] = $order['created_at'];
                if($status == "concluida" && !isset($when['concluida'])) $when['concluida'] = $order['finished_at'];

                $steps = [
                    "aberta" => ["Recebido na loja", "Seu aparelho chegou e está na fila de atendimento."],
                    "em_andamento" => ["Em manutenção", "O técnico está trabalhando no seu aparelho."],
                    "concluida" => ["Pronto para retirada", "Serviço finalizado. Pode vir buscar!"]
                ];
                $order_keys = array_keys($steps);
                $current = array_search($status, $order_keys);
                $firstName = explode(" ", trim($order['name']))[0];
            ?>

            <section class="tracking-card">
                <p class="tracking-muted">Olá, <?php echo $e($firstName); ?>!</p>
                <h1><?php echo $e($order['model']); ?></h1>
                <p class="tracking-muted">Ordem de serviço #<?php echo $e($order['id']); ?> &middot; código <?php echo $e($order['tracking_code']); ?></p>

                <div class="tracking-status status-<?php echo $e($status); ?>">
                    <?php echo ORDER_STATUS_PUBLIC[$status]; ?>
                </div>

                <?php if($status == "cancelada"): ?>
                    <p class="tracking-muted center">Este serviço foi cancelado<?php echo isset($when['cancelada']) ? " em ".$date($when['cancelada']) : ""; ?>. Em caso de dúvida, fale com a loja.</p>
                <?php else: ?>
                    <ol class="timeline">
                        <?php foreach($steps as $key => $step): ?>
                            <?php
                                $index = array_search($key, $order_keys);
                                $state = $index < $current ? "done" : ($index == $current ? "current" : "todo");
                                if($status == "concluida" && $key == "concluida") $state = "done";
                            ?>
                            <li class="<?php echo $state; ?>">
                                <span class="timeline-dot"></span>
                                <div>
                                    <strong><?php echo $step[0]; ?></strong>
                                    <p><?php echo $step[1]; ?></p>
                                    <?php if($state != "todo" && isset($when[$key])): ?>
                                        <small><?php echo $date($when[$key]); ?></small>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </section>

            <section class="tracking-card">
                <h2>Detalhes do serviço</h2>
                <dl class="tracking-details">
                    <dt>Defeito informado</dt>
                    <dd><?php echo nl2br($e($order['defect'])); ?></dd>

                    <dt>Serviço</dt>
                    <dd><?php echo nl2br($e($order['service'])); ?></dd>

                    <?php if(!empty($order['parts_list'])): ?>
                        <dt>Peças</dt>
                        <dd><?php echo $e($order['parts_list']); ?></dd>
                    <?php endif; ?>

                    <?php if($order['price'] > 0): ?>
                        <dt>Valor</dt>
                        <dd class="tracking-price">R$ <?php echo number_format($order['price'], 2, ",", "."); ?></dd>
                    <?php endif; ?>

                    <dt>Entrada</dt>
                    <dd><?php echo $date($order['created_at']); ?></dd>
                </dl>
            </section>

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
</body>
</html>
