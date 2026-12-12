<?php $e = function($v){ return htmlspecialchars((string) $v, ENT_QUOTES, "UTF-8"); }; ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Manual de uso do <?php echo $e(APP_NAME); ?>: ordens de serviço, estoque, caixa, financeiro, WhatsApp, equipe, filiais e parcerias.">
    <title><?php echo $e($title); ?></title>
    <link rel="shortcut icon" href="<?php echo BASE_URL; ?>/assets/media/tool.png" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        *{ box-sizing: border-box; }
        html{ scroll-behavior: smooth; }
        body{ margin: 0; background: #161616; color: #e8e8e8; font-family: Montserrat, "Segoe UI", Arial, sans-serif; line-height: 1.6; }
        a{ color: #93c5fd; }
        a:hover{ color: #bfdbfe; }
        .top{ position: sticky; top: 0; z-index: 10; display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 24px; background: #161616; border-bottom: 1px solid #2c2c2c; }
        .brand{ display: flex; align-items: center; gap: 10px; color: #fff; text-decoration: none; font-weight: 700; }
        .brand img{ width: 26px; height: 26px; }
        .top-actions{ display: flex; gap: 8px; align-items: center; }
        .btn{ white-space: nowrap; display: inline-flex; align-items: center; height: 38px; padding: 0 16px; border-radius: 19px; background: #fff; color: #161616; font-weight: 700; font-size: 10pt; text-decoration: none; }
        .btn:hover{ background: #e5e5e5; color: #161616; }
        .btn-ghost{ background: #2b2b2b; color: #fff; }
        .btn-ghost:hover{ background: #393939; color: #fff; }
        .layout{ display: flex; flex-wrap: wrap; gap: 32px; max-width: 1180px; margin: 0 auto; padding: 28px 24px 80px; }
        .toc{ flex: 1 1 240px; max-width: 280px; }
        .toc-inner{ position: sticky; top: 80px; max-height: calc(100vh - 100px); overflow-y: auto; }
        .search{ width: 100%; height: 42px; padding: 0 14px; border-radius: 21px; border: 1px solid #333; background: #222; color: #fff; font: inherit; font-size: 10pt; }
        .search:focus{ outline: 2px solid #93c5fd; outline-offset: 1px; }
        .toc ol{ list-style: none; margin: 14px 0 0; padding: 0; }
        .toc li a{ display: block; padding: 6px 10px; border-radius: 8px; color: #bdbdbd; text-decoration: none; font-size: 9.5pt; }
        .toc li a:hover{ background: #242424; color: #fff; }
        main{ flex: 999 1 560px; min-width: 0; }
        h1{ margin: 0 0 6px; font-size: 26pt; line-height: 1.2; color: #fff; }
        .lead{ margin: 0 0 24px; color: #bdbdbd; font-size: 11pt; }
        section.doc{ background: #1f1f1f; border: 1px solid #2c2c2c; border-radius: 16px; padding: 22px 24px; margin-bottom: 18px; scroll-margin-top: 80px; }
        section.doc h2{ margin: 0 0 10px; font-size: 15pt; color: #fff; }
        section.doc h3{ margin: 18px 0 6px; font-size: 11.5pt; color: #fff; }
        section.doc p, section.doc li{ font-size: 10.5pt; color: #d4d4d4; }
        section.doc ol, section.doc ul{ padding-left: 22px; margin: 6px 0 10px; }
        section.doc li{ margin-bottom: 4px; }
        .path{ display: inline-block; padding: 1px 8px; border-radius: 6px; background: #2b2b2b; color: #fff; font-size: 9.5pt; font-weight: 600; white-space: nowrap; }
        .tip{ margin: 12px 0 0; padding: 10px 14px; border-radius: 10px; background: rgba(147,197,253,.08); border: 1px solid rgba(147,197,253,.25); font-size: 10pt; color: #dbeafe; }
        .warn{ background: rgba(250,204,21,.08); border-color: rgba(250,204,21,.3); color: #fef3c7; }
        table{ width: 100%; border-collapse: collapse; margin: 8px 0 12px; font-size: 10pt; }
        th, td{ text-align: left; padding: 8px 10px; border-bottom: 1px solid #2f2f2f; vertical-align: top; }
        th{ color: #fff; font-weight: 700; background: #252525; }
        td{ color: #d4d4d4; }
        .table-wrap{ overflow-x: auto; }
        details{ border-bottom: 1px solid #2f2f2f; padding: 10px 0; }
        details summary{ cursor: pointer; font-weight: 600; color: #fff; font-size: 10.5pt; }
        details p{ margin: 8px 0 0; }
        .empty{ display: none; padding: 20px; text-align: center; color: #bdbdbd; }
        footer{ text-align: center; color: #8f8f8f; font-size: 9pt; padding: 0 24px 40px; }
        @media (max-width: 860px){
            .toc{ max-width: none; }
            .toc-inner{ position: static; max-height: none; }
            .toc ol{ display: flex; flex-wrap: wrap; gap: 6px; }
            .toc li a{ background: #222; }
            h1{ font-size: 20pt; }
            section.doc{ padding: 18px 16px; }
            .top{ padding: 10px 14px; }
            .brand-sub{ display: none; }
            .btn{ height: 34px; padding: 0 12px; font-size: 9pt; }
        }
        @media print{
            .top, .toc{ display: none; }
            body{ background: #fff; color: #000; }
            section.doc{ border: none; background: none; padding: 0; }
            section.doc h2, section.doc h3, h1{ color: #000; }
            section.doc p, section.doc li, td{ color: #222; }
        }
    </style>
</head>
<body>
    <header class="top">
        <a class="brand" href="<?php echo BASE_URL; ?>/ajuda"><img src="<?php echo BASE_URL; ?>/assets/media/tool.png" alt=""> <span><?php echo $e(APP_NAME); ?><span class="brand-sub"> · Manual</span></span></a>
        <div class="top-actions">
            <?php if($logged): ?>
                <a class="btn" href="/painel">Voltar ao sistema</a>
            <?php else: ?>
                <a class="btn btn-ghost" href="/cadastro">Criar conta</a>
                <a class="btn" href="/login">Entrar</a>
            <?php endif; ?>
        </div>
    </header>

    <div class="layout">
        <nav class="toc" aria-label="Índice do manual">
            <div class="toc-inner">
                <label for="help-search" class="sr-only" style="position:absolute;left:-9999px">Buscar no manual</label>
                <input class="search" type="search" id="help-search" placeholder="Buscar no manual (ex.: garantia, sinal, filial)">
                <ol id="toc"></ol>
            </div>
        </nav>

        <main>
            <h1>Manual de uso</h1>
            <p class="lead">Tudo o que você precisa para usar o <?php echo $e(APP_NAME); ?> no dia a dia da assistência técnica. Use a busca ao lado ou clique num assunto. Os caminhos aparecem assim: <span class="path">Configurações › Dados da loja</span>.</p>

            <section class="doc" id="primeiros-passos">
                <h2>1. Primeiros passos</h2>
                <ol>
                    <li><strong>Crie a conta</strong> em <a href="/cadastro">Criar conta</a>. Quem cria a conta é o <strong>dono</strong> da loja e tem acesso a tudo.</li>
                    <li><strong>Preencha os dados da loja</strong> em <span class="path">Configurações › Dados da loja</span>: nome, logo, telefone, WhatsApp, endereço e CNPJ/CPF. Eles aparecem na O.S impressa, na página de acompanhamento do cliente e nas mensagens.</li>
                    <li><strong>Ajuste as O.S</strong> em <span class="path">Configurações › Ordens de serviço</span>: prazo padrão de entrega, dias de garantia, texto da garantia e os itens do checklist de entrada.</li>
                    <li><strong>Cadastre a equipe</strong> em <span class="path">Configurações › Equipe</span> (técnicos e gerentes, cada um com o próprio login).</li>
                    <li><strong>Escolha os módulos</strong> que vai usar em <span class="path">Configurações › Plano e módulos</span>. O básico é grátis.</li>
                </ol>
                <p class="tip"><strong>Use no celular como um aplicativo:</strong> abra o sistema no navegador do celular e toque em "Adicionar à tela inicial" (Android: menu ⋮; iPhone: botão Compartilhar). O menu fica na parte de baixo da tela.</p>
            </section>

            <section class="doc" id="painel">
                <h2>2. Painel</h2>
                <p>A tela inicial mostra o resumo da loja: O.S em andamento, prontas para retirada, atrasadas e aguardando aprovação; faturamento, lucro e vendas do mês; o gráfico dos últimos meses e as listas de O.S prontas e atrasadas. Os botões <strong>+ Nova O.S</strong>, <strong>+ Cliente</strong> e <strong>+ Estoque</strong> são atalhos.</p>
                <p>Com mais de uma filial, o seletor no topo da tela escolhe em qual filial você está trabalhando.</p>
            </section>

            <section class="doc" id="ordens-de-servico">
                <h2>3. Ordens de serviço (O.S)</h2>
                <h3>Abrir uma O.S</h3>
                <ol>
                    <li>Vá em <span class="path">O.S › Nova O.S</span> (ou <strong>+ Nova O.S</strong> no painel).</li>
                    <li>Escolha o <strong>cliente</strong> e o <strong>modelo do aparelho</strong>. Se não existirem, use <strong>+ Cadastrar cliente</strong> / <strong>+ Cadastrar modelo</strong> sem sair da tela.</li>
                    <li>Informe IMEI/nº de série e o <strong>desbloqueio</strong>: senha/PIN ou <strong>Padrão (desenho)</strong>, que você desenha na tela com o dedo.</li>
                    <li>Marque o <strong>checklist de entrada</strong> (o que funciona, o que não funciona e o que não deu para testar). Isso protege a loja contra reclamações depois.</li>
                    <li>Descreva o <strong>defeito relatado</strong> e o <strong>serviço a ser realizado</strong>, escolha a <strong>previsão de entrega</strong> e, se quiser, adicione <strong>fotos</strong> do aparelho.</li>
                    <li>Em <strong>Peças e valores</strong>, adicione as peças (veja abaixo) e o <strong>valor cobrado do cliente</strong>. O sistema mostra o custo das peças e o lucro estimado.</li>
                    <li>Se o cliente deixou um adiantamento, abra <strong>Cliente deixou um sinal?</strong> e registre o valor e a forma de pagamento.</li>
                    <li>Clique em <strong>Cadastrar O.S</strong>.</li>
                </ol>
                <h3>Peças da O.S</h3>
                <ul>
                    <li><strong>Do seu estoque:</strong> escolha a peça e a quantidade. A baixa no estoque acontece só quando a O.S é concluída.</li>
                    <li><strong>Peça que não está no estoque</strong> (comprada à parte): informe descrição, custo e quantidade, para o lucro sair certo.</li>
                    <li><strong>Do estoque de uma loja parceira:</strong> aparece no grupo "Estoque de…". Veja <a href="#parcerias">Parcerias</a>.</li>
                </ul>
                <h3>Orçamento para aprovação</h3>
                <p>Marque <strong>Enviar orçamento para o cliente</strong> ao abrir a O.S. Ela fica como <em>Aguardando aprovação</em> e o cliente aprova ou recusa pelo link de acompanhamento. Para mudar o valor depois, edite a O.S e use <strong>novo orçamento</strong>: ela volta para aprovação.</p>
                <h3>Etapas (status) da O.S</h3>
                <div class="table-wrap"><table>
                    <tr><th>Status</th><th>Quando usar</th></tr>
                    <tr><td>Aguardando aprovação</td><td>Orçamento enviado, esperando o cliente responder.</td></tr>
                    <tr><td>Aberta</td><td>Aparelho recebido, na fila.</td></tr>
                    <tr><td>Em andamento</td><td>O técnico começou o serviço.</td></tr>
                    <tr><td>Pronta p/ retirada</td><td>Serviço concluído. Aqui sai a baixa das peças no estoque.</td></tr>
                    <tr><td>Entregue</td><td>O cliente retirou o aparelho (com o pagamento registrado).</td></tr>
                    <tr><td>Cancelada</td><td>O serviço não vai ser feito.</td></tr>
                </table></div>
                <p>Na lista de O.S, os botões de cada O.S mudam a etapa (iniciar, concluir, entregar, cancelar), abrem os detalhes (olho), editam, mandam WhatsApp e registram pagamento. Os filtros no topo separam por etapa, atrasadas, garantia e "Minhas" (do técnico logado).</p>
                <h3>Entregar e receber</h3>
                <p>Ao clicar em <strong>Entregar</strong>, informe quanto o cliente pagou e como (dinheiro, Pix, débito, crédito, parcelado; dá para dividir em mais de uma forma). Se ficar algo a receber, a O.S mostra "A receber" e você registra o restante depois pelo botão de pagamento.</p>
                <h3>Garantia e retorno</h3>
                <p>Depois de entregue, a O.S mostra até quando vai a garantia. Se o cliente voltar com o mesmo defeito, use <strong>Retorno em garantia</strong>: o sistema abre uma O.S ligada à original para você analisar se a garantia cobre ou não, com o motivo.</p>
                <h3>Impressão, via do cliente e assinaturas</h3>
                <ul>
                    <li><strong>Imprimir:</strong> nos detalhes da O.S. O que aparece na folha (QR code, checklist, assinaturas, rodapé) é configurado em <span class="path">Configurações › Impressão</span>.</li>
                    <li><strong>Via digital:</strong> o cliente recebe um link para conferir a O.S, <strong>assinar com o dedo</strong> e salvar em PDF. Também dá para colher a assinatura no balcão.</li>
                    <li>O técnico também assina pela tela, e a assinatura sai na O.S.</li>
                </ul>
                <h3>Editar, cancelar e excluir</h3>
                <p>Editar está nos botões da O.S. Ao mudar prazo, valor ou serviço, você pode avisar o cliente pelo WhatsApp. Excluir só é permitido para dono e gerente e fica registrado em <span class="path">Configurações › Atividades</span>.</p>
            </section>

            <section class="doc" id="acompanhamento">
                <h2>4. Acompanhamento pelo cliente</h2>
                <p>Cada O.S tem um link e um código. O cliente abre no celular, sem precisar de conta, e vê a etapa atual, a linha do tempo, os detalhes do serviço e a via para assinar. Quando há orçamento, ele <strong>aprova ou recusa</strong> por ali.</p>
                <p>Envie o link pelo botão de WhatsApp da O.S, ou automaticamente com o módulo WhatsApp. O QR code da O.S impressa também abre essa página.</p>
            </section>

            <section class="doc" id="clientes">
                <h2>5. Clientes</h2>
                <p>Em <span class="path">Clientes</span> você cadastra, busca e edita clientes. Só nome e telefone são obrigatórios; CPF/CNPJ, e-mail e endereço (com busca pelo CEP) são opcionais. Na ficha do cliente aparecem as O.S dele. O botão <strong>Salvar e abrir nova O.S</strong> já leva para a O.S com o cliente escolhido.</p>
            </section>

            <section class="doc" id="estoque">
                <h2>6. Estoque</h2>
                <h3>Cadastrar peças</h3>
                <ol>
                    <li><span class="path">Estoque › + Adicionar ao estoque</span>.</li>
                    <li>Escolha categoria, modelo do celular, marca, tipo, adicionais e fornecedor. Faltou alguma opção? Use <strong>+ novo</strong> ao lado do campo.</li>
                    <li>Informe quantidade, <strong>preço de custo</strong> (quanto pagou), <strong>preço de venda</strong> e o <strong>estoque mínimo</strong> (abaixo disso o item entra na lista de reposição).</li>
                    <li><strong>Adicionar ao estoque</strong>, ou <strong>Salvar e adicionar outro</strong> para cadastrar vários seguidos.</li>
                </ol>
                <h3>No dia a dia</h3>
                <ul>
                    <li>Os indicadores mostram itens, unidades, valor parado em estoque e esgotados. Os filtros separam em estoque, estoque baixo, esgotados e peças de parceiros.</li>
                    <li><strong>Vender</strong> abre o PDV com a peça. <strong>Repor</strong> registra uma compra.</li>
                    <li>O relógio de cada item mostra o <strong>histórico</strong> de entradas e saídas: compras, O.S, vendas, ajustes e transferências.</li>
                    <li><strong>Compras e reposição:</strong> registre a compra com fornecedor e valores. A quantidade entra no estoque e o valor vai para o financeiro.</li>
                    <li><strong>Cadastros:</strong> marcas, modelos, categorias e demais listas ficam em <span class="path">Configurações › Estoque e cadastros</span>, onde também fica o alerta padrão de estoque baixo.</li>
                    <li><strong>Transferir</strong> entre filiais: veja <a href="#filiais">Filiais</a>.</li>
                </ul>
            </section>

            <section class="doc" id="caixa">
                <h2>7. Caixa e PDV (venda de balcão)</h2>
                <ol>
                    <li><strong>Abra o caixa</strong> em <span class="path">Caixa › Caixa do dia</span> informando o valor que tem na gaveta.</li>
                    <li><strong>Venda no PDV</strong> em <span class="path">Caixa › Vender (PDV)</span>: busque a peça ou acessório, ajuste a quantidade, escolha o cliente (opcional) e a forma de pagamento. O sistema baixa o estoque e gera o recibo.</li>
                    <li>Registre <strong>sangrias</strong> (retirada de dinheiro) e <strong>suprimentos</strong> (troco colocado) para o caixa bater.</li>
                    <li>No fim do dia, <strong>feche o caixa</strong> conferindo o dinheiro. Os fechamentos anteriores ficam em <span class="path">Caixa › Fechamentos</span>.</li>
                </ol>
                <p class="tip">Pagamentos de O.S (sinal e entrega) também entram no caixa aberto. Em <span class="path">Configurações › Pagamentos e taxas</span> você define as taxas da maquininha (o lucro desconta a taxa) e se é obrigatório abrir o caixa antes de receber. Estornar um pagamento é só para dono e gerente e exige motivo.</p>
            </section>

            <section class="doc" id="financeiro">
                <h2>8. Financeiro</h2>
                <ul>
                    <li><strong>Visão geral:</strong> entradas, lucro com serviços, serviços concluídos, ticket médio, vendas do estoque e margem, filtrados por período e por filial.</li>
                    <li><strong>Fluxo de caixa:</strong> contas a pagar e a receber, com vencimento e baixa (pago/recebido). Compras de estoque e peças de parceiros entram aqui sozinhas.</li>
                    <li><strong>Relatórios:</strong> serviços concluídos no período, com cliente, aparelho, valor cobrado, custo e lucro.</li>
                </ul>
                <p>O financeiro só aparece para dono e gerente.</p>
            </section>

            <section class="doc" id="whatsapp">
                <h2>9. WhatsApp automático</h2>
                <ol>
                    <li>Em <span class="path">Configurações › WhatsApp</span>, leia o <strong>QR code</strong> com o WhatsApp da loja (no celular: Aparelhos conectados › Conectar um aparelho).</li>
                    <li>Escolha em quais etapas o cliente recebe mensagem sozinho (O.S aberta, em andamento, pronta, entregue, cancelada, orçamento).</li>
                    <li>Personalize os textos em <span class="path">Configurações › Mensagens do WhatsApp</span>. Clique numa variável, como {cliente}, {aparelho}, {os}, {valor} ou {link}, para inserir, e confira a prévia.</li>
                    <li>Use <strong>Enviar teste</strong>, na mesma tela, para conferir.</li>
                </ol>
                <p>Na mesma tela de mensagens ficam os <strong>avisos para lojas parceiras</strong> (peça reservada, reserva cancelada e peça usada).</p>
                <p class="tip warn">As mensagens saem do número conectado da loja. Se o WhatsApp for desconectado no celular, leia o QR code de novo. Sem o módulo, o botão de WhatsApp da O.S continua funcionando: ele abre a conversa com o texto pronto para você enviar.</p>
            </section>

            <section class="doc" id="equipe">
                <h2>10. Equipe e permissões</h2>
                <p>Em <span class="path">Configurações › Equipe</span>, cadastre cada pessoa com usuário e senha próprios e escolha o perfil:</p>
                <div class="table-wrap"><table>
                    <tr><th>Perfil</th><th>O que pode</th></tr>
                    <tr><td>Dono</td><td>Tudo, inclusive equipe, plano, filiais, parcerias, integrações e backup.</td></tr>
                    <tr><td>Gerente</td><td>Todo o dia a dia, financeiro, relatórios, estoque e configurações da loja. Não mexe na equipe nem nas integrações.</td></tr>
                    <tr><td>Técnico</td><td>O.S, clientes e consulta do estoque. Não vê financeiro nem configurações da loja.</td></tr>
                </table></div>
                <p>Tudo o que cada pessoa faz fica em <span class="path">Configurações › Atividades</span> (quem fez, o quê e quando).</p>
            </section>

            <section class="doc" id="filiais">
                <h2>11. Filiais</h2>
                <p>Com o módulo Filiais, cadastre outras unidades em <span class="path">Configurações › Filiais</span>. Cada filial tem estoque, caixa e O.S próprios. A <strong>Matriz</strong> já vem criada.</p>
                <ul>
                    <li>O seletor no topo da tela troca a filial de trabalho.</li>
                    <li><span class="path">Estoque › Transferir</span> move peças de uma filial para outra, com histórico.</li>
                    <li>O financeiro pode ser visto por filial ou consolidado.</li>
                </ul>
            </section>

            <section class="doc" id="parcerias">
                <h2>12. Parcerias de estoque entre lojas</h2>
                <p>Lojas parceiras podem consultar o estoque uma da outra e usar peças da parceira nas O.S, como uma compra.</p>
                <h3>Liberar o seu estoque</h3>
                <ol>
                    <li>Peça à outra loja o <strong>código de parceria</strong> dela (fica em <span class="path">Configurações › Parcerias</span>).</li>
                    <li>Na sua tela de Parcerias, em <strong>Liberar meu estoque para outra empresa</strong>, cole o código e escolha: quais filiais, se mostra quantidade, se mostra preço e se <strong>permite usar as peças nas O.S dela</strong>.</li>
                    <li>Você pode alterar ou cortar o acesso quando quiser.</li>
                </ol>
                <h3>Usar peça de uma parceira na O.S</h3>
                <ol>
                    <li>Na O.S, a peça aparece no grupo <strong>"Estoque de [parceira]"</strong>, com o preço dela. Se ela não tem preço de venda cadastrado, vale o preço de custo.</li>
                    <li>Ao salvar, a peça fica <strong>reservada</strong> e a parceira recebe no WhatsApp a peça, o valor, o aparelho e o seu contato. Se a peça sair da O.S ou a O.S for cancelada, ela recebe "reserva cancelada".</li>
                    <li>Ao <strong>concluir</strong> a O.S, a baixa sai do estoque da parceira, entra uma <strong>conta a pagar</strong> no seu financeiro e uma <strong>conta a receber</strong> no dela.</li>
                </ol>
                <p class="tip">Se a peça da parceira não aparece na O.S, peça a ela para marcar "Permitir usar as peças nas O.S dele" na parceria. Sem isso, o estoque dela fica só para consulta.</p>
            </section>

            <section class="doc" id="plano">
                <h2>13. Plano, módulos e faturas</h2>
                <p>O.S, clientes, equipe e cadastros são <strong>grátis para sempre</strong>. Os módulos extras são opcionais, cobrados por mês numa fatura única:</p>
                <ul>
                    <li><strong>Estoque e PDV</strong>: estoque com custo e venda, compras, reposição e venda de balcão com recibo.</li>
                    <li><strong>Financeiro e caixa</strong>: caixa do dia, fluxo de caixa, contas e relatórios.</li>
                    <li><strong>WhatsApp automático</strong>: mensagens sozinhas a cada etapa da O.S.</li>
                    <li><strong>Acompanhamento em tempo real</strong>: página do cliente, aprovação do orçamento e via digital.</li>
                    <li><strong>App de remoção de vírus</strong>: programa para Windows que limpa celulares Android.</li>
                    <li><strong>Filiais</strong>: outras unidades da loja.</li>
                </ul>
                <p>Em <span class="path">Configurações › Plano e módulos</span> você vê os preços, o período de teste, <strong>solicita</strong> um módulo e acompanha as faturas e a forma de pagamento. Fatura vencida bloqueia só os módulos pagos; o básico continua funcionando.</p>
            </section>

            <section class="doc" id="app-virus">
                <h2>14. App de remoção de vírus (Android)</h2>
                <ol>
                    <li>Com o módulo ativo, baixe o app em <span class="path">Configurações › Remoção de vírus</span> e instale no computador da loja (Windows). Se o Windows avisar, clique em "Mais informações" e depois em "Executar assim mesmo".</li>
                    <li>Abra o app e clique em <strong>Entrar pelo navegador</strong>. O sistema abre no navegador: entre com sua conta e confirme em <strong>Liberar</strong>.</li>
                    <li>No celular do cliente, ative <strong>Opções do desenvolvedor › Depuração USB</strong> e conecte no computador pelo cabo. O app mostra os apps instalados com nome e ícone e aponta os suspeitos de adware para remover.</li>
                </ol>
                <ul>
                    <li>A licença vale <strong>7 dias</strong> e funciona sem internet. Quando vencer, clique de novo em "Entrar pelo navegador".</li>
                    <li>O app funciona em <strong>um computador por vez</strong>. Para trocar de PC, use <strong>Pedir troca de computador</strong> na mesma tela e aguarde a liberação. Dá para cancelar o pedido.</li>
                    <li>Só o dono ou o gerente libera um computador novo. A equipe pode renovar a licença do computador já liberado.</li>
                </ul>
            </section>

            <section class="doc" id="backup">
                <h2>15. Backup e restauração</h2>
                <ul>
                    <li><strong>Exportar dados</strong> em <span class="path">Configurações › Backup</span>: baixa um arquivo .json com tudo da loja (clientes, O.S, estoque, caixa, financeiro, configurações). Guarde em lugar seguro.</li>
                    <li><strong>Restaurar:</strong> na mesma tela, envie o arquivo, confira o resumo, digite RESTAURAR e a sua senha. Os dados atuais da loja são <strong>substituídos</strong> pelos do arquivo; antes disso o sistema guarda uma cópia do que existia.</li>
                    <li>Registros que já estavam apagados quando o backup foi feito (por exemplo, pagamento de uma O.S excluída) ficam de fora, com aviso na tela.</li>
                </ul>
                <p class="tip warn">A restauração não pode ser desfeita pela tela. Só o dono tem acesso ao backup.</p>
            </section>

            <section class="doc" id="conta">
                <h2>16. Conta e segurança</h2>
                <ul>
                    <li>Troque nome, e-mail e senha em <span class="path">Configurações › Minha conta</span>, onde também dá para encerrar sessões abertas em outros aparelhos.</li>
                    <li>Esqueceu a senha? Use <strong>Esqueceu a senha?</strong> na tela de entrar. O link chega por e-mail.</li>
                    <li>Depois de várias tentativas erradas, o login fica bloqueado por 15 minutos.</li>
                    <li>Termos de uso e política de privacidade: <a href="/termos">Termos</a> · <a href="/privacidade">Privacidade</a>.</li>
                </ul>
            </section>

            <section class="doc" id="duvidas">
                <h2>17. Perguntas frequentes</h2>
                <details><summary>O botão de um menu aparece com cadeado. Por quê?</summary><p>Aquele recurso faz parte de um módulo que não está ativo na sua loja. O dono pode ativar ou testar em <span class="path">Configurações › Plano e módulos</span>.</p></details>
                <details><summary>Concluí a O.S e deu "estoque insuficiente".</summary><p>Alguma peça da O.S não tem quantidade suficiente no estoque. Ajuste a quantidade da peça na O.S ou registre a compra/entrada da peça e conclua de novo.</p></details>
                <details><summary>O cliente não recebeu a mensagem do WhatsApp.</summary><p>Confira em <span class="path">Configurações › WhatsApp</span> se o número está conectado e se aquela etapa está ligada. O histórico de envios mostra o motivo de cada falha. Se o telefone do cliente estiver errado, corrija no cadastro dele.</p></details>
                <details><summary>Como mudo o valor de uma O.S que já foi aprovada?</summary><p>Edite a O.S e use <strong>novo orçamento</strong>: ela volta para "Aguardando aprovação" e o cliente aprova o valor novo pelo link.</p></details>
                <details><summary>O cliente pagou só uma parte na entrega.</summary><p>Na entrega, registre o que ele pagou. A O.S fica com "A receber" e você registra o restante depois pelo botão de pagamento ($) da O.S.</p></details>
                <details><summary>Um técnico não consegue ver o financeiro ou apagar O.S.</summary><p>É o perfil dele. Técnicos não veem financeiro nem apagam O.S. Mude o perfil em <span class="path">Configurações › Equipe</span>, se fizer sentido.</p></details>
                <details><summary>A tela parece desatualizada depois de uma atualização do sistema.</summary><p>Atualize a página. No computador, aperte Ctrl+F5.</p></details>
                <details><summary>Ainda tenho dúvida. Com quem falo?</summary><p>Fale com o suporte do sistema: o WhatsApp de atendimento aparece em <span class="path">Configurações › Plano e módulos</span>, na parte de pagamento. Mande o print da tela e o que você estava fazendo.</p></details>
            </section>
            <p class="empty" id="help-empty">Nada encontrado. Tente outra palavra, como "pagamento", "peça" ou "senha".</p>
        </main>
    </div>
    <footer>&copy; <?php echo date("Y")." ".$e(APP_NAME); ?> · <a href="/termos">Termos</a> · <a href="/privacidade">Privacidade</a></footer>

    <script>
        (function () {
            const sections = Array.from(document.querySelectorAll("section.doc"));
            const toc = document.getElementById("toc");
            toc.innerHTML = sections.map((s) => `<li><a href="#${s.id}">${s.querySelector("h2").textContent}</a></li>`).join("");

            // Busca: mostra só os assuntos que têm todas as palavras digitadas
            const normalize = (t) => t.toLowerCase().normalize("NFD").replace(/[̀-ͯ]/g, "");
            const texts = sections.map((s) => normalize(s.textContent));
            const links = Array.from(toc.querySelectorAll("li"));
            const empty = document.getElementById("help-empty");
            document.getElementById("help-search").addEventListener("input", (event) => {
                const terms = normalize(event.target.value).split(/\s+/).filter(Boolean);
                let visible = 0;
                sections.forEach((s, i) => {
                    const show = terms.every((t) => texts[i].includes(t));
                    s.hidden = !show;
                    links[i].hidden = !show;
                    if (show) visible++;
                    if (show && terms.length) s.querySelectorAll("details").forEach((d) => { d.open = terms.every((t) => normalize(d.textContent).includes(t)); });
                });
                empty.style.display = visible ? "none" : "block";
            });
        })();
    </script>
</body>
</html>
