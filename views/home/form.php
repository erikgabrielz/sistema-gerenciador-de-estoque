<?php
    // Formulário compartilhado: adicionar e editar item do estoque
    // Variáveis: $action, $items (listas das tabelas), $current (item ou []), $isEdit
    $current = isset($current) ? $current : [];

    // Campo de seleção com o botão "+ novo" (cadastro rápido em modal)
    $select = function($table) use ($items, $current){
        $index = array_search($table, TABLES);
        $label = TABLES_PT[$index];
        $column = strtolower($table);
        // Na edição, compara pelo id gravado no estoque
        $selected = isset($current['_ids'][$column]) ? (string) $current['_ids'][$column] : null;
        $options = empty($items[$table]) ? [] : $items[$table];

        // Itens "Não se aplica" vêm primeiro, o resto em ordem alfabética
        usort($options, function($a, $b) use ($column){
            $na = preg_match("/^n.{1,3}o se aplica$/iu", trim($a[$column])) ? 0 : 1;
            $nb = preg_match("/^n.{1,3}o se aplica$/iu", trim($b[$column])) ? 0 : 1;
            return $na == $nb ? strcasecmp($a[$column], $b[$column]) : $na - $nb;
        });

        echo '<div>';
        echo '<div class="label-row flex justify center"><label class="label" for="'.$table.'">'.$label.' *</label>';
        echo '<button type="button" class="label-link link-button" data-quick-table="'.$table.'" data-quick-label="'.htmlspecialchars($label).'">+ novo</button></div>';
        echo '<select class="input" id="'.$table.'" name="'.$table.'">';
        echo '<option value="0">Selecione uma opção</option>';
        foreach($options as $option){
            echo '<option value="'.$option['id'].'" '.($selected !== null && $selected === (string) $option['id'] ? "selected" : "").'>'.htmlspecialchars($option[$column]).'</option>';
        }
        echo '</select>';
        echo '<div class="validate-message" id="'.$table.'-message"></div>';
        echo '</div>';
    };
?>

<form id="form-items" class="client-form" action="<?php echo $action; ?>" method="POST" autocomplete="off">
    <?php if($isEdit): ?>
        <input type="hidden" id="id" name="id" value="<?php echo (int) $current['id']; ?>" />
    <?php endif; ?>
    <input type="hidden" name="next" id="stock-next" value="" />

    <article class="settings-card">
        <h2>Peça</h2>
        <p class="form-hint">Não achou a opção? Use o "+ novo" ao lado do campo para cadastrar sem sair da página.</p>

        <div class="form-grid">
            <?php $select("Category"); ?>
            <?php $select("Product"); ?>
        </div>
        <div class="form-grid">
            <?php $select("Brand"); ?>
            <?php $select("Type"); ?>
        </div>
        <div class="form-grid">
            <?php $select("Extra"); ?>
            <?php $select("Supplier"); ?>
        </div>
    </article>

    <article class="settings-card">
        <h2>Quantidade e valor</h2>

        <div class="form-grid">
            <div>
                <label class="label" for="quantity">Quantidade *</label>
                <input class="input" type="number" id="quantity" name="quantity" min="0" max="1000" value="<?php echo isset($current['quantity']) ? (int) $current['quantity'] : ""; ?>" placeholder="0" />
            </div>
            <div>
                <label class="label" for="price">Preço de custo (quanto pagou)</label>
                <input class="input" type="tel" id="price" name="price" value="R$ <?php echo number_format(isset($current['price']) ? $current['price'] : 0, 2, ",", "."); ?>" />
            </div>
        </div>
        <div class="form-grid">
            <div>
                <label class="label" for="sale_price">Preço de venda (no balcão)</label>
                <input class="input" type="tel" id="sale_price" name="sale_price" placeholder="R$ 0,00" value="<?php echo isset($current['sale_price']) && $current['sale_price'] !== null ? "R$ ".number_format($current['sale_price'], 2, ",", ".") : ""; ?>" />
                <small class="form-hint" id="margin-hint"></small>
            </div>
            <div>
                <label class="label" for="min_quantity">Estoque mínimo</label>
                <input class="input" type="number" id="min_quantity" name="min_quantity" min="0" max="1000" placeholder="Padrão da loja (<?php echo (int) Setting::get("low_stock_limit"); ?>)" value="<?php echo isset($current['min_quantity']) && $current['min_quantity'] !== null ? (int) $current['min_quantity'] : ""; ?>" />
                <small class="form-hint">Abaixo disso o item entra na lista de reposição.</small>
            </div>
        </div>
        <?php if($isEdit): ?>
            <p class="form-hint">Chegou mercadoria? Use <a href="/compras/nova?item=<?php echo (int) $current['id']; ?>" style="color:#93c5fd">Registrar compra</a>: soma a quantidade, atualiza o custo médio e lança a despesa no caixa.</p>
        <?php endif; ?>
        <script>
            (() => {
                const cost = document.getElementById("price");
                const sale = document.getElementById("sale_price");
                const hint = document.getElementById("margin-hint");
                const val = (el) => Number(el.value.replace(/\D/g, "") || 0) / 100;
                const update = () => {
                    const c = val(cost), s = val(sale);
                    hint.textContent = s > 0 ? `Margem: ${Math.round((s - c) / s * 100)}% · lucro de ${(s - c).toLocaleString("pt-BR", { style: "currency", currency: "BRL" })} por unidade` : "";
                };
                sale.addEventListener("input", () => {
                    const d = sale.value.replace(/\D/g, "").replace(/^0+/, "");
                    sale.value = d ? (Number(d) / 100).toLocaleString("pt-BR", { style: "currency", currency: "BRL" }) : "";
                    update();
                });
                cost.addEventListener("input", () => setTimeout(update));
                update();
            })();
        </script>

        <div class="stock-total">
            <span>Valor total deste item no estoque</span>
            <strong id="stock-total">R$ 0,00</strong>
        </div>
    </article>

    <div class="settings-actions sticky-actions">
        <a class="button button-secondary" href="/">Cancelar</a>
        <?php if(!$isEdit): ?>
            <button type="submit" class="button button-secondary" data-next="another">Salvar e adicionar outro</button>
        <?php endif; ?>
        <button type="submit" class="button button-primary"><?php echo $isEdit ? "Salvar alterações" : "Adicionar ao estoque"; ?></button>
    </div>
</form>
