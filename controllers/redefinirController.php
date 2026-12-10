<?php
    // "Esqueceu a senha?": pede usuário + e-mail, envia um link por e-mail e troca a senha pelo link
    class redefinirController extends Controller{

        public function index(){
            if($this->validLogin()){
                header("Location: /");
                exit();
            }

            $setting = new Setting();

            $data['title'] = "Esqueci a senha - ".APP_NAME;
            $data['smtpReady'] = $setting->smtpConfig() !== false;
            $data['sent'] = isset($_SESSION['reset-sent']);
            unset($_SESSION['reset-sent']);

            $this->loadView("login/resetPassword", $data);
        }

        // Recebe o formulário e envia o link
        public function enviar(){
            if($this->validLogin() || $_SERVER['REQUEST_METHOD'] !== "POST"){
                header("Location: /redefinir");
                exit();
            }

            $userInput = isset($_POST['user']) ? trim($_POST['user']) : "";
            $email = isset($_POST['email']) ? trim($_POST['email']) : "";

            $_SESSION['input-name'] = $userInput;
            $_SESSION['input-email'] = $email;

            if($userInput === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)){
                $this->flash("error", "Informe seu usuário e um e-mail válido.", "/redefinir");
            }

            // Um pedido por minuto por navegador e no máximo 5 a cada 15 minutos por IP
            if(isset($_SESSION['reset-last']) && time() - $_SESSION['reset-last'] < 60){
                $this->flash("error", "Aguarde um minuto antes de pedir outro link.", "/redefinir");
            }

            $reset = new PasswordReset();
            $ip = substr(CLIENT_IP, 0, 45);

            if($reset->recentByIp($ip) >= 5){
                $this->flash("error", "Muitos pedidos seguidos. Tente de novo em 15 minutos.", "/redefinir");
            }

            $_SESSION['reset-last'] = time();

            $userModel = new User();
            $user = $userModel->getByUserAndEmail($userInput, $email);

            if($user){
                $setting = new Setting();
                $smtp = $setting->smtpConfig($user['id']);

                if($smtp === false){
                    $this->flash("error", "O envio de e-mail ainda não foi configurado no sistema. Fale com o administrador.", "/redefinir");
                }

                $token = $reset->create($user['id'], $ip);
                $link = BASE_URL."/redefinir/nova/".$token;

                $mailer = new Mailer($smtp);
                $sent = $mailer->send($user['email'], "Redefinir sua senha - ".APP_NAME, $this->emailHtml($user['name'], $link), $this->emailText($user['name'], $link));

                if(!$sent){
                    $reset->finish($user['id']);
                    error_log("[".APP_NAME."] Falha ao enviar e-mail de redefinição: ".$mailer->error);
                    $this->flash("error", "Não foi possível enviar o e-mail agora. Tente de novo em alguns minutos ou fale com o administrador.", "/redefinir");
                }
            }

            // Mesma resposta exista ou não a conta, para não revelar quem está cadastrado
            unset($_SESSION['input-name'], $_SESSION['input-email']);
            $_SESSION['reset-sent'] = true;
            header("Location: /redefinir");
            exit();
        }

        // Página aberta pelo link do e-mail
        public function nova($token = ""){
            if($this->validLogin()){
                header("Location: /");
                exit();
            }

            $reset = new PasswordReset();

            $data['title'] = "Nova senha - ".APP_NAME;
            $data['token'] = $token;
            $data['account'] = $reset->find($token);

            $this->loadView("login/updatePassword", $data);
        }

        // Salva a nova senha
        public function salvar(){
            if($_SERVER['REQUEST_METHOD'] !== "POST"){
                header("Location: /redefinir");
                exit();
            }

            $token = isset($_POST['token']) ? $_POST['token'] : "";
            $password = isset($_POST['password']) ? $_POST['password'] : "";
            $confirm = isset($_POST['confirm-password']) ? $_POST['confirm-password'] : "";

            $reset = new PasswordReset();
            $account = $reset->find($token);

            if(!$account){
                header("Location: /redefinir/nova/".rawurlencode($token));
                exit();
            }

            $back = "/redefinir/nova/".$token;

            // Mesmo padrão do login: senha com 8 caracteres
            if(strlen($password) !== 8){
                $this->flash("error", "A nova senha deve ter 8 caracteres.", $back);
            }

            if($password !== $confirm){
                $this->flash("error", "As senhas não conferem.", $back);
            }

            $user = new User();
            $user->updatePassword($account['user_id'], password_hash($password, PASSWORD_DEFAULT));

            // O link não vale mais e todos os aparelhos precisam entrar de novo
            $reset->finish($account['user_id']);
            $session = new Session();
            $session->deleteByUser($account['user_id']);

            $_SESSION['input-name'] = $account['user'];
            $this->flash("success", "Senha alterada! Entre com a nova senha.", "/login");
        }

        // Endereço antigo
        public function updatePassword(){
            header("Location: /redefinir");
            exit();
        }

        private function emailHtml($name, $link){
            $e = function($v){ return htmlspecialchars((string) $v, ENT_QUOTES, "UTF-8"); };
            $first = explode(" ", trim($name))[0];

            return '<!DOCTYPE html><html lang="pt-BR"><body style="margin:0;padding:24px;background:#f2f2f2;font-family:Arial,Helvetica,sans-serif;color:#222;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border-radius:12px;padding:28px;">
                    <tr><td style="font-size:20px;font-weight:bold;padding-bottom:12px;">'.$e(APP_NAME).'</td></tr>
                    <tr><td style="font-size:15px;line-height:1.6;">
                        Olá, '.$e($first).'!<br><br>
                        Recebemos um pedido para redefinir a senha da sua conta. Clique no botão abaixo para criar uma senha nova.
                    </td></tr>
                    <tr><td style="padding:24px 0;" align="center">
                        <a href="'.$e($link).'" style="display:inline-block;background:#161616;color:#ffffff;text-decoration:none;font-weight:bold;padding:14px 28px;border-radius:30px;">Criar nova senha</a>
                    </td></tr>
                    <tr><td style="font-size:13px;line-height:1.6;color:#666;">
                        O link vale por '.PasswordReset::MINUTES.' minutos e só pode ser usado uma vez.<br>
                        Se não foi você que pediu, ignore este e-mail: sua senha continua a mesma.<br><br>
                        Se o botão não funcionar, copie este endereço no navegador:<br>
                        <span style="word-break:break-all;color:#444;">'.$e($link).'</span>
                    </td></tr>
                </table>
                </td></tr></table>
            </body></html>';
        }

        private function emailText($name, $link){
            $first = explode(" ", trim($name))[0];

            return "Olá, ".$first."!\n\n"
                ."Recebemos um pedido para redefinir a senha da sua conta no ".APP_NAME.".\n"
                ."Para criar uma senha nova, abra o link abaixo:\n\n".$link."\n\n"
                ."O link vale por ".PasswordReset::MINUTES." minutos e só pode ser usado uma vez.\n"
                ."Se não foi você que pediu, ignore este e-mail: sua senha continua a mesma.";
        }

        private function flash($status, $text, $location){
            $_SESSION['message'] = ["status" => $status, "text" => $text];
            header("Location: ".$location);
            exit();
        }
    }
?>
