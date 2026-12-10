<?php

    // Fotos do aparelho tiradas na entrada da O.S
    class OrderPhoto extends Model{

        private $table = "order_photos";
        private $folder = "assets/uploads/orders";

        public function getByOrder($order_id){
            $sql = $this->connect->prepare("SELECT * FROM ".$this->table." WHERE order_id = :order_id ORDER BY id");
            $sql->bindValue(":order_id", $order_id);
            $sql->execute();

            return $sql->fetchAll();
        }

        public function countByOrder($order_id){
            $sql = $this->connect->prepare("SELECT COUNT(*) AS total FROM ".$this->table." WHERE order_id = :order_id");
            $sql->bindValue(":order_id", $order_id);
            $sql->execute();

            return (int) $sql->fetch()['total'];
        }

        // Salva as fotos enviadas no campo "photos[]". Retorna quantas foram salvas.
        public function upload($order_id, $files){
            if(empty($files) || !isset($files['tmp_name']) || !is_array($files['tmp_name'])){
                return 0;
            }

            if(!is_dir($this->folder)){
                mkdir($this->folder, 0755, true);
            }

            $types = ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp"];
            $saved = 0;

            // No máximo 12 fotos por O.S
            $limit = 12 - $this->countByOrder($order_id);

            foreach($files['tmp_name'] as $i => $tmp){
                if($saved >= $limit){
                    break;
                }

                if($files['error'][$i] !== UPLOAD_ERR_OK || $files['size'][$i] > 8 * 1024 * 1024){
                    continue;
                }

                // Confere se é imagem de verdade (não confia na extensão enviada)
                $info = @getimagesize($tmp);
                if($info === false || !isset($types[$info['mime']])){
                    continue;
                }

                $file = $this->folder."/os".$order_id."-".bin2hex(random_bytes(8)).".".$types[$info['mime']];

                if(move_uploaded_file($tmp, $file)){
                    $sql = $this->connect->prepare("INSERT INTO ".$this->table." (order_id, file) VALUES (:order_id, :file)");
                    $sql->bindValue(":order_id", $order_id);
                    $sql->bindValue(":file", $file);
                    $sql->execute();
                    $saved++;
                }
            }

            return $saved;
        }

        // Remove as fotos marcadas na edição (só as que pertencem à O.S)
        public function deleteMany($order_id, $ids){
            foreach($ids as $id){
                $sql = $this->connect->prepare("SELECT file FROM ".$this->table." WHERE id = :id AND order_id = :order_id");
                $sql->bindValue(":id", (int) $id);
                $sql->bindValue(":order_id", $order_id);
                $sql->execute();
                $photo = $sql->fetch();

                if($photo){
                    if(file_exists($photo['file'])){
                        unlink($photo['file']);
                    }

                    $sql = $this->connect->prepare("DELETE FROM ".$this->table." WHERE id = :id");
                    $sql->bindValue(":id", (int) $id);
                    $sql->execute();
                }
            }
        }

        public function deleteByOrder($order_id){
            $ids = array_column($this->getByOrder($order_id), "id");
            $this->deleteMany($order_id, $ids);
        }
    }
