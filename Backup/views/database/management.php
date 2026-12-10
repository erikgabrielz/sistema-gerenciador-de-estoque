<?php
    require_once("views/header.php");
?>

<section class="container">
    <article class="title-container">
        <div class="flex justify center title">
            <h1>Gerenciar Banco de dados</h1>
        </div>
    </article>

    <?php if(isset($_SESSION['message']) && !empty($_SESSION['message']) && $_SESSION['message']['status'] == "success"): ?>
        <article id="home-msg" class="alert-msg success">
            <div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div>
        </article>
    <?php elseif(isset($_SESSION['message']) && !empty($_SESSION['message']) && $_SESSION['message']['status'] == "error"): ?>
        <article id="home-msg" class="alert-msg error">
            <div><?php echo $_SESSION['message']['text']; unset($_SESSION['message']); ?></div>
        </article>
    <?php endif; ?>

    <article id="form">
        <form id="form-items" action="<?php echo BASE_URL."/database/add"?>" method="POST">
            <label class="label" for="table">Tabela</label>
            <select class="input" id="table" name="table">
                <option value="0" selected>Selecione uma opção</option>
                <?php for($i = 0; $i < count(TABLES); $i++): ?>
                    <option value="<?php echo TABLES[$i]; ?>"><?php echo TABLES_PT[$i]; ?></option>
                <?php endfor; ?>
            </select>
            <label class="label" for="value">Valor</label>
            <input class="input" type="text" id="value" name="value" minlength="4"/>
            
            <div class="flex justify add-button">
                <input class="button" type="submit" value="Adicionar valor na tabela" />
            </div>
        </form>
    </article>

    <article class="flex center wrap status-filter" id="tables-nav">
        <?php for($i = 0; $i < count(TABLES); $i++): ?>
            <a class="chip" href="#table-<?php echo TABLES[$i]; ?>"><?php echo TABLES_PT[$i]; ?> <span class="chip-count"><?php echo is_array($items[TABLES[$i]]) ? count($items[TABLES[$i]]) : 0; ?></span></a>
        <?php endfor; ?>
    </article>

    <article id="data-tables">
        
        <?php foreach($items as $key => $item): ?>
            <?php $column = strtolower($key); ?>
            <table id="table-<?php echo $key; ?>">
                <caption>
                    <?php echo TABLES_PT[array_search($key, TABLES)]; ?>
                </caption>
                <thead>
                    <tr>
                      <th>Valor</th>
                      <th>Ação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($item)): ?>
                        <tr><td colspan="2">Nenhum valor cadastrado.</td></tr>
                    <?php else: foreach($item as $row): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row[$column]); ?></td>
                            <td>
                                <div class="table-actions">
                                <a href="<?php echo BASE_URL."/database/edit/".$key."/".$row["id"]; ?>"><button class="button" type="button">Editar</button></a>
                                <button class="button button-secondary" type="button" onclick="confirmAlert('delete', 'database', <?php echo $row['id']; ?>, '<?php echo $key; ?>', <?php echo htmlspecialchars(json_encode($row[$column]), ENT_QUOTES); ?>)">Apagar</button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        <?php endforeach; ?>        
    </article>
</section>

<?php

    require_once("views/footer.php");

?>