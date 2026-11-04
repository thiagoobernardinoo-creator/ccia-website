# Inventário técnico do CCIA — backup de 04/11/2026

**Origem:** exportação do WordPress Studio (`ccia-testes`). Este documento descreve o ambiente local **mais recente**, não o código antigo que ainda está na pasta `CCIA_site_primeira_implementacao/` neste repositório.

## Componentes identificados

- Tema ativo: `ccia-portal`, versão **0.2.0** (código e assets modificados desde a primeira implementação).
- WordPress informado no backup: **7.1.4**.
- PHP informado no backup: **8.4**.

| Plugin personalizado do CCIA | Versão |
|---|---|
| `ccia-portal-do-estudante` | 1.5.1 |
| `ccia-pesquisa-banco` | 1.0.3 |
| `ccia-portal-entidades` | 1.1.0 |
| `ccia-guia-do-estudante` | 1.0.1 |
| `ccia-contato-participacao` | 1.1.1 |
| `ccia-fluxograma-bcc` | 1.0.0 |
| `ccia-fluxograma-bcdia` | 1.0.0 |
| `ccia-portal-acessos` | 0.1.0 |
| `ccia-core` | 0.2.0 |

O plugin externo WP Mail SMTP está ativo no Studio, mas não deve ser versionado junto com as senhas/configurações locais.

## Exportação de código verificada

- **184 arquivos originais** selecionados do tema e dos plugins próprios.
- **38 arquivos PHP**: validação sintática sem erros.
- **24 arquivos JavaScript**: verificação sintática sem erros.
- Recursos do tema, imagens e fotos de entidades usados no desenvolvimento podem depender de direitos de terceiros; manter o GitHub **privado** até revisão de permissões.

**Não copiar para o repositório:** `wp-config.php`, exportação SQL, `wp-content/uploads/`, registros de estudantes, e-mails, logs, senhas, tokens, arquivos de provas protegidos ou o ZIP bruto do Studio.

## Situação da sincronização

A cópia sanitizada do código foi preparada para importação, mas **não foi inserida neste repositório por este documento**. Até a conclusão do envio, a pasta `CCIA_site_primeira_implementacao/` continua sendo uma implementação antiga.

Para apresentar o site atual navegável a uma pessoa sem instalar WordPress, usar o **WordPress Studio → Share → Create preview**. Compartilhar a URL apenas depois de revisar acesso e dados de teste.

O código sem o banco do Studio também não reproduz necessariamente páginas, conteúdos e menus do ambiente local. Para reprodução completa, preparar uma **base fictícia/anonimizada** após revisão manual.
