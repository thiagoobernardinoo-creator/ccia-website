# Como compartilhar e executar o CCIA — 04/11/2026

## A versão atual já foi enviada ao GitHub

O snapshot sanitizado mais recente do tema, dos nove plugins próprios e dos recursos gráficos foi versionado em [`site-atual/`](../site-atual/). A pasta [`CCIA_site_primeira_implementacao/`](../CCIA_site_primeira_implementacao/) é histórica.

**Não publicar** o ZIP original do Studio ou seus arquivos de configuração local/banco de dados.

## Compartilhar com um colaborador

O repositório permanece **privado**. Para acesso ao código: abra o GitHub → **Settings → Collaborators → Add people** e convide o login GitHub da pessoa. O acesso fica sujeito à aceitação do convite.

A pessoa pode clonar o projeto e usar as instruções em [`site-atual/README.md`](../site-atual/README.md) para iniciar o WordPress com Docker.

## Para a pessoa navegar pelo site completo, sem instalar

A última instalação continua no computador do responsável, no **WordPress Studio**. É necessário criar a prévia lá:

1. Abrir WordPress Studio e selecionar o site CCIA.
2. Clicar em **Share → Create preview** e autenticar, se necessário.
3. Abrir a URL em janela anônima e conferir como visitante.
4. Compartilhar o link gerado. As prévias são temporárias e dependem do serviço WordPress Studio.

Sem esse passo, o GitHub mostra o **código**, não oferece um site WordPress executando banco de dados. O acesso ao computador/conta do Studio não está disponível a esta integração do GitHub.

## Privacidade e limitações

O snapshot GitHub não inclui a base SQL, usuários, avaliações privadas, registros de horas, provas armazenadas no servidor, credenciais SMTP, `wp-config.php` ou a pasta `uploads/`.

Uma instalação de desenvolvimento gerada pelo `compose.yaml` inicia com banco vazio. Para reprodução visual fiel é necessário criar uma base de demonstração fictícia/anonimizada e instalar as dependências adicionais, se aplicável.

Antes de divulgar publicamente, conferir direitos de uso das imagens/marcas de entidades e submeter o código a testes de segurança de produção.
