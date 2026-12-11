<?php
    class System{
        public function run(){
            $url = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : "/", PHP_URL_PATH);
            $url = is_string($url) ? $url : "/";
            if($url === "" || $url === "/" || $url === "/index.php"){
                foreach(["PATH_INFO", "ORIG_PATH_INFO", "PHP_SELF"] as $pathKey){
                    if(empty($_SERVER[$pathKey])){
                        continue;
                    }

                    $pathInfo = parse_url($_SERVER[$pathKey], PHP_URL_PATH);
                    if(!is_string($pathInfo)){
                        continue;
                    }

                    $pathInfo = preg_replace("#^/index\\.php(?:/|$)#", "/", $pathInfo);
                    if(trim($pathInfo, "/") !== ""){
                        $url = $pathInfo;
                        break;
                    }
                }
            }
            $url = preg_replace("#^/index\\.php(?:/|$)#", "/", $url);
            $url = trim($url, "/");

            $params = array();
            
            if($url !== ""){
                $url = explode("/", $url);
                
                if(class_exists($url[0]."Controller")){
                    $currentController = $url[0]."Controller";
                    array_shift($url);
                    
                    if(isset($url) && !empty($url[0]) && method_exists($currentController, $url[0])){
                        $currentAction = $url[0];
                        array_shift($url);
                    }else{
                        $currentAction = "index";
                    }
                    
                    if(count($url) > 0){
                        $params = $url;
                    }
                }else{
                    $currentController = "erroController";
                    $currentAction = "index";
                }
            }else{
                $currentController = "homeController";
                $currentAction = "index";
            }
            
            $c = new $currentController();
            call_user_func_array(array($c, $currentAction), $params);
        }
    }
?>