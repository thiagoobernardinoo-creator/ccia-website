# CCIA — Portal Acadêmico · UFSCar Sorocaba

Repositório de código do **CCIA — Centro Acadêmico de Ciência da Computação e Ciência de Dados e Inteligência Artificial**, da UFSCar Sorocaba.

**Domínio planejado:** `cciaufscar.com.br` · **Última sincronização do código:** 04/11/2026.

## Comece pela versão atual

### [📁 Código atualizado do WordPress Studio](./site-atual/)

A pasta **`site-atual/`** contém o código extraído da instalação recente do WordPress Studio, com o tema `ccia-portal`, **nove plugins CCIA** e os respectivos recursos gráficos. Esta é a pasta a ser usada em novas instalações e revisões.

> **Atenção:** código atualizado **não é** uma cópia pública navegável nem uma réplica fiel do site local com banco de dados. Páginas, menus e dados existentes no Studio estão armazenados no banco local, omitido por privacidade. Veja o [guia de compartilhamento](./docs/COMPARTILHAMENTO_E_ATUALIZACAO.md).

### [📚 Primeira implementação histórica v0.2](./CCIA_site_primeira_implementacao/)

Preservada somente como referência do desenvolvimento inicial. **Não use essa pasta como versão atual.**

## Funcionalidades desenvolvidas no Studio

- Portal acadêmico e informações institucionais;
- Fluxogramas curriculares interativos de BCC e BCDIA;
- Conta de estudante com login restrito a e-mail institucional;
- Avaliações de matérias, provas antigas e biblioteca colaborativa;
- Calculadora de notas, contador de faltas e organização do semestre;
- Avatares e pseudônimos, banco de horas, BitSão;
- Portal de entidades, áreas de pesquisa, notícias, eventos e oportunidades.

Essas funcionalidades descrevem **a instalação original do Studio**; sem a base de dados local algumas páginas ou configurações não serão reproduzidas automaticamente.

## Como visualizar o site sem instalar

No computador que possui a instalação original, abra o **WordPress Studio → site CCIA → Share → Create preview**. Teste o endereço como visitante e envie a URL temporária à pessoa convidada. A prévia não pode ser criada somente pelo GitHub.

## Como executar o código em outra máquina

Consulte o [README do código atualizado](./site-atual/README.md): há instruções com Docker Compose para instalação nova do WordPress, incluindo tema e plugins personalizados, com banco vazio de demonstração.

Para reproduzir a aparência e os menus originais do Studio fielmente, será necessário preparar **um banco de dados de demonstração anonimizado**, separadamente.

## Segurança

O repositório foi mantido **privado** e o snapshot **não inclui** banco de dados, e-mails de estudantes, `wp-config.php`, `.env`, credenciais SMTP, backups ou arquivos privados de provas. Antes de torná-lo público, revisar também direitos de imagens e marcas.

O [inventário do snapshot](./site-atual/docs/INVENTARIO.md) lista plugins e versões. O [guia para colaboradores](./docs/COMPARTILHAMENTO_E_ATUALIZACAO.md) explica o acesso e as limitações.
