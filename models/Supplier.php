<?php

    // Fornecedor: catálogo padrão + itens da loja (ver models/Catalog.php)
    class Supplier extends Catalog{
        protected $table = "suppliers";
        protected $col = "supplier";

        // Itens que a loja pode usar (ou um item pelo id)
        public function getSupplier($id = ""){
            return $this->visible($id);
        }
    }
?>
