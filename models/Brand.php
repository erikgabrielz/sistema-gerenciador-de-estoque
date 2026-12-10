<?php

    // Marca: catálogo padrão + itens da loja (ver models/Catalog.php)
    class Brand extends Catalog{
        protected $table = "brands";
        protected $col = "brand";

        // Itens que a loja pode usar (ou um item pelo id)
        public function getBrand($id = ""){
            return $this->visible($id);
        }
    }
?>
