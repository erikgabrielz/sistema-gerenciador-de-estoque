<?php

    // Adicionais: catálogo padrão + itens da loja (ver models/Catalog.php)
    class Extra extends Catalog{
        protected $table = "extras";
        protected $col = "extra";

        // Itens que a loja pode usar (ou um item pelo id)
        public function getExtra($id = ""){
            return $this->visible($id);
        }
    }
?>
