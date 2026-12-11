<?php
    // Janela que pede ao dono da loja para aceitar os termos atualizados
    if(empty($_SESSION['terms_csrf'])){
        $_SESSION['terms_csrf'] = bin2hex(random_bytes(16));
    }
?>
<div class="terms-accept" role="dialog" aria-modal="true" aria-labelledby="terms-accept-title">
    <form class="terms-accept-box" method="POST" action="/termos/aceitar">
        <h2 id="terms-accept-title">Atualizamos os Termos de Uso e a Política de Privacidade</h2>
        <p>Incluímos regras sobre <strong>assinatura eletrônica das O.S</strong> (cliente e técnico), proteção de dados (LGPD), cookies, parcerias de estoque e guarda das informações. Para continuar usando o sistema, leia e aceite a versão <?php echo htmlspecialchars(Legal::VERSION); ?>.</p>
        <p><a href="/termos" target="_blank" rel="noopener">Ler os Termos de Uso</a> · <a href="/privacidade" target="_blank" rel="noopener">Ler a Política de Privacidade</a></p>
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['terms_csrf']); ?>" />
        <input type="hidden" name="back" value="<?php echo htmlspecialchars($_SERVER['REQUEST_URI']); ?>" />
        <label><input type="checkbox" name="agree" value="1" required /> Li e aceito os Termos de Uso e a Política de Privacidade em nome da minha loja.</label>
        <button class="button button-primary" type="submit">Aceitar e continuar</button>
    </form>
</div>
<style>
    .terms-accept{ position: fixed; inset: 0; z-index: 9998; background: rgba(0,0,0,.75); display: flex; align-items: center; justify-content: center; padding: 16px; }
    .terms-accept-box{ background: #1b1b1b; border: 1px solid #333; border-radius: 18px; padding: 22px; max-width: 560px; width: 100%; color: #ddd; display: flex; flex-direction: column; gap: 12px; max-height: 90vh; overflow: auto; }
    .terms-accept-box h2{ color: #fff; font-size: 14pt; }
    .terms-accept-box p, .terms-accept-box label{ font-size: 10pt; line-height: 1.5; }
    .terms-accept-box a{ color: #93c5fd; text-decoration: underline; }
    .terms-accept-box label{ display: flex; gap: 10px; align-items: flex-start; }
    .terms-accept-box .button{ align-self: flex-end; width: auto; padding: 10px 22px; }
</style>
