<?php

    // Avisos para o administrador do sistema: ativação/desativação de módulos das lojas.
    // Fica no painel (Administração > Avisos) e também vai por e-mail e WhatsApp, quando configurados.
    class AdminNotice extends Model{

        private static $installed = false;

        public function __construct(){
            parent::__construct();
            if(!self::$installed && !empty($this->connect)){
                $this->connect->exec("
                    CREATE TABLE IF NOT EXISTS `admin_notices` (
                      `id` int(11) NOT NULL AUTO_INCREMENT,
                      `store_id` int(11) NOT NULL,
                      `module_key` varchar(30) NOT NULL DEFAULT '',
                      `action` varchar(20) NOT NULL,
                      `message` varchar(400) NOT NULL,
                      `actor_id` int(11) NULL DEFAULT NULL,
                      `actor_name` varchar(80) NOT NULL DEFAULT '',
                      `sent_email` tinyint(1) NOT NULL DEFAULT 0,
                      `sent_whatsapp` tinyint(1) NOT NULL DEFAULT 0,
                      `read_at` datetime NULL DEFAULT NULL,
                      `created` timestamp NOT NULL DEFAULT current_timestamp(),
                      PRIMARY KEY (`id`),
                      KEY `idx_notice_read` (`read_at`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                ");
                self::$installed = true;
            }
        }

        // Registra e avisa. Nunca impede a operação que chamou.
        public static function send($store, $moduleKey, $action, $message){
            try{
                $model = new AdminNotice();
                $actorId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
                $actorName = isset($_SESSION['name']) ? (string) $_SESSION['name'] : "Sistema (automático)";
                $storeName = Setting::get("store_name", $store) ?: "Loja #".(int) $store;
                $text = $storeName." (#".(int) $store."): ".$message." · por ".$actorName." em ".date("d/m/Y H:i");

                $sql = $model->connect->prepare("INSERT INTO admin_notices (store_id, module_key, action, message, actor_id, actor_name) VALUES (:s, :k, :a, :m, :ai, :an)");
                $sql->execute([":s" => (int) $store, ":k" => $moduleKey, ":a" => $action, ":m" => mb_substr($text, 0, 400), ":ai" => $actorId, ":an" => mb_substr($actorName, 0, 80)]);
                $id = (int) $model->connect->lastInsertId();

                // Registro de atividades da própria loja
                Audit::log("modulo", null, $message." (por ".$actorName.")", (int) $store, $actorId ?: (int) $store);

                // E-mail
                $email = Setting::get("saas_company_email", 0);
                $emailOk = false;
                if($email && filter_var($email, FILTER_VALIDATE_EMAIL)){
                    $config = (new Setting())->smtpConfig(0);
                    if($config){
                        $mailer = new Mailer($config);
                        $emailOk = (bool) $mailer->send($email, "[".APP_NAME."] ".$storeName.": ".$message, "<p>".htmlspecialchars($text)."</p><p><a href=\"".BASE_URL."/admin/loja/".(int) $store."\">Abrir a loja no painel</a></p>", $text);
                    }
                }

                // WhatsApp (pelo número da loja do administrador, para o seu WhatsApp)
                $phone = preg_replace("/\D/", "", (string) Setting::get("saas_whatsapp", 0));
                $whatsOk = false;
                if($phone !== ""){
                    $admin = $model->connect->query("SELECT id FROM users WHERE level = 1 AND store_id IS NULL ORDER BY id LIMIT 1")->fetchColumn();
                    if($admin){
                        $whatsOk = WhatsApp::quickSend((int) $admin, $phone, "🔔 ".$text, 5);
                    }
                }

                $model->connect->prepare("UPDATE admin_notices SET sent_email = :e, sent_whatsapp = :w WHERE id = :id")->execute([":e" => $emailOk ? 1 : 0, ":w" => $whatsOk ? 1 : 0, ":id" => $id]);
            }catch(Throwable $error){
                error_log("AdminNotice: ".$error->getMessage());
            }
        }

        public function latest($limit = 100){
            return $this->connect->query("
                SELECT n.*, (SELECT value FROM settings st WHERE st.user_id = n.store_id AND st.name = 'store_name') AS store_name
                FROM admin_notices n ORDER BY n.id DESC LIMIT ".(int) $limit
            )->fetchAll();
        }

        public function unread(){
            return (int) $this->connect->query("SELECT COUNT(*) FROM admin_notices WHERE read_at IS NULL")->fetchColumn();
        }

        public function deleteAll(){
            return $this->connect->exec("DELETE FROM admin_notices");
        }

        public function markAllRead(){
            $this->connect->exec("UPDATE admin_notices SET read_at = NOW() WHERE read_at IS NULL");
        }

        // Histórico de módulos de uma loja (tela da loja no painel)
        public function byStore($store, $limit = 50){
            $sql = $this->connect->prepare("SELECT * FROM admin_notices WHERE store_id = :s ORDER BY id DESC LIMIT ".(int) $limit);
            $sql->execute([":s" => (int) $store]);
            return $sql->fetchAll();
        }
    }
?>
