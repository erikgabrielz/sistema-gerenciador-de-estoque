<?php

    // Envio de e-mail por SMTP (Gmail, Outlook, Hostinger...), sem bibliotecas externas.
    // O XAMPP não envia e-mail com mail(), por isso a conexão é feita direto no servidor SMTP.
    class Mailer{

        private $config;
        private $socket;
        public $error = "";

        // $config: host, port, secure (tls | ssl | none), user, pass, from, from_name
        public function __construct($config){
            $this->config = $config;
        }

        public function send($to, $subject, $html, $text = ""){
            $this->error = "";
            $config = $this->config;

            if(empty($config['host']) || empty($config['user'])){
                $this->error = "O envio de e-mail não está configurado.";
                return false;
            }

            if(!filter_var($to, FILTER_VALIDATE_EMAIL)){
                $this->error = "E-mail do destinatário inválido.";
                return false;
            }

            $from = !empty($config['from']) ? $config['from'] : $config['user'];
            $fromName = !empty($config['from_name']) ? $config['from_name'] : APP_NAME;
            $port = !empty($config['port']) ? (int) $config['port'] : 587;
            $secure = isset($config['secure']) ? $config['secure'] : "tls";

            try{
                $address = ($secure == "ssl" ? "ssl://" : "tcp://").$config['host'].":".$port;
                $context = stream_context_create(["ssl" => ["verify_peer" => true, "verify_peer_name" => true, "SNI_enabled" => true]]);

                $this->socket = @stream_socket_client($address, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $context);

                if(!$this->socket){
                    throw new Exception("Não foi possível conectar em ".$config['host'].":".$port." (".$errstr.")");
                }

                stream_set_timeout($this->socket, 15);

                $this->expect(220);
                $this->command("EHLO ".$this->hostname(), 250);

                if($secure == "tls"){
                    $this->command("STARTTLS", 220);

                    $crypto = STREAM_CRYPTO_METHOD_TLS_CLIENT;
                    if(defined("STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT")){
                        $crypto |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
                    }

                    if(!@stream_socket_enable_crypto($this->socket, true, $crypto)){
                        throw new Exception("Falha ao iniciar a conexão segura (TLS).");
                    }

                    $this->command("EHLO ".$this->hostname(), 250);
                }

                $this->command("AUTH LOGIN", 334);
                $this->command(base64_encode($config['user']), 334);
                $this->command(base64_encode($config['pass']), 235, "Usuário ou senha do e-mail recusados pelo servidor.");

                $this->command("MAIL FROM:<".$from.">", 250);
                $this->command("RCPT TO:<".$to.">", [250, 251]);
                $this->command("DATA", 354);

                $message = $this->build($from, $fromName, $to, $subject, $html, $text);

                // Linhas começando com ponto precisam ser duplicadas (padrão do SMTP)
                $message = preg_replace('/^\./m', '..', $message);
                $this->command($message."\r\n.", 250);

                $this->write("QUIT");
                fclose($this->socket);

                return true;
            }catch(Exception $e){
                $this->error = $e->getMessage();

                if($this->socket){
                    @fclose($this->socket);
                }

                return false;
            }
        }

        private function build($from, $fromName, $to, $subject, $html, $text){
            $boundary = "=_".bin2hex(random_bytes(12));
            $domain = substr(strrchr($from, "@"), 1);

            if($text === ""){
                $text = trim(html_entity_decode(strip_tags(str_replace(["<br>", "<br/>", "<br />", "</p>"], "\n", $html)), ENT_QUOTES, "UTF-8"));
            }

            $headers = [
                "Date: ".date("r"),
                "From: ".$this->encode($fromName)." <".$from.">",
                "To: <".$to.">",
                "Subject: ".$this->encode($subject),
                "Message-ID: <".bin2hex(random_bytes(16))."@".$domain.">",
                "MIME-Version: 1.0",
                "Content-Type: multipart/alternative; boundary=\"".$boundary."\""
            ];

            $body = "--".$boundary."\r\n"
                ."Content-Type: text/plain; charset=UTF-8\r\n"
                ."Content-Transfer-Encoding: base64\r\n\r\n"
                .chunk_split(base64_encode($text))
                ."--".$boundary."\r\n"
                ."Content-Type: text/html; charset=UTF-8\r\n"
                ."Content-Transfer-Encoding: base64\r\n\r\n"
                .chunk_split(base64_encode($html))
                ."--".$boundary."--";

            return implode("\r\n", $headers)."\r\n\r\n".$body;
        }

        private function encode($value){
            return "=?UTF-8?B?".base64_encode($value)."?=";
        }

        private function hostname(){
            $host = gethostname();
            return $host ? preg_replace('/[^a-zA-Z0-9.-]/', '', $host) : "localhost";
        }

        private function write($line){
            fwrite($this->socket, $line."\r\n");
        }

        private function command($line, $expected, $errorMessage = ""){
            $this->write($line);
            return $this->expect($expected, $errorMessage);
        }

        // Lê a resposta (pode ter várias linhas: "250-..." até "250 ...")
        private function expect($expected, $errorMessage = ""){
            $response = "";

            while(($line = fgets($this->socket, 515)) !== false){
                $response .= $line;

                if(isset($line[3]) && $line[3] == " "){
                    break;
                }
            }

            $code = (int) substr($response, 0, 3);
            $expected = (array) $expected;

            if(!in_array($code, $expected)){
                $detail = trim($response);

                if($errorMessage !== ""){
                    throw new Exception($detail !== "" ? $errorMessage." (".$detail.")" : $errorMessage);
                }

                throw new Exception($detail !== "" ? "Resposta inesperada do servidor de e-mail: ".$detail : "O servidor de e-mail não respondeu.");
            }

            return $response;
        }
    }
?>
