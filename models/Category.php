<?php

    // Categoria: catálogo padrão + itens da loja (ver models/Catalog.php)
    class Category extends Catalog{
        protected $table = "categories";
        protected $col = "category";

        // Itens que a loja pode usar (ou um item pelo id)
        public function getCategory($id = ""){
            return $this->visible($id);
        }
    }
?>
