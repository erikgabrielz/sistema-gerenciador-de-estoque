<?php
    class termosController extends Controller{
        public function index(){
            $data = ["title" => "Termos de uso - ".APP_NAME, "heading" => "Termos de uso", "sections" => Legal::terms()];
            $this->loadView("legal/page", $data);
        }
    }
?>
