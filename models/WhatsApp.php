<?php

    // Conversa com o serviço do WhatsApp (pasta /whatsapp, roda em Node.js no computador da loja)
    // e guarda o histórico das mensagens enviadas.
    class WhatsApp extends Model{

        const URL = "http://127.0.0.1:3333";
        private $table = "whatsapp_log";
        private static $installed = false;

        public function __construct(){
            parent::__construct();

            if(!self::$installed && !empty($this->connect)){
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `whatsapp_log` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `user_id` int(11) NOT NULL,
                      `order_id` int(11) DEFAULT NULL,
                      `status` varchar(30) NOT NULL DEFAULT '',
                      `phone` varchar(20) NOT NULL DEFAULT '',
                      `message` text NOT NULL,
                      `ok` tinyint(1) NOT NULL DEFAULT 0,
                      `error` varchar(255) NOT NULL DEFAULT '',
                      `created` timestamp NOT NULL DEFAULT current_timestamp(),
                      PRIMARY KEY (`id`),
                      KEY `user_id` (`user_id`),
                      KEY `order_id` (`order_id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                self::$installed = true;
            }
        }

        // ---------- Serviço ----------
        // O serviço (pasta /whatsapp, em Node.js) pode rodar no PC da loja. Quando o sistema está numa
        // hospedagem, o PC fica acessível por um túnel (ngrok) e o endereço + token ficam nas
        // configurações gerais (Configurações > WhatsApp > Servidor, só o administrador vê).

        // Endereço e token do serviço
        public static function server(){
            $url = rtrim(trim(Setting::get("wa_server_url", 0)), "/");
            $token = trim(Setting::get("wa_server_token", 0));

            // Sistema e serviço no mesmo computador: usa o token que o serviço gravou na pasta
            if($token === "" && ($url === "" || preg_match('#^https?://(127\.0\.0\.1|localhost)(:\d+)?$#', $url))){
                $file = __DIR__."/../whatsapp/token.txt";
                $token = is_file($file) ? trim(file_get_contents($file)) : "";
            }

            return ["url" => $url !== "" ? $url : self::URL, "token" => $token];
        }

        // Chamada ao serviço. Devolve o JSON da resposta ou ["ok" => false, "offline" => true]
        private static function call($method, $path, $body = null, $timeout = 6){
            $server = self::server();

            if($server['token'] === ""){
                return ["ok" => false, "offline" => true, "error" => "O servidor do WhatsApp ainda não foi configurado."];
            }

            $headers = [
                "Content-Type: application/json",
                "X-Token: ".$server['token'],
                "ngrok-skip-browser-warning: 1"
            ];
            $payload = $body === null ? "" : json_encode($body);
            $url = $server['url'].$path;

            if(function_exists("curl_init")){
                $curl = curl_init($url);
                curl_setopt_array($curl, [
                    CURLOPT_CUSTOMREQUEST => $method,
                    CURLOPT_HTTPHEADER => $headers,
                    CURLOPT_POSTFIELDS => $method == "GET" ? null : $payload,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_TIMEOUT => $timeout,
                    CURLOPT_FOLLOWLOCATION => false
                ]);
                $response = curl_exec($curl);
                $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
                curl_close($curl);
            }else{
                $context = stream_context_create(["http" => [
                    "method" => $method,
                    "header" => implode("\r\n", $headers)."\r\n",
                    "content" => $payload,
                    "timeout" => $timeout,
                    "ignore_errors" => true
                ]]);
                $response = @file_get_contents($url, false, $context);
                $status = isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m) ? (int) $m[1] : 0;
            }

            if($response === false || $response === "" || $status === 0){
                return ["ok" => false, "offline" => true, "error" => "O serviço do WhatsApp não respondeu. Confira se o iniciar-whatsapp.bat (e o túnel, se usar) estão abertos no computador."];
            }

            $data = json_decode($response, true);

            if(!is_array($data)){
                // Ex.: página de erro do túnel quando o PC está desligado
                return ["ok" => false, "offline" => true, "error" => "O serviço do WhatsApp não está acessível (resposta ".$status."). O computador do serviço está ligado?"];
            }

            if($status == 401){
                // Ex.: o serviço foi aberto em outro computador e gerou um token novo
                return ["ok" => false, "offline" => true, "error" => "O token do servidor do WhatsApp não confere. Se o serviço mudou de computador, copie o token que aparece na janela do serviço e cole em Configurações > WhatsApp > Servidor do WhatsApp (conta do administrador)."];
            }

            if($status >= 400 && !isset($data['status'])){
                return ["ok" => false, "offline" => true, "error" => "O serviço do WhatsApp respondeu com erro (".$status."): ".($data['error'] ?? "sem detalhes")."."];
            }

            return $data;
        }

        public static function ping(){
            return self::call("GET", "/ping");
        }

        // Cada loja (usuário) tem o próprio WhatsApp no serviço
        public static function status($user_id){
            return self::call("GET", "/loja/".(int) $user_id."/status");
        }

        public static function logout($user_id){
            return self::call("POST", "/loja/".(int) $user_id."/logout", []);
        }

        // Envia na hora e guarda no histórico. Devolve ["ok" => bool, "error" => "..."]
        // Envio rápido (avisos para o administrador): não segura a página se o serviço estiver fora
        public static function quickSend($user_id, $phone, $text, $timeout = 5){
            $result = self::call("POST", "/loja/".(int) $user_id."/send", ["phone" => $phone, "text" => $text], $timeout);
            return !empty($result['ok']);
        }

        public function send($user_id, $phone, $text, $order_id = null, $status = "", $timeout = 20){
            $result = self::call("POST", "/loja/".(int) $user_id."/send", ["phone" => $phone, "text" => $text], $timeout);
            $ok = !empty($result['ok']);
            $error = $ok ? "" : (isset($result['error']) ? $result['error'] : "Falha ao enviar");

            $sql = $this->connect->prepare("INSERT INTO ".$this->table." (user_id, order_id, status, phone, message, ok, error) VALUES (:user_id, :order_id, :status, :phone, :message, :ok, :error)");
            $sql->bindValue(":user_id", $user_id);
            $sql->bindValue(":order_id", $order_id);
            $sql->bindValue(":status", $status);
            $sql->bindValue(":phone", mb_substr((string) $phone, 0, 20));
            $sql->bindValue(":message", $text);
            $sql->bindValue(":ok", $ok ? 1 : 0);
            $sql->bindValue(":error", mb_substr($error, 0, 255));
            $sql->execute();

            return ["ok" => $ok, "error" => $error];
        }

        // ---------- Mensagem automática da O.S ----------

        // Status que podem mandar mensagem sozinhos (cada um liga/desliga em Configurações > WhatsApp)
        public static function autoKey($status){
            return "wa_auto_".$status;
        }

        // Chamado sempre que a O.S muda de status. Devolve null (não era para enviar) ou o resultado do envio.
        public function notifyOrder($order_id, $user_id){
            if(Setting::get("wa_enabled", $user_id) !== "1" || !Module::has("whatsapp", $user_id)){
                return null;
            }

            $order = new Order();
            $result = $order->getOrder($order_id, $user_id);

            if(empty($result)){
                return null;
            }

            $item = $result[0];

            if(Setting::get(self::autoKey($item['status']), $user_id) !== "1"){
                return null;
            }

            if(trim((string) $item['phone']) === ""){
                return ["ok" => false, "error" => "O cliente não tem telefone cadastrado."];
            }

            $text = self::render(Setting::get("msg_".$item['status'], $user_id), $item, $user_id);

            if(trim($text) === ""){
                return null;
            }

            return $this->send($user_id, $item['phone'], $text, $order_id, $item['status']);
        }

        // Via do cliente (link para ver, assinar e salvar em PDF).
        // $automatic: ao criar a O.S (respeita a opção "Via da O.S"); manual: só precisa do envio ligado.
        public function sendCopy($order_id, $user_id, $automatic = false){
            if(Setting::get("wa_enabled", $user_id) !== "1" || !Module::has("whatsapp", $user_id) || ($automatic && Setting::get("wa_auto_via", $user_id) !== "1")){
                return null;
            }

            $order = new Order();
            $result = $order->getOrder($order_id, $user_id);

            if(empty($result)){
                return null;
            }

            $item = $result[0];

            if(trim((string) $item['phone']) === ""){
                return ["ok" => false, "error" => "O cliente não tem telefone cadastrado."];
            }

            $text = self::render(Setting::get("msg_via", $user_id), $item, $user_id);

            return trim($text) === "" ? null : $this->send($user_id, $item['phone'], $text, $order_id, "via");
        }

        // Avisa o cliente que a O.S mudou (prazo, valor, serviço). $changes: linhas já escritas.
        public function notifyChanges($order_id, $user_id, $changes){
            if(empty($changes) || Setting::get("wa_enabled", $user_id) !== "1" || !Module::has("whatsapp", $user_id) || Setting::get("wa_auto_alteracao", $user_id) !== "1"){
                return null;
            }

            $order = new Order();
            $result = $order->getOrder($order_id, $user_id);

            if(empty($result)){
                return null;
            }

            $item = $result[0];

            if(trim((string) $item['phone']) === ""){
                return ["ok" => false, "error" => "O cliente não tem telefone cadastrado."];
            }

            $lines = implode("\n", array_map(function($line){ return "• ".$line; }, $changes));
            $text = self::render(Setting::get("msg_alteracao", $user_id), $item, $user_id, ["{alteracoes}" => $lines]);

            return trim($text) === "" ? null : $this->send($user_id, $item['phone'], $text, $order_id, "alteracao");
        }

        // Troca {cliente} {aparelho} {os} {valor} {link} {loja} pelos dados da O.S (igual ao botão do WhatsApp)
        public static function render($template, $item, $user_id, $extra = []){
            $first = explode(" ", trim((string) $item['name']))[0];

            $variables = [
                "{cliente}" => $first,
                "{aparelho}" => $item['model'],
                "{os}" => $item['id'],
                "{valor}" => "R$ ".number_format((float) $item['price'], 2, ",", "."),
                "{link}" => BASE_URL."/acompanhar/".$item['tracking_code'],
                "{link_via}" => BASE_URL."/acompanhar/os/".$item['tracking_code'],
                "{loja}" => Setting::get("store_name", $user_id)
            ] + $extra;

            return strtr((string) $template, $variables);
        }

        // Texto curto para juntar na mensagem de sucesso depois de mudar o status
        public static function feedback($result){
            if($result === null){
                return "";
            }

            return $result['ok'] ? " Mensagem enviada no WhatsApp do cliente." : " WhatsApp não enviado: ".$result['error'];
        }

        // ---------- Histórico ----------

        public function latest($user_id, $limit = 30){
            $sql = $this->connect->prepare("
                SELECT l.*, c.name AS client_name
                FROM ".$this->table." l
                LEFT JOIN orders o ON o.id = l.order_id
                LEFT JOIN clients c ON c.id = o.client
                WHERE l.user_id = :user_id
                ORDER BY l.id DESC
                LIMIT ".(int) $limit
            );
            $sql->bindValue(":user_id", $user_id);
            $sql->execute();

            return $sql->fetchAll();
        }

        public function byOrder($order_id){
            $sql = $this->connect->prepare("SELECT status, ok, error, created FROM ".$this->table." WHERE order_id = :order_id ORDER BY id");
            $sql->bindValue(":order_id", $order_id);
            $sql->execute();

            return $sql->fetchAll();
        }
    }
?>
