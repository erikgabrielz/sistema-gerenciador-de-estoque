<?php
    // Seletor de filial do financeiro (só aparece para quem acessa mais de uma)
    if(!empty($branches) && count($branches) > 1):
        $base = strtok($_SERVER['REQUEST_URI'], "?");
?>
    <div class="branch-filter no-print">
        <span>Filial:</span>
        <a class="chip <?php echo $branchFilter === "all" ? "active" : ""; ?>" href="<?php echo htmlspecialchars($base); ?>?filial=todas">Todas (consolidado)</a>
        <?php foreach($branches as $b): ?>
            <a class="chip <?php echo $branchFilter === (int) $b['id'] ? "active" : ""; ?>" href="<?php echo htmlspecialchars($base); ?>?filial=<?php echo (int) $b['id']; ?>"><?php echo htmlspecialchars($b['name']); ?></a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
