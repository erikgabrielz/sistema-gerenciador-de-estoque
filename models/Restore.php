<?php

    // Restaura o arquivo .json de "Exportar dados" da loja (Configurações > Backup).
    // Substitui os dados atuais da loja pelos do arquivo. Os registros ganham ids novos e
    // todas as ligações (cliente da O.S, peça do estoque, caixa do pagamento...) são refeitas.
    class Restore extends Model{

        private $store;
        private $columns = [];
        private $maps = [];
        private $counts = [];
        private $warnings = [];

        // Configurações que não voltam do arquivo (são da conta atual)
        const SKIP_SETTINGS = ["partner_code", "smtp_pass"];

        // Lê e confere o arquivo antes de restaurar (mostrado na tela de confirmação)
        public static function inspect($json){
            $data = json_decode($json, true);

            if(!is_array($data) || !isset($data['sistema'], $data['gerado_em'], $data['clientes'], $data['ordens_de_servico'], $data['estoque'])){
                throw new RuntimeException("Este arquivo não é um backup de dados da loja do ".APP_NAME.".");
            }

            $count = function($key) use ($data){
                return isset($data[$key]) && is_array($data[$key]) ? count($data[$key]) : 0;
            };

            return [
                "data" => $data,
                "loja" => isset($data['conta'][0]['name']) ? $data['conta'][0]['name'] : "",
                "loja_id" => isset($data['conta'][0]['id']) ? (int) $data['conta'][0]['id'] : 0,
                "gerado_em" => $data['gerado_em'],
                "resumo" => [
                    "Clientes" => $count("clientes"),
                    "Ordens de serviço" => $count("ordens_de_servico"),
                    "Itens do estoque" => $count("estoque"),
                    "Vendas no PDV" => $count("vendas_pdv"),
                    "Pagamentos" => $count("pagamentos"),
                    "Caixas" => $count("caixas"),
                    "Lançamentos do fluxo de caixa" => $count("fluxo_de_caixa"),
                    "Compras" => $count("compras"),
                    "Filiais" => $count("filiais")
                ]
            ];
        }

        public function passwordOk($userId, $password){
            $hash = $this->query("SELECT password FROM users WHERE id = :id", [":id" => (int) $userId])->fetchColumn();
            return $hash && $password !== "" && (password_verify($password, $hash) || password_verify(addslashes($password), $hash));
        }

        public function run(array $data, $store){
            $this->store = (int) $store;

            // Garante que todas as tabelas existam
            new Order(); new Client(); new Stock(); new PosSale(); new StockPurchase(); new CashSession(); new CashFlow(); new Branch(); new StockMovement();

            // Matriz criada antes (usa outra conexão)
            $this->maps['branch_main'] = (new Branch())->ensureMain($this->store);

            $this->connect->exec("SET FOREIGN_KEY_CHECKS = 0");
            $this->connect->beginTransaction();

            try{
                $this->mapUsers($data);
                $this->mapCatalog($data);
                $this->mapBranches($data);
                $this->clear();
                $this->restoreAll($data);
                $this->connect->commit();
            }catch(Throwable $e){
                if($this->connect->inTransaction()){
                    $this->connect->rollBack();
                }
                $this->connect->exec("SET FOREIGN_KEY_CHECKS = 1");
                throw $e;
            }

            $this->connect->exec("SET FOREIGN_KEY_CHECKS = 1");

            foreach($this->skipped as $label => $n){
                $this->warnings[] = $label.": ".$n." registro(s) ficaram de fora porque eram de algo que já tinha sido apagado antes do backup (por exemplo, pagamento de uma O.S excluída).";
            }
            return ["counts" => array_filter($this->counts), "warnings" => array_values(array_unique($this->warnings))];
        }

        // ---------- Mapas de ids antigos => novos ----------

        private function map($name, $old){
            if($old === null || $old === "" || !isset($this->maps[$name][(string) $old])){
                return null;
            }
            return $this->maps[$name][(string) $old];
        }

        private function query($sql, $params = []){
            $query = $this->connect->prepare($sql);
            $query->execute($params);
            return $query;
        }

        // Pessoas: dono antigo => loja atual; equipe pelo login ou e-mail; quem não existe mais => dono
        private function mapUsers($data){
            foreach(isset($data['conta']) ? $data['conta'] : [] as $user){
                $this->maps['user'][(string) $user['id']] = $this->store;
            }

            $team = $this->query("SELECT id, user, email FROM users WHERE store_id = :store", [":store" => $this->store])->fetchAll();

            foreach(isset($data['equipe']) ? $data['equipe'] : [] as $member){
                $found = $this->store;
                foreach($team as $current){
                    if(strcasecmp($current['user'], (string) $member['user']) === 0 || ($member['email'] !== "" && strcasecmp($current['email'], (string) $member['email']) === 0)){
                        $found = (int) $current['id'];
                        break;
                    }
                }

                if($found === $this->store){
                    $this->warnings[] = "Membros da equipe que não existem mais nesta loja ficaram com o nome do dono nos registros (cadastre a pessoa de novo em Equipe, se precisar).";
                }

                $this->maps['user'][(string) $member['id']] = $found;
            }
        }

        private function user($old){
            $id = $this->map("user", $old);
            return $id === null ? $this->store : $id;
        }

        // Marcas, categorias, modelos...: usa o item com o mesmo nome; se não existir, cria como item da loja
        private function mapCatalog($data){
            foreach(Catalog::TABLES as $table => $column){
                $existing = [];
                foreach($this->query("SELECT id, `".$column."` AS name, owner FROM `".$table."` WHERE owner IS NULL OR owner = :store ORDER BY owner IS NULL DESC, id", [":store" => $this->store])->fetchAll() as $row){
                    $key = mb_strtolower(trim($row['name']));
                    if(!isset($existing[$key])){
                        $existing[$key] = (int) $row['id'];
                    }
                }

                foreach(isset($data["cadastros_".$table]) ? $data["cadastros_".$table] : [] as $item){
                    $key = mb_strtolower(trim((string) $item['nome']));

                    if($key === ""){
                        continue;
                    }

                    if(!isset($existing[$key])){
                        $this->query("INSERT INTO `".$table."` (`".$column."`, owner, active) VALUES (:name, :store, 1)", [":name" => trim($item['nome']), ":store" => $this->store]);
                        $existing[$key] = (int) $this->connect->lastInsertId();
                        $this->counts['Cadastros (marcas, modelos...)'] = (isset($this->counts['Cadastros (marcas, modelos...)']) ? $this->counts['Cadastros (marcas, modelos...)'] : 0) + 1;
                    }

                    $this->maps[$table][(string) $item['id']] = $existing[$key];
                }
            }
        }

        // Filiais: a matriz do arquivo vira a matriz atual; as outras pelo nome, ou são criadas
        private function mapBranches($data){
            $current = $this->query("SELECT id, name, is_main FROM branches WHERE store_id = :store", [":store" => $this->store])->fetchAll();
            $main = $this->maps['branch_main'];

            foreach(isset($data['filiais']) ? $data['filiais'] : [] as $branch){
                $found = null;

                if(!empty($branch['is_main'])){
                    $found = $main;
                }else{
                    foreach($current as $row){
                        if(!$row['is_main'] && strcasecmp(trim($row['name']), trim($branch['name'])) === 0){
                            $found = (int) $row['id'];
                        }
                    }
                }

                if($found === null){
                    $found = $this->insert("branches", $branch, ["store_id" => $this->store, "is_main" => 0]);
                    $this->counts['Filiais criadas'] = (isset($this->counts['Filiais criadas']) ? $this->counts['Filiais criadas'] : 0) + 1;
                }

                $this->maps['branch'][(string) $branch['id']] = $found;
            }
        }

        // Peça avulsa (sem item do estoque) fica com 0, como no sistema
        private function stockRef($old){
            $id = $this->map("stock", $old);
            return $id === null ? 0 : $id;
        }

        private function branch($old){
            $id = $this->map("branch", $old);
            return $id === null ? $this->maps['branch_main'] : $id;
        }

        // ---------- Apaga os dados atuais da loja ----------

        private function clear(){
            $s = [":store" => $this->store];
            $orders = "SELECT id FROM orders WHERE user_created = :store";

            $this->query("DELETE FROM order_parts WHERE order_id IN (".$orders.")", $s);
            $this->query("DELETE FROM order_history WHERE order_id IN (".$orders.")", $s);
            $this->query("DELETE FROM order_photos WHERE order_id IN (".$orders.")", $s);
            $this->query("DELETE FROM order_signatures WHERE order_id IN (".$orders.")", $s);
            $this->query("DELETE FROM whatsapp_log WHERE user_id = :store", $s);
            $this->query("DELETE FROM sales WHERE user_sale = :store", $s);
            $this->query("DELETE i FROM pos_sale_items i INNER JOIN pos_sales v ON v.id = i.sale_id WHERE v.store_id = :store", $s);
            $this->query("DELETE FROM pos_sales WHERE store_id = :store", $s);
            $this->query("DELETE i FROM stock_purchase_items i INNER JOIN stock_purchases p ON p.id = i.purchase_id WHERE p.store_id = :store", $s);
            $this->query("DELETE FROM stock_purchases WHERE store_id = :store", $s);
            $this->query("DELETE i FROM stock_transfer_items i INNER JOIN stock_transfers t ON t.id = i.transfer_id WHERE t.store_id = :store", $s);
            $this->query("DELETE FROM stock_transfers WHERE store_id = :store", $s);
            $this->query("DELETE FROM stock_movements WHERE store_id = :store", $s);
            $this->query("DELETE FROM payments WHERE store_id = :store", $s);
            $this->query("DELETE FROM cash_moves WHERE store_id = :store", $s);
            $this->query("DELETE FROM cash_entries WHERE store_id = :store", $s);
            $this->query("DELETE FROM cash_sessions WHERE store_id = :store", $s);
            $this->query("DELETE FROM orders WHERE user_created = :store", $s);
            $this->query("DELETE FROM stock WHERE user_created = :store", $s);
            $this->query("DELETE FROM clients WHERE user_created = :store", $s);
        }

        // ---------- Grava os dados do arquivo ----------

        private $notNull = [];
        private $skipped = [];

        private function columns($table){
            if(!isset($this->columns[$table])){
                $rows = $this->connect->query("SHOW COLUMNS FROM `".$table."`")->fetchAll();
                $this->columns[$table] = array_column($rows, "Field");
                // Colunas que não aceitam vazio: true = sem valor padrão (o registro não entra), false = tem padrão
                $this->notNull[$table] = [];
                foreach($rows as $c){
                    if($c['Null'] === "NO" && strpos((string) $c['Extra'], "auto_increment") === false){
                        $this->notNull[$table][$c['Field']] = $c['Default'] === null;
                    }
                }
            }
            return $this->columns[$table];
        }

        // Monta os valores só com as colunas que existem nesta versão do banco, sem o id antigo.
        // Devolve null quando falta algo obrigatório (ex.: pagamento de uma O.S que foi apagada).
        private function values($table, array $row, array $set = []){
            $values = [];
            foreach(array_merge($row, $set) as $column => $value){
                if($column !== "id" && in_array($column, $this->columns($table), true)){
                    $values[$column] = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
                }
            }
            foreach($values as $column => $value){
                if($value === null && isset($this->notNull[$table][$column])){
                    if($this->notNull[$table][$column]){
                        return null;
                    }
                    unset($values[$column]); // usa o valor padrão da coluna
                }
            }
            return $values;
        }

        private function insert($table, array $row, array $set = []){
            $values = $this->values($table, $row, $set);
            if($values === null){
                return null;
            }
            $sql = "INSERT INTO `".$table."` (`".implode("`, `", array_keys($values))."`) VALUES (".implode(", ", array_fill(0, count($values), "?")).")";
            $this->query($sql, array_values($values));
            return (int) $this->connect->lastInsertId();
        }

        private function rows($data, $key){
            return isset($data[$key]) && is_array($data[$key]) ? $data[$key] : [];
        }

        private function restoreTable($data, $key, $table, $mapName, $label, callable $set){
            foreach($this->rows($data, $key) as $row){
                $new = $this->insert($table, $row, $set($row));
                if($new === null){
                    // Aponta para algo que não está no arquivo (O.S, venda ou caixa apagados): fica de fora
                    $this->skipped[$label] = (isset($this->skipped[$label]) ? $this->skipped[$label] : 0) + 1;
                    continue;
                }
                if($mapName){
                    $this->maps[$mapName][(string) $row['id']] = $new;
                }
                $this->counts[$label] = (isset($this->counts[$label]) ? $this->counts[$label] : 0) + 1;
            }
        }

        // "PDV #12" => "PDV #<id novo>" nas observações da movimentação do estoque
        private function ref($ref){
            return preg_replace_callback('/^(PDV|Compra|Transf\.|O\.S) #(\d+)/u', function($m){
                $maps = ["PDV" => "pos", "Compra" => "purchase", "Transf." => "transfer", "O.S" => "order"];
                $id = $this->map($maps[$m[1]], $m[2]);
                return $m[1]." #".($id === null ? $m[2] : $id);
            }, (string) $ref);
        }

        private function restoreAll($data){
            $store = $this->store;

            $this->restoreTable($data, "clientes", "clients", "client", "Clientes", function($r) use ($store){
                return ["user_created" => $store];
            });

            $this->restoreTable($data, "estoque", "stock", "stock", "Itens do estoque", function($r) use ($store){
                return [
                    "brand" => $this->map("brands", $r['brand']), "category" => $this->map("categories", $r['category']),
                    "product" => $this->map("products", $r['product']), "supplier" => $this->map("suppliers", $r['supplier']),
                    "type" => $this->map("types", $r['type']), "extra" => $this->map("extras", isset($r['extra']) ? $r['extra'] : null),
                    "user_created" => $store, "branch_id" => $this->branch(isset($r['branch_id']) ? $r['branch_id'] : null)
                ];
            });

            $codes = $this->connect->prepare("SELECT COUNT(*) FROM orders WHERE tracking_code = :code");
            $this->restoreTable($data, "ordens_de_servico", "orders", "order", "Ordens de serviço", function($r) use ($store, $codes){
                // Código de acompanhamento já usado por outra loja: o sistema gera outro
                $code = isset($r['tracking_code']) ? (string) $r['tracking_code'] : "";
                if($code !== ""){
                    $codes->execute([":code" => $code]);
                    if($codes->fetchColumn() > 0){
                        $code = "";
                    }
                }

                return [
                    "tracking_code" => $code, "client" => $this->map("client", $r['client']), "product" => $this->map("products", $r['product']),
                    "user_created" => $store, "technician" => isset($r['technician']) ? $this->user($r['technician']) : $store,
                    "created_by" => isset($r['created_by']) ? $this->user($r['created_by']) : $store,
                    "warranty_of" => null, "branch_id" => $this->branch(isset($r['branch_id']) ? $r['branch_id'] : null)
                ];
            });

            // Garantia aponta para outra O.S: liga depois que todas existem
            foreach($this->rows($data, "ordens_de_servico") as $r){
                if(!empty($r['warranty_of']) && $this->map("order", $r['warranty_of'])){
                    $this->query("UPDATE orders SET warranty_of = :of WHERE id = :id", [":of" => $this->map("order", $r['warranty_of']), ":id" => $this->map("order", $r['id'])]);
                }
            }

            $this->restoreTable($data, "pecas_das_os", "order_parts", null, "Peças das O.S", function($r){
                return ["order_id" => $this->map("order", $r['order_id']), "stock_id" => $this->stockRef($r['stock_id'])];
            });
            $this->restoreTable($data, "historico_das_os", "order_history", null, "Histórico das O.S", function($r){
                return ["order_id" => $this->map("order", $r['order_id'])];
            });
            $this->restoreTable($data, "fotos_das_os", "order_photos", null, "Fotos das O.S", function($r){
                return ["order_id" => $this->map("order", $r['order_id'])];
            });
            $this->restoreTable($data, "assinaturas", "order_signatures", null, "Assinaturas das O.S", function($r){
                if(empty($r['image'])){
                    $this->warnings[] = "Este arquivo é antigo e não traz a imagem das assinaturas digitais: ficaram nome, documento e data.";
                }
                return ["order_id" => $this->map("order", $r['order_id']), "image" => isset($r['image']) ? (string) $r['image'] : ""];
            });

            $this->restoreTable($data, "caixas", "cash_sessions", "session", "Caixas", function($r) use ($store){
                return ["store_id" => $store, "opened_by" => $this->user($r['opened_by']), "closed_by" => $r['closed_by'] === null ? null : $this->user($r['closed_by']), "branch_id" => $this->branch($r['branch_id'])];
            });
            $this->restoreTable($data, "sangrias_e_suprimentos", "cash_moves", null, "Sangrias e suprimentos", function($r) use ($store){
                return ["store_id" => $store, "session_id" => $this->map("session", $r['session_id']), "user_id" => $this->user($r['user_id'])];
            });
            $this->restoreTable($data, "fluxo_de_caixa", "cash_entries", "entry", "Lançamentos do fluxo de caixa", function($r) use ($store){
                return ["store_id" => $store, "session_id" => $this->map("session", $r['session_id']), "created_by" => $this->user($r['created_by']), "branch_id" => $this->branch($r['branch_id'])];
            });

            $this->restoreTable($data, "vendas_pdv", "pos_sales", "pos", "Vendas no PDV", function($r) use ($store){
                return [
                    "store_id" => $store, "client_id" => $this->map("client", $r['client_id']), "user_id" => $this->user($r['user_id']),
                    "session_id" => $this->map("session", $r['session_id']), "canceled_by" => $r['canceled_by'] === null ? null : $this->user($r['canceled_by']),
                    "branch_id" => $this->branch($r['branch_id'])
                ];
            });
            $this->restoreTable($data, "itens_vendas_pdv", "pos_sale_items", null, "Itens vendidos no PDV", function($r){
                return ["sale_id" => $this->map("pos", $r['sale_id']), "stock_id" => $this->stockRef($r['stock_id'])];
            });

            $this->restoreTable($data, "pagamentos", "payments", null, "Pagamentos", function($r) use ($store){
                return [
                    "store_id" => $store, "source_id" => $this->map($r['source'] === "pdv" ? "pos" : "order", $r['source_id']),
                    "session_id" => $this->map("session", $r['session_id']), "user_id" => $this->user($r['user_id']),
                    "canceled_by" => $r['canceled_by'] === null ? null : $this->user($r['canceled_by']), "branch_id" => $this->branch($r['branch_id'])
                ];
            });

            $this->restoreTable($data, "compras", "stock_purchases", "purchase", "Compras", function($r) use ($store){
                return [
                    "store_id" => $store, "supplier_id" => $this->map("suppliers", $r['supplier_id']), "cash_entry_id" => $this->map("entry", $r['cash_entry_id']),
                    "user_id" => $this->user($r['user_id']), "branch_id" => $this->branch($r['branch_id'])
                ];
            });
            $this->restoreTable($data, "itens_compras", "stock_purchase_items", null, "Itens das compras", function($r){
                return ["purchase_id" => $this->map("purchase", $r['purchase_id']), "stock_id" => $this->stockRef($r['stock_id'])];
            });

            $this->restoreTable($data, "transferencias", "stock_transfers", "transfer", "Transferências entre filiais", function($r) use ($store){
                return ["store_id" => $store, "from_branch" => $this->branch($r['from_branch']), "to_branch" => $this->branch($r['to_branch']), "user_id" => $this->user($r['user_id'])];
            });
            $this->restoreTable($data, "itens_transferencias", "stock_transfer_items", null, "Itens transferidos", function($r){
                return ["transfer_id" => $this->map("transfer", $r['transfer_id']), "from_stock" => $this->stockRef($r['from_stock']), "to_stock" => $this->stockRef($r['to_stock'])];
            });

            $this->restoreTable($data, "movimentacao_estoque", "stock_movements", null, "Movimentações do estoque", function($r) use ($store){
                return ["store_id" => $store, "stock_id" => $this->stockRef($r['stock_id']), "ref" => $this->ref($r['ref']), "user_id" => $this->user($r['user_id']), "branch_id" => $this->branch($r['branch_id'])];
            });

            $this->restoreTable($data, "vendas", "sales", null, "Vendas do estoque", function($r) use ($store){
                return [
                    "user_sale" => $store, "stock_id" => $this->map("stock", isset($r['stock_id']) ? $r['stock_id'] : null),
                    "order_id" => $this->map("order", isset($r['order_id']) ? $r['order_id'] : null), "pos_sale_id" => $this->map("pos", isset($r['pos_sale_id']) ? $r['pos_sale_id'] : null)
                ];
            });

            $this->restoreTable($data, "mensagens_whatsapp", "whatsapp_log", null, "Mensagens do WhatsApp", function($r) use ($store){
                return ["user_id" => $store, "order_id" => $this->map("order", $r['order_id'])];
            });

            // Configurações: grava as do arquivo por cima das atuais
            $setting = $this->connect->prepare("INSERT INTO settings (user_id, name, value) VALUES (:store, :name, :value) ON DUPLICATE KEY UPDATE value = VALUES(value)");
            foreach($this->rows($data, "configuracoes") as $row){
                if(in_array($row['name'], self::SKIP_SETTINGS, true)){
                    continue;
                }
                $setting->execute([":store" => $store, ":name" => $row['name'], ":value" => (string) $row['value']]);
                $this->counts['Configurações'] = (isset($this->counts['Configurações']) ? $this->counts['Configurações'] : 0) + 1;
            }
        }
    }
?>
