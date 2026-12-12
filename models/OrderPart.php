<?php

    // Peças do estoque usadas em uma ordem de serviço
    class OrderPart extends Model{

        private $table = "order_parts";

        // Resultado dos avisos de WhatsApp para as lojas parceiras (a tela mostra para quem salvou)
        public static $partnerNotices = [];

        public function getByOrder($order_id){
            $response = [];

            $sql = $this->connect->prepare("
                SELECT ".$this->table.".*, stock.quantity AS available
                FROM ".$this->table."
                LEFT JOIN stock ON ".$this->table.".stock_id = stock.id
                WHERE order_id = :order_id
                ORDER BY ".$this->table.".id
            ");
            $sql->bindValue(":order_id", $order_id);
            $sql->execute();

            if($sql->rowCount() > 0){
                $response = $sql->fetchAll();
            }

            return $response;
        }

        // Troca as peças da O.S pelas enviadas no formulário.
        // O custo vem do estoque (valor unitário), nunca do navegador.
        // $extra: peças que não estão no estoque (stock_id = 0), com custo informado no formulário
        // $partnerParts: [stock_id => quantidade] de peças do estoque de parceiros (conferidas pela parceria)
        public function replace($order_id, $parts, $extra = [], $partnerParts = []){
            $response = false;

            // Guarda as peças atuais para não perder o custo de itens que foram apagados do estoque
            $previous = [];
            $previousPartner = [];
            foreach($this->getByOrder($order_id) as $part){
                if($part['stock_id'] > 0 && empty($part['partner_store'])){
                    $previous[$part['stock_id']] = $part;
                }elseif($part['stock_id'] > 0){
                    $previousPartner[$part['stock_id']] = $part;
                }
            }

            // Peças de parceiros: só entram se a parceria ainda permitir (ou se já estavam na O.S)
            $partnership = empty($partnerParts) ? null : new Partnership();
            $partnerRows = [];
            foreach($partnerParts as $stock_id => $quantity){
                $item = $partnership->usableItem($_SESSION['id'], $stock_id, false);
                if($item){
                    $partnerRows[] = ["stock_id" => (int) $stock_id, "description" => $item['description']." (estoque de ".$item['partner_name'].")", "quantity" => $quantity, "cost" => (float) $item['price'], "partner_store" => $item['owner_store'], "partnership_id" => $item['partnership_id'], "branch_name" => $item['branch_name'], "branch_phone" => $item['branch_phone']];
                }elseif(isset($previousPartner[$stock_id])){
                    $old = $previousPartner[$stock_id];
                    $partnerRows[] = ["stock_id" => (int) $stock_id, "description" => $old['description'], "quantity" => $quantity, "cost" => (float) $old['cost'], "partner_store" => $old['partner_store'], "partnership_id" => $old['partnership_id']];
                }
            }

            try{
                $this->connect->beginTransaction();

                $sql = $this->connect->prepare("DELETE FROM ".$this->table." WHERE order_id = :order_id");
                $sql->bindValue(":order_id", $order_id);
                $sql->execute();

                $insert = $this->connect->prepare("INSERT INTO ".$this->table." (order_id, stock_id, description, quantity, cost) VALUES (:order_id, :stock_id, :description, :quantity, :cost)");

                foreach($parts as $stock_id => $quantity){
                    $item = $this->getStockItem($stock_id);

                    if(!empty($item)){
                        $description = $item['description'];
                        $cost = $item['price'];
                    }elseif(isset($previous[$stock_id])){
                        $description = $previous[$stock_id]['description'];
                        $cost = $previous[$stock_id]['cost'];
                    }else{
                        continue;
                    }

                    $insert->bindValue(":order_id", $order_id);
                    $insert->bindValue(":stock_id", $stock_id);
                    $insert->bindValue(":description", $description);
                    $insert->bindValue(":quantity", $quantity);
                    $insert->bindValue(":cost", $cost);
                    $insert->execute();
                }

                $insertPartner = $this->connect->prepare("INSERT INTO ".$this->table." (order_id, stock_id, description, quantity, cost, partner_store, partnership_id) VALUES (:order_id, :stock_id, :description, :quantity, :cost, :ps, :pid)");
                foreach($partnerRows as $row){
                    $insertPartner->execute([":order_id" => $order_id, ":stock_id" => $row['stock_id'], ":description" => mb_substr($row['description'], 0, 255), ":quantity" => $row['quantity'], ":cost" => $row['cost'], ":ps" => $row['partner_store'], ":pid" => $row['partnership_id']]);
                }

                foreach($extra as $part){
                    $insert->bindValue(":order_id", $order_id);
                    $insert->bindValue(":stock_id", 0);
                    $insert->bindValue(":description", $part['description']);
                    $insert->bindValue(":quantity", $part['quantity']);
                    $insert->bindValue(":cost", $part['cost']);
                    $insert->execute();
                }

                $this->connect->commit();
                $response = true;
            }catch(PDOException $e){
                $this->connect->rollBack();
            }

            // Peça de parceiro nova (ou quantidade maior): avisa a empresa dona que a peça está reservada.
            // Peça tirada da O.S (ou quantidade menor): avisa que a reserva foi cancelada.
            if($response && ($partnerRows || $previousPartner)){
                $reserved = [];
                $released = [];
                $now = [];
                foreach($partnerRows as $row){
                    $now[$row['stock_id']] = $row;
                    $before = isset($previousPartner[$row['stock_id']]) ? (int) $previousPartner[$row['stock_id']]['quantity'] : 0;
                    $diff = (int) $row['quantity'] - $before;
                    $line = ["description" => $row['description'], "price" => $row['cost'], "branch_name" => $row['branch_name'] ?? "", "branch_phone" => $row['branch_phone'] ?? ""];
                    if($diff > 0){
                        $reserved[$row['partner_store']][] = ["quantity" => $diff] + $line;
                    }elseif($diff < 0){
                        $released[$row['partner_store']][] = ["quantity" => -$diff] + $line;
                    }
                }
                foreach($previousPartner as $stock_id => $old){
                    if(!isset($now[$stock_id])){
                        $released[$old['partner_store']][] = ["quantity" => (int) $old['quantity'], "description" => $old['description'], "price" => $old['cost']];
                    }
                }
                foreach($reserved as $owner => $items){
                    self::$partnerNotices[] = Partnership::notifyOwner($owner, $_SESSION['id'], $order_id, $items, "reserva");
                }
                foreach($released as $owner => $items){
                    self::$partnerNotices[] = Partnership::notifyOwner($owner, $_SESSION['id'], $order_id, $items, "liberada");
                }
            }

            return $response;
        }

        // Dá baixa das peças no estoque ao concluir a O.S.
        // Retorna true, ou o nome da peça que não tem quantidade suficiente.
        public function consumeStock($order_id){
            $parts = $this->getByOrder($order_id);

            if(empty($parts)){
                return true;
            }

            // Peça de parceiro: a parceria ainda precisa permitir o uso
            $partnership = null;
            foreach($parts as $part){
                if($part['stock_id'] != 0 && !empty($part['partner_store'])){
                    $partnership = $partnership ?: new Partnership();
                    if(!$partnership->usableItem($_SESSION['id'], $part['stock_id'], false)){
                        return $part['description']." (a parceria não permite mais usar esta peça)";
                    }
                }
            }

            try{
                $this->connect->beginTransaction();

                $sql = $this->connect->prepare("UPDATE stock SET quantity = quantity - :quantity WHERE id = :id AND quantity >= :minimum");

                foreach($parts as $part){
                    // Peça fora do estoque (comprada à parte): não tem o que baixar
                    if($part['stock_id'] == 0){
                        continue;
                    }

                    $sql->bindValue(":quantity", $part['quantity'], PDO::PARAM_INT);
                    $sql->bindValue(":minimum", $part['quantity'], PDO::PARAM_INT);
                    $sql->bindValue(":id", $part['stock_id']);
                    $sql->execute();

                    if($sql->rowCount() == 0){
                        $this->connect->rollBack();
                        return $part['description'];
                    }
                }

                $this->connect->commit();
            }catch(PDOException $e){
                $this->connect->rollBack();
                return "erro ao atualizar o estoque";
            }

            $myName = Setting::get("store_name") ?: "Empresa parceira";
            $partnerUsed = [];
            foreach($parts as $part){
                if($part['stock_id'] == 0) continue;

                if(!empty($part['partner_store'])){
                    // Baixa no estoque do parceiro: fica no histórico da peça na loja dona
                    StockMovement::log($part['stock_id'], "uso_parceiro", -(int) $part['quantity'], "O.S #".(int) $order_id, "Usada por ".$myName, null, (int) $part['partner_store']);
                    $partnerUsed[(int) $part['partner_store']][] = $part + ["price" => $part['cost']];
                }else{
                    StockMovement::log($part['stock_id'], "uso_os", -(int) $part['quantity'], "O.S #".(int) $order_id);
                }
            }

            // Peça do parceiro funciona como uma compra: conta a pagar para mim e conta a receber para ele
            foreach($partnerUsed as $owner => $items){
                $total = array_sum(array_map(function($item){ return (float) $item['cost'] * (int) $item['quantity']; }, $items));
                $ownerName = Setting::get("store_name", $owner) ?: "parceiro";
                if($total > 0){
                    try{
                        (new CashFlow($_SESSION['id']))->add([
                            "kind" => "saida", "category" => "pecas", "amount" => round($total, 2), "due_date" => date("Y-m-d"), "paid_at" => null, "method" => "",
                            "description" => "Peças de ".$ownerName." (parceiro) · O.S #".(int) $order_id, "branch_id" => Branch::current() ?: null
                        ]);
                        (new CashFlow($owner))->add([
                            "kind" => "entrada", "category" => "venda", "amount" => round($total, 2), "due_date" => date("Y-m-d"), "paid_at" => null, "method" => "",
                            "description" => "Peças vendidas para ".$myName." · O.S #".(int) $order_id, "branch_id" => null
                        ]);
                    }catch(Throwable $e){
                        error_log("Lançamento da peça do parceiro: ".$e->getMessage());
                    }
                }
                self::$partnerNotices[] = Partnership::notifyOwner($owner, $_SESSION['id'], $order_id, $items, "baixa");
            }

            return true;
        }

        // O.S cancelada: as peças de parceiros voltam a ficar livres (avisa cada empresa dona)
        public function releasePartnerParts($order_id){
            $byOwner = [];
            foreach($this->getByOrder($order_id) as $part){
                if($part['stock_id'] > 0 && !empty($part['partner_store'])){
                    $byOwner[(int) $part['partner_store']][] = ["quantity" => (int) $part['quantity'], "description" => $part['description'], "price" => $part['cost']];
                }
            }
            foreach($byOwner as $owner => $items){
                self::$partnerNotices[] = Partnership::notifyOwner($owner, $_SESSION['id'], $order_id, $items, "liberada");
            }
        }

        private function getStockItem($stock_id){
            $sql = $this->connect->prepare("
                SELECT stock.price, CONCAT_WS(' - ', CONCAT_WS(' ', categories.category, products.product), brands.brand) AS description
                FROM stock
                LEFT JOIN categories ON stock.category = categories.id
                LEFT JOIN products ON stock.product = products.id
                LEFT JOIN brands ON stock.brand = brands.id
                WHERE stock.id = :id AND stock.user_created = :user_created
            ");
            $sql->bindValue(":id", $stock_id);
            $sql->bindValue(":user_created", $_SESSION['id']);
            $sql->execute();

            return $sql->fetch();
        }
    }
