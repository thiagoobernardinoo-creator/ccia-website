# CCIA — Portal de Ciência da Computação e Ciência de Dados e IA

**Código personalizado mais recente extraído do WordPress Studio em 04/11/2026.**
Centro Acadêmico da Universidade Federal de São Carlos — Campus Sorocaba. Domínio escolhido: `cciaufscar.com.br`.

> **Importante:** esta é uma cópia do **código**, NÃO da instalação pública pronta com seu banco de dados. Nenhum estudante, senha, configuração de SMTP ou conteúdo editorial privado foi exportado para este repositório. O arquivo original do Studio NÃO deve ser publicado.

## O que contém

- Tema `wp-content/themes/ccia-portal/` (base visual, menus e páginas);
- 9 plugins personalizados CCIA no diretório `wp-content/plugins/`;
- Recursos de BCC/CDIA, avaliações, fluxogramas, materiais, provas, banco de horas, BitSão, fórmulas de notas, entidades e áreas de pesquisa;
- Ativos usados pelo código e documentação mínima para executar localmente;
- Arquivo `compose.yaml` para ambiente de desenvolvimento com WordPress e MariaDB, usando banco **vazio**.

## Instalação local de desenvolvimento (Docker)

1. Instale Docker Desktop (com Docker Compose).
2. Copie `.env.example` para `.env` e substitua as duas senhas de exemplo.
3. Nesta pasta, execute `docker compose up -d`.
4. Acesse `http://localhost:8080` e conclua a instalação nova do WordPress.
5. Em **Aparência → Temas**, ative **CCIA Portal**.
6. Em **Plugins**, ative os plugins que começam com `ccia-`.
7. Se necessário, instale o plugin de terceiros **WP Mail SMTP** pelo painel (não é fornecido neste pacote).

O site original depende de conteúdos e configurações salvos no banco de dados do WordPress Studio. Sem eles, **nem todas as páginas e funcionalidades aparecerão como na instalação original**. Para visualizar fielmente o site atual, solicite ao responsável uma **prévia temporária pelo WordPress Studio**.

## Compartilhar uma prévia navegável gratuita

No WordPress Studio, selecione o site CCIA → **Share** → **Create preview**. Use a URL temporária e verifique como visitante, sem acesso administrativo, antes de compartilhá-la. A prévia pode ser atualizada e tem validade limitada.

## O que foi omitido deliberadamente

- Banco de dados SQL, usuários, avaliações, e-mails e logs;
- `wp-config.php`, senhas SMTP, credenciais e configurações locais;
- `wp-content/uploads/` e repositórios privados de provas;
- Plugins e temas WordPress de terceiros (instaláveis por fontes oficiais);
- Cópias desnecessárias de páginas externas, backups e imagens duplicadas sem referência.

### Atenção a direitos de uso

Alguns assets de entidades e fotografias são parte da versão de desenvolvimento. Antes de deixar o repositório público ou redistribuir imagens, confirme direitos de uso e autorização dos responsáveis. Não inclua livros comerciais nem provas de terceiros sem avaliação prévia das permissões.

## Estado do projeto

Snapshot de código extraído de exportação do Studio em **04/11/2026**, contendo os plugins personalizados ativos e o tema ativo. Ainda não houve testes completos em outra máquina, nem auditoria de produção ou migração do banco de dados.

Consulte `docs/INVENTARIO.md` para os componentes encontrados e os cuidados de segurança.
