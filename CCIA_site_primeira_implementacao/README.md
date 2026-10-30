# CCIA — primeira implementação técnica (v0.2)

Primeira base **real de desenvolvimento** do site do CCIA, convertida a partir do protótipo integrado aprovado. Preserva o layout e a navegação visual das seis áreas, sem login para estudantes.

**Status:** código pronto para instalar e testar em um WordPress de desenvolvimento; **não é um site publicado**. O ambiente WordPress completo e suas integrações ainda não foram testados nesta execução. A prévia HTML incluída funciona independentemente do WordPress, mas exibe conteúdos vazios até o cadastro pelo painel.

## Arquitetura

```text
WordPress
├── wp-content/themes/ccia-portal       visual aprovado, templates e comportamento
│   ├── front-page.php                  navegação nas seis áreas
│   ├── single.php                      páginas individuais com URL real
│   ├── index.php                       listagens/arquivos
│   ├── header.php, footer.php          layout compartilhado
│   ├── theme.json                      tokens de cor
│   └── assets/app.js + styles.css      interface e interações
└── wp-content/plugins/ccia-core        dados, independente do tema
    ├── Notícias                        título, texto, resumo, imagem, curso, categoria
    ├── Eventos                         data/hora, local, link de inscrição
    ├── Oportunidades                   organização, local, prazo, status, link
    ├── Materiais acadêmicos             disciplina, período, link, origem/autorização
    └── Configurações                   links externos + fluxogramas validados
```

**Por quê separar tema e plugin?** Para que conteúdo e campos não desapareçam do painel se o CA decidir trocar o design em outra gestão. Os tipos personalizados ficam em plugin, conforme recomenda a documentação oficial do WordPress.

## Para abrir a prévia sem instalar WordPress

Abra `../CCIA_Previa_Base_Implementacao.html` (entregue separadamente). Ela mostra a composição aprovada e estados vazios seguros. Os dados demonstrativos do protótipo anterior não foram migrados para a plataforma editorial.

## Instalação local com Docker (recomendada para desenvolvimento)

Requer Docker Desktop/Engine com Compose. No diretório deste projeto:

1. Copie `.env.example` para `.env` e altere ambas as senhas de desenvolvimento.
2. Execute `docker compose up -d`.
3. Acesse `http://localhost:8080` (ou a porta indicada em `.env`).
4. Conclua o instalador padrão do WordPress e crie uma conta administrativa com senha forte.
5. Acesse **Plugins → Plugins instalados**, ative **CCIA — Núcleo de Conteúdo**.
6. Acesse **Aparência → Temas** e ative **CCIA Portal**.
7. Em **Configurações → Leitura**, selecione *Sua página inicial exibe: Seus posts mais recentes* (a `front-page.php` é utilizada automaticamente); se optar por uma página estática, crie uma página inicial e selecione-a.
8. Em **Configurações → Links permanentes**, selecione *Nome do post* e salve.
9. Cadastre os conteúdos nas quatro seções do painel. A homepage e as páginas internas passam a apresentar os itens publicados.

Se já houver uma instalação WordPress, o pacote também inclui ZIPs separados para upload de tema e plugin em **Aparência → Temas → Adicionar tema → Enviar tema** e **Plugins → Adicionar plugin → Enviar plugin**.

## Publicar conteúdo

- **Notícia:** adicionar título, conteúdo, resumo, imagem destacada, curso e categoria; publicar. Aparece em Notícias e, se recente, na homepage.
- **Evento:** além de título e descrição, informar **data e horário de início**. Eventos anteriores à data atual ou sem data não aparecem na agenda.
- **Oportunidade:** cadastrar empresa/organização, situação, prazo, local e link do edital. Itens encerrados ou com prazo vencido deixam de aparecer nas listagens (continuam no histórico editorial).
- **Material:** adicionar disciplina, período, categoria, link do arquivo e **origem/autorização**. Apenas materiais publicados aparecem no acervo.

Os materiais são links externos ou da biblioteca de mídia gerenciada pelo WordPress. Nada é enviado automaticamente para servidores externos.

## Links externos e fluxogramas

Acesse **Configurações → Portal CCIA**:

- Informe o endereço verificado do site externo de **Avaliação de Matérias**. Até lá, nenhum link fictício será exibido.
- Confirme o link do **Portal de Entidades**.
- Insira os fluxogramas de CC e CDIA apenas depois da conferência da matriz/PPC vigente.

Exemplo de formato (APENAS TESTE, não é uma matriz real):

```json
[
  {"id":"disc_a","name":"Disciplina A","period":1,"requires":[]},
  {"id":"disc_b","name":"Disciplina B","period":2,"requires":["disc_a"]}
]
```

O plugin rejeita IDs repetidos, requisitos inexistentes e ciclos. Se a matriz estiver vazia, o frontend exibirá **aguardando validação**, sem inventar pré-requisitos. No fluxograma cadastrado, desligar uma disciplina desliga as dependentes; reativá-la liga os requisitos anteriores.

## Pendências antes de publicar o endereço oficial

1. Substituir `assets/insignia-referencia.png` pelo **arquivo-mestre oficial aprovado**, de forma fiel e sem redesenhos. A biblioteca ZIP contém estudos antigos de marca, não equivalentes automaticamente à versão final.
2. Trocar fotografias extraídas dos mockups por **fotografias reais com autorização de uso**.
3. Revisar toda a comunicação e links, inclusive canal de participação estudantil; formulários de sugestões permanecem **desativados** até existir um processamento real e política de privacidade.
4. Validar matrizes curriculares de CC/CDIA e políticas para publicação de provas de terceiros.
5. Ampliar a biblioteca com busca/filtros por disciplina, curso, semestre e tipo.
6. Melhorar a estrutura de URLs nativas do WordPress para as seis páginas (a V0.2 usa navegação client-side por hash para preservar o protótipo).
7. Testar instalação real, responsividade, performance, acessibilidade, backups, atualizações e permissões de editores.
8. Refinar animações e transições somente depois do fluxo editorial estável, respeitando `prefers-reduced-motion`.

## O que foi testado aqui

- Validação sintática de todos os PHPs (`php -l`).
- Verificação do JavaScript (`node --check`).
- Navegação da prévia HTML e estados vazios no Chromium, sem erros de execução.
- Layout móvel sem rolagem horizontal na página testada.

**Não foram testados:** criação real de posts no WordPress, execução em hospedagem comercial, segurança de produção ou deploy. Esses testes precisam acontecer no ambiente WordPress instalado.

## Licenças e conteúdo

Os ativos gráficos e recortes de imagens são material de trabalho fornecido no projeto do CCIA. Verifique direitos de uso da marca e imagens antes de publicação. Dependências: Google Fonts é carregado remotamente enquanto não forem definidas fontes auto-hospedadas/licenciadas.
