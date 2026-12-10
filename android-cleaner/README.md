# Assistente de limpeza Android

Utilitário Windows para listar aplicativos instalados pelo usuário em um celular Android e desinstalar os que o proprietário selecionar. Ele **não é um antivírus** e não determina se um aplicativo é malicioso.

## Requisitos para executar

- Windows 10 ou 11.
- Cabo USB que transfira dados.
- A plataforma ManutençãoPro publicada em um endereço HTTPS para autenticar os usuários fora do ambiente local.

## Preparar a plataforma

1. Publique o sistema PHP com HTTPS. A API de autorização fica em `/desktop/login`, `/desktop/status` e `/desktop/logout`.
2. Entre com uma conta administradora e abra **Configurações > Módulos e acessos**.
3. Ative o módulo de limpeza Android para as contas autorizadas e, se necessário, defina a data de vencimento.
4. As tabelas de acesso são criadas automaticamente pela API; o SQL correspondente está em `license_schema.sql`.

## Usar o utilitário

Para gerar o executável autocontido, execute `build_windows.bat` em um Windows com Python 3.14 instalado e conexão à internet. O script instala PyInstaller, CustomTkinter e Pillow, baixa o ADB dos Android Platform Tools oficiais do Google e localiza o AAPT no SDK Android instalado ou baixa o pacote oficial Android Build Tools. O resultado fica em `dist/AssistenteLimpezaAndroid.exe`; ele inclui Python, a interface, o ADB e o AAPT, sem exigir instalação separada dessas ferramentas. Mantenha `NOTICE-Android-Platform-Tools.txt` e `NOTICE-Android-Build-Tools.txt` junto do executável ao distribuí-lo.

1. Abra `AssistenteLimpezaAndroid.exe`.
2. Na primeira utilização, informe o endereço HTTPS da plataforma, usuário/e-mail e senha da conta que tem o módulo ativo. A sessão fica salva pelo Windows usando DPAPI e será validada automaticamente nas próximas aberturas.
3. No celular, ative as Opções do desenvolvedor e, separadamente, **Depuração USB**. O modo **Transferência de arquivos (MTP)** não substitui a depuração. Conecte-o desbloqueado e aceite **Permitir depuração USB** quando a solicitação aparecer.
4. A janela abre maximizada para dar mais espaço à lista. Clique em **Atualizar**, escolha o celular autorizado e clique em **Analisar apps**.
5. Selecione somente os apps que reconhece como indesejados e clique em **Remover selecionados...**. Revise todos os identificadores e confirme o lote.

Os apps são ordenados por um ranking combinado, com peso igual para a posição relativa em cada indicador disponível: tempo em primeiro plano informado pelo Android, notificações ativas no momento e consumo de bateria estimado desde a última carga. As colunas mostram esses valores; `N/D` indica que o Android não forneceu o dado ou que o formato dessa versão não pôde ser reconhecido. A lista mostra apenas notificações ativas, não o histórico de notificações enviadas. A disponibilidade e o período de uso dependem da versão do Android.

Para exibir nomes e ícones, o utilitário copia temporariamente os APKs dos aplicativos instalados pelo usuário para o PC e lê os recursos localmente. A lista começa a aparecer enquanto os nomes e ícones são resolvidos, com uma barra de progresso; os consoles do ADB e AAPT ficam ocultos. A primeira análise pode levar mais tempo; os nomes e ícones raster PNG/WebP (WebP convertido para PNG) ficam em cache local por aparelho, idioma e versão do app, para evitar novas transferências nas próximas análises. Alguns apps fornecem ícones em recursos XML adaptativos, que ainda não são renderizados e podem ficar sem ícone. Os APKs não são enviados à internet e os arquivos temporários são removidos após a leitura. Se um nome não puder ser obtido, o app usa o identificador do pacote.

O executável não instala drivers USB de fabricantes. Se o celular não aparecer no app, confirme a Depuração USB e a autorização no próprio aparelho, teste outro cabo que transfira dados e outra porta USB e instale o driver ADB/USB oficial do fabricante. Se aparecer como não autorizado, desbloqueie a tela; se a solicitação não voltar, revogue as autorizações de depuração USB nas Opções do desenvolvedor, desconecte e reconecte o cabo.

Cada conta pode ser vinculada a um único PC por vez. Sair remove a sessão salva, mas mantém o vínculo. Para mudar de computador, o administrador precisa liberar o PC atual em **Configurações > Módulos e acessos**; depois disso, a conta poderá ser vinculada ao novo PC.

Confira o nome e o identificador do pacote antes de remover um app se não tiver certeza. Desinstalar um app apaga os dados locais dele. A ferramenta não usa root e não tenta remover apps do sistema; apps com permissões especiais ou protegidos podem exigir remoção manual pelas Configurações do Android.

Use somente em aparelhos seus ou com autorização explícita. Desative a Depuração USB depois de terminar. Se os anúncios continuarem, use o Play Protect, revise permissões de Acessibilidade/Administrador do dispositivo e considere uma restauração de fábrica após fazer backup.

## Acesso e distribuição

O acesso usa as contas atuais da plataforma, tokens aleatórios armazenados como hash e validação HTTPS. O servidor consulta a ativação e o vínculo do PC em cada operação, então uma conta desativada, um módulo vencido ou uma sessão revogada perde o acesso. A ativação e o vencimento são manuais nesta primeira etapa; cobrança recorrente ainda não está integrada.

O executável autocontido não é um instalador MSI e não altera as configurações do Windows. Um executável local não consegue impedir totalmente que alguém modifique o próprio programa; a autorização do servidor controla o acesso do aplicativo oficial.
