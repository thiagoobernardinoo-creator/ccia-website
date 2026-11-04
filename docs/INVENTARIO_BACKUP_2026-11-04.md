# Inventário do WordPress Studio — 04/11/2026

**Status atualizado:** o código do snapshot sanitizado foi integrado em `site-atual/` no GitHub. A instalação WordPress Studio completa não foi publicada porque seu banco de dados contém informações privadas.

## Componentes identificados

- Tema: `ccia-portal` versão 0.2.0, com modificações posteriores no conteúdo de assets.
- Ambiente informado no backup: WordPress 7.1.4 e PHP 8.4.
- Nove plugins próprios, incluindo `ccia-portal-do-estudante` v1.5.1, `ccia-pesquisa-banco` v1.0.3, fluxogramas BCC/CDIA, entidades, guia, acessos, contato e núcleo.

**Verificação local do pacote:** 192 arquivos totais no snapshot; 184 extraídos do tema e plugins, 8 arquivos de documentação/configuração de desenvolvimento. 38 arquivos PHP e 24 arquivos JavaScript tiveram a sintaxe validada.

Não estão incluídos: banco SQL, contas de estudantes, logs, tokens SMTP, pasta de upload, provas internas, arquivos de backup e plugins de terceiros.

O repositório continua privado. Para execução e compartilhamento, consulte `docs/COMPARTILHAMENTO_E_ATUALIZACAO.md`.
