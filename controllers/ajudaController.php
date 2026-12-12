<?php
    // Manual de uso: página pública (não precisa entrar), para tirar dúvidas a qualquer momento
    class ajudaController extends Controller{
        public function index(){
            $data = [
                "title" => "Manual de uso - ".APP_NAME,
                "logged" => $this->validLogin()
            ];
            $this->loadView("help/manual", $data);
        }
    }
?>
