# Assistente de limpeza Android

Utilitário Windows para listar aplicativos instalados pelo usuário em um celular Android e desinstalar os que o proprietário selecionar. Ele **não é um antivírus** e não determina se um aplicativo é malicioso.

## Requisitos para executar

- Windows 10 ou 11.
- Cabo USB que transfira dados.
- A plataforma ManutençãoPro publicada em um endereço HTTPS para autenticar os usuários fora do ambiente local.

## Preparar a plataforma

1. Publique o sistema PHP com HTTPS. O app entra pelo navegador em `/desktop/autorizar` (a hospedagem gratuita bloqueia programas que não são navegador, então o app não chama o site direto).
2. Instale a chave que assina as licenças: rode uma vez o arquivo `chave-licenca-app.sql` (entregue à parte, fora do git) no banco da produção e no banco local. A chave pública correspondente já está em `license_check.py`; se trocar a chave, gere o executável de novo.
3. Entre com uma conta administradora e abra **Configurações > Módulos e acessos**.
4. Ative o módulo de limpeza Android para as contas autorizadas e, se necessário, defina a data de vencimento.
5. As tabelas de acesso são criadas automaticamente pela API; o SQL correspondente está em `license_schema.sql`.

## Usar o utilitário

Para executar o código-fonte, abra `iniciar.bat`; ele usa Python 3.14 ou 3.12 pelo launcher `py`, instala as dependências de execução listadas em `requirements-runtime.txt` e prepara o AAPT para ler nomes e ícones, se necessário. A primeira execução precisa de conexão à internet se as dependências ou o AAPT ainda não estiverem disponíveis. Para gerar o executável autocontido, execute `build_windows.bat` em um Windows com Python 3.14 ou 3.12 instalado e conexão à internet. O script instala PyInstaller e as dependências de execução, baixa o ADB dos Android Platform Tools oficiais do Google e localiza o AAPT no SDK Android instalado ou baixa o pacote oficial Android Build Tools. O resultado fica em `dist/AssistenteLimpezaAndroid.exe`; ele inclui Python, a interface, o ADB e o AAPT, sem exigir instalação separada dessas ferramentas. Mantenha `NOTICE-Android-Platform-Tools.txt` e `NOTICE-Android-Build-Tools.txt` junto do executável ao distribuí-lo.

