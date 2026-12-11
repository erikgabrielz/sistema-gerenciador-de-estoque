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

Para executar o código-fonte, abra `iniciar.bat`; ele usa Python 3.14 ou 3.12 pelo launcher `py`, instala as dependências de execução listadas em `requirements-runtime.txt` e prepara o AAPT para ler nomes e ícones, se necessário. A primeira execução precisa de conexão à internet se as dependências ou o AAPT ainda não estiverem disponíveis. Para gerar o executável autocontido, execute `build_windows.bat` em um Windows com Python 3.14 ou 3.12 instalado e conexão à internet. O script instala PyInstaller e as dependências de execução, baixa o ADB dos Android Platform Tools oficiais do Google e localiza o AAPT no SDK Android instalado ou baixa o pacote oficial Android Build Tools. O resultado fica em `dist/AssistenteLimpezaAndroid.exe`; ele inclui Python, a interface, o ADB e o AAPT, sem exigir instalação separada dessas ferramentas. Mantenha `NOTICE-Android-Platform-Tools.txt` e `NOTICE-Android-Build-Tools.txt` junto do executável ao distribuí-lo.

1. Abra `AssistenteLimpezaAndroid.exe`.
2. Na primeira utilização, informe o endereço HTTPS da plataforma, usuário/e-mail e senha da conta que tem o módulo ativo. A sessão fica salva pelo Windows usando DPAPI e será validada automaticamente nas próximas aberturas.
3. No celular, ative as Opções do desenvolvedor e, separadamente, **Depuração USB**. Se anúncios estiverem bloqueando o aparelho, use o botão **Anúncios bloqueando?** para ver como iniciar o Modo de segurança e remover apps de terceiros sem ADB. O modo **Transferência de arquivos (MTP)** não substitui a depuração. Conecte-o desbloqueado e aceite **Permitir depuração USB** quando a solicitação aparecer.
4. A janela abre maximizada para dar mais espaço à lista. Clique em **Atualizar**, escolha o celular autorizado e clique em **Analisar apps**.
5. Ao terminar a análise, o utilitário desinstala automaticamente qualquer app cujo nome exibido contenha `clean` (incluindo `cleaner`, sem diferenciar maiúsculas/minúsculas). Se o nome do app não puder ser lido, a regra é aplicada ao identificador do pacote exibido. Essa remoção automática não pede confirmação, apaga os dados locais e mostra os nomes e pacotes removidos na caixa de resultado. Para outros apps, selecione somente os que reconhece como indesejados e clique em **Remover selecionados...**; revise os identificadores e confirme o lote.

Os apps são ordenados por um ranking combinado, com peso igual para a posição relativa em cada indicador disponível: tempo em primeiro plano informado pelo Android, notificações ativas no momento e consumo de bateria estimado desde a última carga. As colunas mostram esses valores; `N/D` indica que o Android não forneceu o dado ou que o formato dessa versão não pôde ser reconhecido. A lista mostra apenas notificações ativas, não o histórico de notificações enviadas. A disponibilidade e o período de uso dependem da versão do Android.

A coluna **Triagem** faz uma verificação local de permissões declaradas no APK que podem ser relevantes para anúncios abusivos: sobreposição sobre outros apps, solicitação de instalação de apps e execução após reiniciar o aparelho. Como permissões isoladas são comuns em apps legítimos, apenas combinações em apps identificados como não nativos ficam destacadas em vermelho; apps do sistema recebem análise conservadora. Mesmo combinações não confirmam adware, e a ausência desses sinais não prova que o app seja seguro. A análise não observa o comportamento em execução nem consulta reputação online; apps sem APK/permissões disponíveis ficam como não analisados. Use **Sinais de risco** com um app selecionado para ver os motivos. Essa triagem nunca desinstala apps automaticamente.

Para exibir nomes e ícones, o utilitário copia temporariamente os APKs dos aplicativos instalados pelo usuário para o PC e lê os recursos localmente. Se a lista de pacotes não trouxer o caminho do APK, ele tenta obtê-lo individualmente pelo Android (`pm path`), inclusive para lidar com diferenças entre fabricantes. A lista começa a aparecer enquanto os nomes e ícones são resolvidos, com uma barra de progresso; os consoles do ADB e AAPT ficam ocultos. A primeira análise pode levar mais tempo; nomes e ícones raster PNG/WebP/JPEG/GIF/BMP (convertidos para PNG) ficam em cache local por aparelho, idioma e versão do app. Alguns apps fornecem somente ícones adaptativos em XML ou recursos protegidos que o AAPT não consegue renderizar; nesses casos o ícone pode ficar ausente e a análise avisa. Os APKs não são enviados à internet e os arquivos temporários são removidos após a leitura. Se um nome não puder ser obtido, o app usa o identificador do pacote.

O executável não instala drivers USB de fabricantes. Se o celular não aparecer no app, confirme a Depuração USB e a autorização no próprio aparelho, teste outro cabo que transfira dados e outra porta USB e instale o driver ADB/USB oficial do fabricante. Se aparecer como não autorizado, desbloqueie a tela; se a solicitação não voltar, revogue as autorizações de depuração USB nas Opções do desenvolvedor, desconecte e reconecte o cabo.

Cada conta pode ser vinculada a um único PC por vez. Sair remove a sessão salva, mas mantém o vínculo. Para mudar de computador, o administrador precisa liberar o PC atual em **Configurações > Módulos e acessos**; depois disso, a conta poderá ser vinculada ao novo PC.

Confira o nome e o identificador do pacote antes de remover um app se não tiver certeza. Desinstalar um app apaga os dados locais dele. A ferramenta não usa root e não tenta remover apps do sistema; apps com permissões especiais ou protegidos podem exigir remoção manual pelas Configurações do Android.

Use somente em aparelhos seus ou com autorização explícita. Desative a Depuração USB depois de terminar. Se os anúncios continuarem, use o Play Protect, revise permissões de Acessibilidade/Administrador do dispositivo e considere uma restauração de fábrica após fazer backup.

## Acesso e distribuição

O acesso usa as contas atuais da plataforma, tokens aleatórios armazenados como hash e validação HTTPS. O servidor consulta a ativação e o vínculo do PC em cada operação, então uma conta desativada, um módulo vencido ou uma sessão revogada perde o acesso. A ativação e o vencimento são manuais nesta primeira etapa; cobrança recorrente ainda não está integrada.

O executável autocontido não é um instalador MSI e não altera as configurações do Windows. Um executável local não consegue impedir totalmente que alguém modifique o próprio programa; a autorização do servidor controla o acesso do aplicativo oficial.
