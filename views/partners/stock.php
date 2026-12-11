<?php
    require_once("views/header.php");
    $e = function($v){ return htmlspecialchars((string) $v); };
    $money = function($v){ return "R$ ".number_format((float) $v, 2, ",", "."); };
    $p = $partnership;
    $na = function($v){ return $v && !preg_match("/^(n.{1,3}o se aplica|nenhum)$/iu", trim($v)); };
    $phoneOf = function($raw){ $d = preg_replace("/\D/", "", (string) $raw); return $d === "" ? "" : (strlen($d) <= 11 ? "55".$d : $d); };
    $storePhone = $phoneOf($partner['store_whatsapp'] ?: $partner['store_phone']);
?>
<section class="container finance-page">
    <article class="title-container">
        <div class="flex justify center title wrap">
            <div>
                <h1>Estoque de <?php echo $e($partner['store_name']); ?></h1>
                <p class="subtitle-muted">Parceria · somente consulta<?php echo $p['note'] ? " · “".$e($p['note'])."”" : ""; ?></p>
            </div>
            <div class="title-actions">
                <a class="button button-secondary button-text" href="/parcerias">Parcerias</a>
                <?php if($storePhone): ?><a class="button button-whatsapp button-text" target="_blank" rel="noopener" href="https://wa.me/<?php echo $storePhone; ?>">Falar com a loja</a><?php endif; ?>
            </div>
        </div>
    </article>

    <article class="finance-period">
        <input class="input" type="search" id="partner-search" placeholder="Buscar peça, modelo ou marca" style="width:100%;margin:0" />
    </article>

    <div class="finance-grid">
        <article class="panel finance-orders">
            <?php if(empty($items)): ?>
                <p class="empty">Nenhuma peça disponível no momento.</p>
            <?php else: ?>
                <ul class="cash-list cash-statement" id="partner-items">
                    <?php foreach($items as $item): ?>
                        <?php
                            $name = trim($item['category']." ".$item['product']);
                            $detail = implode(" · ", array_filter([$item['brand'], $item['type'], $item['extra']], $na));
                            $phone = $phoneOf($item['branch_phone']) ?: $storePhone;
                            $ask = "Olá! Vi no estoque de parceria: ".$name.($detail ? " (".$detail.")" : "").". Ainda tem disponível?";
                        ?>
                        <li data-search="<?php echo $e(mb_strtolower($name." ".$detail." ".$item['branch_name'])); ?>">
                            <div class="cash-desc">
                                <strong><?php echo $e($name); ?></strong>
                                <small><?php echo $e($detail); ?><?php echo count(array_unique(array_column($items, "branch_name"))) > 1 ? " · ".$e($item['branch_name']) : ""; ?></small>
                            </div>
                            <div class="cash-amount">
                                <?php echo $item['sale_price'] !== null ? $money($item['sale_price']) : ""; ?>
                                <small class="details-muted" style="display:block;font-weight:400"><?php echo $item['quantity'] !== null ? (int) $item['quantity']." disponível(is)" : "disponível"; ?></small>
                            </div>
                            <div class="cash-actions">
                                <?php if($phone): ?><a class="button button-secondary" target="_blank" rel="noopener" href="https://wa.me/<?php echo $phone; ?>?text=<?php echo rawurlencode($ask); ?>">Perguntar</a><?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="empty" id="partner-empty" hidden>Nada encontrado.</p>
            <?php endif; ?>
            <p class="details-muted">Somente leitura: os dados são da empresa parceira e mudam conforme ela vende e compra. Para reservar, fale com a loja.</p>
        </article>
    </div>
</section>
<script>
    (() => {
        const input = document.getElementById("partner-search");
        const rows = document.querySelectorAll("#partner-items > li");
        const norm = (t) => String(t).normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase();
        input.addEventListener("input", () => {
            const terms = norm(input.value).split(" ").filter(Boolean);
            let shown = 0;
            rows.forEach(row => { const ok = terms.every(t => norm(row.dataset.search).includes(t)); row.hidden = !ok; if (ok) shown++; });
            const empty = document.getElementById("partner-empty"); if (empty) empty.hidden = shown > 0;
        });
    })();
</script>
<?php require_once("views/footer.php"); ?>
