<?php

    class desktopController{

        public function login(){
            if(!$this->requireSecureTransport()){
                $this->respond(400, ["error" => "A autenticação do aplicativo exige HTTPS."]);
            }
            if($_SERVER['REQUEST_METHOD'] !== "POST"){
                $this->respond(405, ["error" => "Método não permitido."]);
            }

            $body = $this->readJson();
            $login = isset($body['login']) && is_string($body['login']) ? trim($body['login']) : "";
            $password = isset($body['password']) && is_string($body['password']) ? $body['password'] : "";
            $deviceHash = isset($body['device_id']) && is_string($body['device_id']) ? strtolower($body['device_id']) : "";
            $deviceName = isset($body['device_name']) && is_string($body['device_name'])
                ? trim($body['device_name'])
                : "";

            if($login === "" || strlen($login) > 100 || $password === "" || strlen($password) > 4096
                || !preg_match('/^[a-f0-9]{64}$/', $deviceHash) || strlen($deviceName) > 100){
                $this->respond(400, ["error" => "Informe usuário/e-mail, senha e identificação válida deste computador."]);
            }

            try{
                $access = new ModuleAccess();
                $attemptKey = hash("sha256", $this->clientAddress());

                if(!$access->isLoginAllowed($attemptKey)){
                    $this->respond(429, ["error" => "Muitas tentativas. Aguarde 15 minutos e tente novamente."]);
                }
                $access->purgeExpiredRecords();

                $account = $access->accountForLogin($login);
                if(empty($account) || (int) $account['status'] !== 1 || !password_verify($password, $account['password'])){
                    $access->recordFailedLogin($attemptKey);
                    $this->respond(401, ["error" => "Usuário/e-mail ou senha incorretos."]);
                }

                if(!$access->isActive($account['id'])){
                    $this->respond(403, ["error" => "O módulo de limpeza Android não está ativo nesta conta."]);
                }

                $access->clearFailedLogins($attemptKey);
                $token = bin2hex(random_bytes(32));
                if(!$access->claimDevice($account['id'], $deviceHash, $deviceName, hash("sha256", $token))){
                    $this->respond(409, [
                        "error" => "Esta conta já está vinculada a outro computador. Peça ao administrador para liberar o vínculo."
                    ]);
                }

                $this->respond(200, [
                    "token" => $token,
                    "module" => ModuleAccess::ANDROID_CLEANER
                ]);
            }catch(PDOException $error){
                error_log("Desktop login database error: ".$error->getMessage());
                $this->respond(500, ["error" => "Não foi possível validar o acesso agora."]);
            }catch(RuntimeException $error){
                error_log("Desktop login configuration error: ".$error->getMessage());
                $this->respond(500, ["error" => "Não foi possível validar o acesso agora."]);
            }
        }

        public function status(){
            if(!$this->requireSecureTransport()){
                $this->respond(400, ["error" => "A validação do aplicativo exige HTTPS."]);
            }
            if($_SERVER['REQUEST_METHOD'] !== "GET"){
                $this->respond(405, ["error" => "Método não permitido."]);
            }

            try{
                $access = new ModuleAccess();
                $user = $access->authorizedUser($this->tokenHash(), $this->deviceHash());
                if(empty($user)){
                    $this->respond(403, ["error" => "Vínculo deste computador inválido ou módulo inativo."]);
                }

                $this->respond(200, [
                    "active" => true,
                    "module" => ModuleAccess::ANDROID_CLEANER
                ]);
            }catch(PDOException $error){
                error_log("Desktop entitlement database error: ".$error->getMessage());
                $this->respond(500, ["error" => "Não foi possível validar o acesso agora."]);
            }catch(RuntimeException $error){
                error_log("Desktop entitlement configuration error: ".$error->getMessage());
                $this->respond(500, ["error" => "Não foi possível validar o acesso agora."]);
            }
        }

        public function logout(){
            if(!$this->requireSecureTransport()){
                $this->respond(400, ["error" => "A autenticação do aplicativo exige HTTPS."]);
            }
            if($_SERVER['REQUEST_METHOD'] !== "POST"){
                $this->respond(405, ["error" => "Método não permitido."]);
            }

            try{
                $access = new ModuleAccess();
                $access->revokeToken($this->tokenHash());
                $this->respond(200, ["ok" => true]);
            }catch(PDOException $error){
                error_log("Desktop logout database error: ".$error->getMessage());
                $this->respond(500, ["error" => "Não foi possível encerrar a sessão agora."]);
            }catch(RuntimeException $error){
                error_log("Desktop logout configuration error: ".$error->getMessage());
                $this->respond(500, ["error" => "Não foi possível encerrar a sessão agora."]);
            }
        }

        private function requireSecureTransport(){
            $serverAddress = isset($_SERVER['SERVER_ADDR']) ? $_SERVER['SERVER_ADDR'] : "";
            $remoteAddress = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : "";
            $local = in_array($serverAddress, ["127.0.0.1", "::1"], true)
                && in_array($remoteAddress, ["127.0.0.1", "::1"], true);
            $https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== "off")
                || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

            return $https || $local;
        }

        private function readJson(){
            $length = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
            if($length > 8192){
                $this->respond(413, ["error" => "Requisição muito grande."]);
            }

            $raw = file_get_contents("php://input", false, null, 0, 8193);
            if(strlen($raw) > 8192){
                $this->respond(413, ["error" => "Requisição muito grande."]);
            }
            $body = json_decode($raw, true);

            if(!is_array($body)){
                $this->respond(400, ["error" => "Requisição JSON inválida."]);
            }

            return $body;
        }

        private function tokenHash(){
            $header = "";
            foreach(["HTTP_AUTHORIZATION", "REDIRECT_HTTP_AUTHORIZATION"] as $key){
                if(isset($_SERVER[$key]) && is_string($_SERVER[$key]) && trim($_SERVER[$key]) !== ""){
                    $header = $_SERVER[$key];
                    break;
                }
            }

            if((!is_string($header) || trim($header) === "") && function_exists("getallheaders")){
                $requestHeaders = getallheaders();
                if(is_array($requestHeaders)){
                    foreach($requestHeaders as $name => $value){
                        if(strcasecmp($name, "Authorization") === 0 && is_string($value)){
                            $header = $value;
                            break;
                        }
                    }
                }
            }

            if((!is_string($header) || trim($header) === "") && isset($_SERVER['HTTP_X_DESKTOP_TOKEN'])
                && is_string($_SERVER['HTTP_X_DESKTOP_TOKEN'])){
                $header = "Bearer ".$_SERVER['HTTP_X_DESKTOP_TOKEN'];
            }

            if(!is_string($header) || !preg_match('/^Bearer ([a-f0-9]{64})$/i', trim($header), $match)){
                $this->respond(401, ["error" => "Autenticação necessária."]);
            }

            return hash("sha256", strtolower($match[1]));
        }

        private function deviceHash(){
            $deviceHeader = isset($_SERVER['HTTP_X_DESKTOP_DEVICE']) && is_string($_SERVER['HTTP_X_DESKTOP_DEVICE'])
                ? $_SERVER['HTTP_X_DESKTOP_DEVICE']
                : "";
            $deviceHash = strtolower(trim($deviceHeader));
            if(!preg_match('/^[a-f0-9]{64}$/', $deviceHash)){
                $this->respond(401, ["error" => "Identificação do computador ausente ou inválida."]);
            }

            return $deviceHash;
        }

        private function clientAddress(){
            return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : "unknown";
        }

        private function respond($status, $data){
            http_response_code($status);
            header("Content-Type: application/json; charset=utf-8");
            header("Cache-Control: no-store, private");
            echo json_encode($data, JSON_UNESCAPED_UNICODE);
            exit();
        }
    }
?>
