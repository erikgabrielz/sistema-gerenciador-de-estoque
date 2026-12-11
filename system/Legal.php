<?php
    // Termos de uso e política de privacidade (LGPD). Mude VERSION quando alterar o texto:
    // o sistema guarda qual versão cada loja aceitou no cadastro.
    class Legal{

        const VERSION = "2026-12";

        public static function company(){
            $name = Setting::get("saas_company_name", 0) ?: APP_NAME;
            return [
                "name" => $name,
                "doc" => Setting::get("saas_company_doc", 0),
                "email" => Setting::get("saas_company_email", 0),
                "city" => Setting::get("saas_company_city", 0)
            ];
        }

        // [título, [parágrafos]] — {empresa}, {doc}, {email}, {cidade}, {sistema} são trocados
        public static function terms(){
            return [
                ["1. O que é o serviço", ["O {sistema} é um sistema online para assistências técnicas organizarem ordens de serviço, clientes, estoque, vendas e financeiro. É oferecido por {empresa}{doc} à loja que cria a conta (\"Loja\")."]],
                ["2. Conta e acesso", ["A Loja é responsável pelos dados informados no cadastro, por guardar as senhas da sua equipe e por tudo que for feito com os usuários dela. Avise imediatamente se suspeitar de uso indevido.", "Cada pessoa da equipe deve ter o próprio usuário. Não compartilhe senhas."]],
                ["3. Plano grátis, módulos e pagamento", ["O uso de ordens de serviço, clientes, equipe e cadastros é gratuito. Os módulos opcionais têm taxa de ativação (cobrada uma vez) e mensalidade, somadas em uma fatura mensal, com os valores mostrados em Configurações > Plano e módulos no momento da contratação.", "Lojas novas têm um período de teste dos módulos. Ao fim do teste, o módulo deixa de funcionar até ser contratado.", "Se uma fatura ficar em aberto depois do vencimento e da tolerância, os módulos pagos são suspensos até o pagamento. Os dados da Loja não são apagados por atraso.", "Os preços podem mudar com aviso prévio de 30 dias. A Loja pode cancelar um módulo quando quiser; o cancelamento vale para as próximas faturas."]],
                ["4. Dados dos clientes da Loja", ["A Loja é a controladora dos dados pessoais dos seus clientes (nome, CPF, telefone, endereço, aparelhos, assinaturas) e decide o que cadastrar. {empresa} atua como operadora: só trata esses dados para prestar o serviço, conforme a Política de Privacidade e a Lei 13.709/2018 (LGPD).", "A Loja deve ter base legal para cadastrar os clientes (por exemplo, execução do serviço contratado pelo cliente) e informar a eles como os dados são usados."]],
                ["5. Uso correto", ["É proibido usar o sistema para atividades ilegais, enviar mensagens em massa não solicitadas (spam) pelo WhatsApp, tentar acessar dados de outras lojas ou prejudicar o funcionamento do serviço. Nesses casos a conta pode ser suspensa."]],
                ["6. WhatsApp", ["O envio automático usa o número de WhatsApp da própria Loja, conectado por QR code. A Loja é responsável pelas mensagens enviadas e por seguir as regras do WhatsApp. Bloqueios do número pelo WhatsApp não são responsabilidade de {empresa}."]],
                ["7. Disponibilidade e backups", ["Fazemos o possível para manter o sistema no ar e fazemos cópias de segurança periódicas, mas podem ocorrer interrupções para manutenção ou por falhas de terceiros (internet, hospedagem). A Loja pode exportar seus dados a qualquer momento em Configurações > Backup."]],
                ["8. Responsabilidade", ["O sistema é uma ferramenta de gestão. Decisões da Loja (preços, garantias, cobranças, emissão de documentos fiscais) são de responsabilidade dela. O recibo do PDV não substitui nota fiscal."]],
                ["9. Encerramento", ["A Loja pode encerrar a conta pedindo pelo e-mail {email}. Antes, recomendamos exportar os dados. Após o encerramento, os dados são apagados em até 90 dias, salvo o que a lei obrigar a guardar."]],
                ["10. Foro", ["Fica eleito o foro da comarca de {cidade} para resolver questões sobre estes termos, salvo direito do consumidor de escolher o próprio domicílio."]]
            ];
        }

        public static function privacy(){
            return [
                ["1. Quem somos", ["{empresa}{doc} oferece o {sistema}. Contato sobre privacidade: {email}."]],
                ["2. Que dados tratamos", ["Da Loja e da equipe: nome, e-mail, usuário, senha (guardada criptografada, nunca em texto), telefone, IP e data de acesso, registro de atividades no sistema.", "Dos clientes da Loja, cadastrados por ela: nome, CPF, telefone, e-mail, endereço, dados do aparelho, fotos, assinatura digital e histórico de serviços. Nesses dados, a Loja é a controladora e nós somos operadores."]],
                ["3. Para que usamos", ["Prestar o serviço (cadastro, login, ordens de serviço, mensagens, recibos), cobrança da assinatura, segurança (prevenir acessos indevidos, registrar atividades) e suporte. Não vendemos dados e não usamos os dados dos clientes da Loja para publicidade."]],
                ["4. Com quem compartilhamos", ["Somente com fornecedores necessários para o funcionamento: hospedagem do servidor, envio de e-mail e o WhatsApp (quando a Loja ativa o envio automático, as mensagens passam pelo WhatsApp do número da própria Loja). Também quando a lei ou uma autoridade exigir."]],
                ["5. Por quanto tempo guardamos", ["Enquanto a conta estiver ativa. Após o encerramento, apagamos em até 90 dias, exceto informações que a lei obrigue a manter (por exemplo, dados de cobrança). Backups são sobrescritos em até 14 dias."]],
                ["6. Segurança", ["Senhas criptografadas, separação dos dados por loja, controle de permissões por perfil, limite de tentativas de login, registro de atividades e cópias de segurança. Recomendamos o uso de conexão segura (HTTPS)."]],
                ["7. Seus direitos (LGPD)", ["Você pode pedir confirmação de tratamento, acesso, correção, exportação, anonimização ou exclusão dos seus dados pelo e-mail {email}. Clientes das lojas devem fazer o pedido primeiro à própria loja, que é a controladora; nós ajudamos a loja a atender.", "A Loja pode exportar todos os dados dela em Configurações > Backup."]],
                ["8. Cookies", ["Usamos apenas o cookie de sessão, necessário para manter você conectado. Não usamos cookies de propaganda."]],
                ["9. Mudanças", ["Se esta política mudar, avisaremos no sistema. A versão atual é a {versao}."]]
            ];
        }

        public static function fill($text){
            $c = self::company();
            return strtr($text, [
                "{empresa}" => $c['name'], "{doc}" => $c['doc'] ? " (".$c['doc'].")" : "", "{email}" => $c['email'] ?: "o contato informado no sistema",
                "{cidade}" => $c['city'] ?: "domicílio do fornecedor", "{sistema}" => APP_NAME, "{versao}" => self::VERSION
            ]);
        }
    }
?>
