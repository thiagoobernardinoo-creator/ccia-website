# Decisões técnicas — CCIA v0.2

## Congelado / aprovado

- Homepage híbrida V1: hero escuro "Comunidade que constrói o amanhã", Notícias, Próximos eventos horizontal, Acessos rápidos, Oportunidades e rodapé; não incluir bloco "Sobre o CCIA" na homepage.
- Acadêmico: link externo para Avaliação de Matérias, fluxograma interativo, banco de provas e materiais, calculadora de médias, Portal de Entidades, calouros, FAQ.
- Retirar Lista de exercícios e Calculadora de faltas.
- No login para estudantes na fase atual.
- Evitar redesenho da marca; utilizar mestres oficiais quando fornecidos.

## Decidido na implementação

1. WordPress para manutenção editorial por próximas gestões.
2. Tema customizado em PHP + JavaScript/CSS, com `theme.json` para tokens. A WordPress chama isso de *tema clássico*, mas o editor de conteúdo moderno (blocos) continua disponível.
3. Plugin `ccia-core` separado para custom post types e campos. Mudanças de layout não apagam registros de conteúdo.
4. Publicações reais aparecem no frontend; conteúdos de demonstração não são migrados.
5. O site nasce sem login de alunos. Há apenas a autenticação administrativa nativa do WordPress para publicadores autorizados.
6. Fluxogramas vazios por padrão, até receberem matrícula/PPC validados.

## Limites conscientes desta primeira entrega

- Navegação entre as 6 áreas é SPA por hash. É uma ponte de desenvolvimento, não o padrão de URL final desejado para SEO, acessibilidade e compartilhamento de páginas.
- As páginas singulares de notícia/evento/oportunidade/material usam URLs nativas e podem ser indexadas.
- Formulário de sugestões não foi conectado: é melhor não coletar dados do que fingir que enviamos mensagens.
- Biblioteca de materiais lista itens reais mas ainda não tem filtros sofisticados.
- Calculadora de médias é genérica e deve ser substituída por fórmulas específicas quando cadastradas e homologadas.
- O visual aprovado foi preservado; microinterações profissionais, transições e motion design fazem parte de sprint futura.

## Próxima sprint recomendada

- Instalar em WordPress local/homologação e publicar um conjunto real de testes (uma notícia, um evento futuro e um material autorizado).
- Configurar URLs amigáveis e criar páginas de listagem nativas.
- Revisar o painel de edição com a equipe do CCIA.
- Confirmar domínio, hospedagem, fotos oficiais e o link de Avaliação de Matérias.
