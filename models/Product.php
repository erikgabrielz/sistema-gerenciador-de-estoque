<?php

    // Modelo do celular: catálogo padrão + itens da loja (ver models/Catalog.php)
    class Product extends Catalog{
        protected $table = "products";
        protected $col = "product";

        // Itens que a loja pode usar (ou um item pelo id)
        public function getProduct($id = ""){
            return $this->visible($id);
        }
    }
?>
