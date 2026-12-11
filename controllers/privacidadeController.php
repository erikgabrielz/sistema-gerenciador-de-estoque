<?php
    class privacidadeController extends Controller{
        public function index(){
            $data = ["title" => "Política de privacidade - ".APP_NAME, "heading" => "Política de privacidade", "sections" => Legal::privacy()];
            $this->loadView("legal/page", $data);
        }
    }
?>