1. Abra `AssistenteLimpezaAndroid.exe`.
2. Clique em **Entrar pelo navegador** (o endereço da plataforma já vem fixo no app: https://manutencaopro.unaux.com; para testar com o XAMPP, defina a variável de ambiente `MANUTENCAOPRO_SERVIDOR=http://localhost` antes de abrir).
   Para trocar o endereço sem gerar o executável de novo (por exemplo, numa mudança de domínio), crie um arquivo `servidor.txt` na mesma pasta do `.exe` com o endereço na primeira linha (ex.: `https://manutencaopro.unaux.com`). O endereço em uso aparece no card "Conta e licença", em "Plataforma". O sistema abre no navegador padrão: entre com a sua conta e clique em **Liberar**. O site assina uma licença presa a este computador e devolve ao app pelo endereço local `127.0.0.1`. A licença fica salva pelo Windows (DPAPI), vale por 7 dias (ou até o vencimento do módulo, se for antes) e é conferida pelo próprio app, sem internet. Quando vencer, clique de novo em **Entrar pelo navegador**.
3. No celular, ative as Opções do desenvolvedor e, separadamente, **Depuração USB**. Se anúncios estiverem bloqueando o aparelho, use o botão **Anúncios bloqueando?** para ver como iniciar o Modo de segurança e remover apps de terceiros sem ADB. O modo **Transferência de arquivos (MTP)** não substitui a depuração. Conecte-o desbloqueado e aceite **Permitir depuração USB** quando a solicitação aparecer.
4. A janela abre maximizada para dar mais espaço à lista. Clique em **Atualizar**, escolha o celular autorizado e clique em **Analisar apps**.
5. Ao terminar a análise, o utilitário desinstala automaticamente qualquer app cujo nome exibido contenha `clean` (incluindo `cleaner`, sem diferenciar maiúsculas/minúsculas). Se o nome do app não puder ser lido, a regra é aplicada ao identificador do pacote exibido. Essa remoção automática não pede confirmação, apaga os dados locais e mostra os nomes e pacotes removidos na caixa de resultado. Para outros apps, selecione somente os que reconhece como indesejados e clique em **Remover selecionados...**; revise os identificadores e confirme o lote.

Os apps são ordenados por um ranking combinado, com peso igual para a posição relativa em cada indicador disponível: tempo em primeiro plano informado pelo Android, notificações ativas no momento e consumo de bateria estimado desde a última carga. As colunas mostram esses valores; `N/D` indica que o Android não forneceu o dado ou que o formato dessa versão não pôde ser reconhecido. A lista mostra apenas notificações ativas, não o histórico de notificações enviadas. A disponibilidade e o período de uso dependem da versão do Android.

A coluna **Triagem** faz uma verificação local de permissões declaradas no APK que podem ser relevantes para anúncios abusivos: sobreposição sobre outros apps, solicitação de instalação de apps e execução após reiniciar o aparelho. Como permissões isoladas são comuns em apps legítimos, apenas combinações em apps identificados como não nativos ficam destacadas em vermelho; apps do sistema recebem análise conservadora. Mesmo combinações não confirmam adware, e a ausência desses sinais não prova que o app seja seguro. A análise não observa o comportamento em execução nem consulta reputação online; apps sem APK/permissões disponíveis ficam como não analisados. Use **Sinais de risco** com um app selecionado para ver os motivos. Essa triagem nunca desinstala apps automaticamente.

Para exibir nomes e ícones, o utilitário copia temporariamente os APKs dos aplicativos instalados pelo usuário para o PC e lê os recursos localmente. Se a lista de pacotes não trouxer o caminho do APK, ele tenta obtê-lo individualmente pelo Android (`pm path`), inclusive para lidar com diferenças entre fabricantes. A lista começa a aparecer enquanto os nomes e ícones são resolvidos, com uma barra de progresso; os consoles do ADB e AAPT ficam ocultos. A primeira análise pode levar mais tempo; nomes e ícones raster PNG/WebP/JPEG/GIF/BMP (convertidos para PNG) ficam em cache local por aparelho, idioma e versão do app. Alguns apps fornecem somente ícones adaptativos em XML ou recursos protegidos que o AAPT não consegue renderizar; nesses casos o ícone pode ficar ausente e a análise avisa. Os APKs não são enviados à internet e os arquivos temporários são removidos após a leitura. Se um nome não puder ser obtido, o app usa o identificador do pacote.

O executável não instala drivers USB de fabricantes. Se o celular não aparecer no app, confirme a Depuração USB e a autorização no próprio aparelho, teste outro cabo que transfira dados e outra porta USB e instale o driver ADB/USB oficial do fabricante. Se aparecer como não autorizado, desbloqueie a tela; se a solicitação não voltar, revogue as autorizações de depuração USB nas Opções do desenvolvedor, desconecte e reconecte o cabo.

Cada loja pode ser vinculada a um único PC por vez, e só o dono ou o gerente libera um PC novo (qualquer pessoa da equipe renova a licença do PC já vinculado). Sair remove a licença salva, mas mantém o vínculo. Para mudar de computador, a loja pede a troca em **Configurações > App de remoção de vírus** e o administrador libera em **Administração > Lojas**.

Confira o nome e o identificador do pacote antes de remover um app se não tiver certeza. Desinstalar um app apaga os dados locais dele. A ferramenta não usa root e não tenta remover apps do sistema; apps com permissões especiais ou protegidos podem exigir remoção manual pelas Configurações do Android.

Use somente em aparelhos seus ou com autorização explícita. Desative a Depuração USB depois de terminar. Se os anúncios continuarem, use o Play Protect, revise permissões de Acessibilidade/Administrador do dispositivo e considere uma restauração de fábrica após fazer backup.

## Acesso e distribuição

O acesso usa as contas da plataforma pelo navegador e uma licença assinada (RSA-2048/SHA-256) com o identificador do PC, a loja e a validade. A licença copiada para outro computador é recusada, a assinatura não pode ser alterada sem a chave privada (que fica só no banco do site) e o app recusa o relógio do Windows voltado para trás. Módulo desativado, vencido ou PC desvinculado perdem o acesso quando a licença atual vence (no máximo 7 dias). A ativação e o vencimento são manuais nesta primeira etapa; cobrança recorrente ainda não está integrada.

O executável autocontido não é um instalador MSI e não altera as configurações do Windows. Um executável local não consegue impedir totalmente que alguém modifique o próprio programa; a autorização do servidor controla o acesso do aplicativo oficial.

## Triagem de adware (versão nova)

Cada app recebe uma classificação, com o motivo em português:

- **Alto risco / Suspeito / Baixo risco**: pontuação somando sinais lidos pelo ADB — instalado por APK fora da loja, sem ícone na tela de apps, permissão de sobreposição concedida, serviço de acessibilidade ou administrador do dispositivo ativo, configurado como tela inicial, acesso às notificações, nome típico de "limpador/acelerador/lanterna", instalado há pouco tempo e muitas notificações ativas.
- **Confiável**: apps conhecidos (WhatsApp, Meta, Google, bancos, gov.br...) instalados pela loja oficial. O mesmo app instalado fora da loja vira **Suspeito** (pode ser versão modificada).
- **De fábrica**: apps do fabricante/operadora ou instalados na configuração do aparelho.

As regras ficam em `adware_rules.py` (listas de apps confiáveis, prefixos de fabricantes, palavras genéricas e pesos). Os testes ficam em `test_adware_rules.py`.

Nomes e ícones: o app tenta o `aapt.exe` e, se não conseguir ler o nome, o `aapt2.exe` (copiado pelo `prepare_aapt.ps1`). APKs grandes que não copiam a tempo são tentados de novo, um por vez. Se mesmo assim não houver nome, aparece um nome estimado pelo pacote e o motivo fica nos detalhes do app. Ícones adaptativos (XML) usam o PNG equivalente do APK; sem nenhum, aparece um ícone com a inicial.

Passo a passo: o botão **Passo a passo** explica, por marca, como entrar no Modo de segurança, ativar as Opções do desenvolvedor e a Depuração USB (incluindo o Bloqueador automático da Samsung). Quando o celular conectado está em Modo de segurança, a tela avisa; o botão **Reiniciar celular** sai do Modo de segurança depois da limpeza.
