<?php $e = function($v){ return htmlspecialchars((string) $v, ENT_QUOTES, "UTF-8"); }; ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title><?php echo $e($title); ?></title>
    <link rel="shortcut icon" href="<?php echo BASE_URL; ?>/assets/media/tool.png" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" type="text/css" href="<?php echo Asset::url("/assets/css/variables.css"); ?>">
    <style>
        body{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px;color:var(--font-color-2,#fff)}
        .box{width:100%;max-width:460px;background:#222;border:1px solid #333;border-radius:16px;padding:28px}
        h1{font-size:20px;margin:0 0 10px}
        p{line-height:1.55;color:var(--font-color-1,#a9a9a9);margin:8px 0;font-size:14px}
        p strong{color:#fff}
        .lines{border:1px solid #393939;border-radius:12px;margin:18px 0;padding:4px 14px}
        .lines div{display:flex;justify-content:space-between;gap:12px;padding:11px 0;border-bottom:1px solid #2e2e2e;font-size:14px}
        .lines div:last-child{border-bottom:0}
        .lines span{color:var(--font-color-1,#a9a9a9)}
        .lines strong{text-align:right;word-break:break-word}
        .actions{display:flex;gap:10px;margin-top:22px}
        button{flex:1;border:0;border-radius:10px;padding:13px;font:inherit;font-weight:700;cursor:pointer}
        .ok{background:#fff;color:#161616}
        .ok:hover{background:#e5e5e5}
        .no{background:var(--bg-input,#393939);color:#fff}
        .error{background:rgba(220,38,38,.15);color:#fca5a5;border-radius:10px;padding:12px}
        small{display:block;color:var(--font-color-1,#a9a9a9);margin-top:16px;line-height:1.45;font-size:12px}
    </style>
</head>
<body>
    <main class="box">
        <?php if(!empty($error)): ?>
            <h1>Não foi possível liberar o app</h1>
            <p class="error"><?php echo $e($error); ?></p>
        <?php else: ?>
            <h1>Liberar o app neste computador?</h1>
            <p>O app de remoção de vírus pediu acesso à sua loja.</p>
            <div class="lines">
                <div><span>Loja</span><strong><?php echo $e($storeName); ?></strong></div>
                <div><span>Computador</span><strong><?php echo $e($computer); ?></strong></div>
                <div><span>Licença</span><strong>válida por <?php echo (int) $days; ?> dias</strong></div>
            </div>
            <?php if($newDevice): ?>
                <p><strong>Este computador vai ficar vinculado à loja.</strong> O app só funciona em um computador por vez; para trocar depois, é preciso pedir a troca no sistema.</p>
            <?php else: ?>
                <p>Este é o computador já vinculado à loja. A licença será renovada.</p>
            <?php endif; ?>
            <form method="POST" action="<?php echo BASE_URL; ?>/desktop/autorizar">
                <?php foreach($params as $k => $v): ?>
                    <input type="hidden" name="<?php echo $e($k); ?>" value="<?php echo $e($v); ?>" />
                <?php endforeach; ?>
                <input type="hidden" name="csrf_token" value="<?php echo $e($csrf); ?>" />
                <div class="actions">
                    <button class="no" type="submit" name="cancel" value="1">Cancelar</button>
                    <button class="ok" type="submit">Liberar</button>
                </div>
            </form>
            <small>Só confirme se foi você que clicou em "Entrar pelo navegador" no app, neste computador. Depois de liberar, o navegador volta para o app sozinho.</small>
        <?php endif; ?>
    </main>
</body>
</html>
