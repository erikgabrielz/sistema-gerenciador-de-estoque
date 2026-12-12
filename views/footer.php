    <footer>
        <script>
            const ENVIRONMENT = "<?php echo ENVIRONMENT; ?>";

            const URLS = {
                development_1: "http://localhost",
                development_2: "http://localhost:8080",
                production: "https://manutencaopro.unaux.com"
            };

            const BASE_URL = URLS[ENVIRONMENT];

            // Usados pela lista de O.S e pelos modais de detalhes
            const ORDER_STATUS = <?php echo json_encode(ORDER_STATUS, JSON_INVALID_UTF8_SUBSTITUTE); ?>;
            // Garantia: motivos para não cobrir e nomes do resultado da análise
            const WARRANTY_DENY_REASONS = <?php echo json_encode(Order::WARRANTY_DENY_REASONS, JSON_INVALID_UTF8_SUBSTITUTE); ?>;
            const WARRANTY_RESULTS = { analise: "Garantia em análise", coberta: "Garantia coberta", negada: "Garantia negada" };

            // Permissões do perfil logado (o servidor também confere cada ação)
            // Módulos ativos da loja (botões de módulos inativos aparecem desabilitados)
            const MODULES = <?php echo json_encode(isset($_SESSION['id']) && !empty($_SESSION['user-logged']) ? array_combine(array_keys(Module::NAMES), array_map(["Module", "has"], array_keys(Module::NAMES))) : new stdClass(), JSON_INVALID_UTF8_SUBSTITUTE); ?>;
            const lockedAttr = (module) => MODULES[module] ? "" : `disabled aria-disabled="true" title="Módulo não ativo nesta loja"`;
            const USER_ID = <?php echo json_encode(isset($_SESSION['id']) ? Access::userId() : 0, JSON_INVALID_UTF8_SUBSTITUTE); ?>;
            const USER_ROLE = <?php echo json_encode(isset($_SESSION['id']) ? Access::role() : "", JSON_INVALID_UTF8_SUBSTITUTE); ?>;
            const CAN = <?php echo json_encode(isset($_SESSION['id']) ? array_combine(array_keys(Access::PERMISSIONS), array_map(["Access", "can"], array_keys(Access::PERMISSIONS))) : new stdClass(), JSON_INVALID_UTF8_SUBSTITUTE); ?>;

            const STORE_NAME = <?php echo json_encode(isset($_SESSION['id']) ? Setting::get("store_name") : APP_NAME, JSON_INVALID_UTF8_SUBSTITUTE); ?>;

            // Textos das mensagens de WhatsApp por status (Configurações > Mensagens)
            const WHATSAPP_TEMPLATES = <?php
                $templates = [];
                if(isset($_SESSION['id'])){
                    foreach(array_keys(ORDER_STATUS) as $status){
                        $templates[$status] = Setting::get("msg_".$status);
                    }
                }
                echo json_encode($templates, JSON_INVALID_UTF8_SUBSTITUTE);
            ?>;
        </script>
        <script src="<?php echo Asset::url("/assets/js/modal.js"); ?>"></script>
        <?php if(!empty($_SESSION['user-logged']) && (int) ($_SESSION['level'] ?? 0) === 1): ?>
            <script src="<?php echo Asset::url("/assets/js/adminBell.js"); ?>"></script>
        <?php endif; ?>
        <script src="<?php echo Asset::url("/assets/js/auth.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/getStock.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/getClients.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/getOrders.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/alerts.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/loading.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/hideNotifications.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/formatPrice.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/ValidateInputs.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/ValidateFormAddStock.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/ValidateFormOrder.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/get_uf_and_city.js"); ?>"></script>
        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
        <script src="https://unpkg.com/imask"></script>
        <script src="<?php echo Asset::url("/assets/js/select2.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/orderParts.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/lockPattern.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/orderForm.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/orderDetails.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/quickAdd.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/warranty.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/payments.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/database.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/clientForm.js"); ?>"></script>
        <script src="<?php echo Asset::url("/assets/js/stockForm.js"); ?>"></script>
    </footer>
<script src="<?php echo Asset::url("/assets/js/cookies.js"); ?>"></script>
</body>
</html>