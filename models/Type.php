<?php

    // Tipo: catálogo padrão + itens da loja (ver models/Catalog.php)
    class Type extends Catalog{
        protected $table = "types";
        protected $col = "type";

        // Itens que a loja pode usar (ou um item pelo id)
        public function getType($id = ""){
            return $this->visible($id);
        }
    }
?>
